/**
 * HTTP-client zonder logging van bodies, tokens of patiëntnamen.
 * 401 beëindigt de sessie; 403 en 404 worden gelijk behandeld (SEC-002).
 */

import {
  API_NIET_GEBOUWD_MELDING,
  GEEN_TOEGANG_MELDING,
  logVeiligeFout,
  VEILIGE_FOUTMELDING,
} from '@/beveiliging/fouten'
import {
  heeftRefreshCookieVlag,
  leesAccessToken,
  leesRefreshToken,
  wisTokens,
} from '@/auth/tokenOpslag'
import { vernieuwTokens, zorgVoorGeldigAccessToken } from '@/auth/tokenVernieuwen'
import { fetchMetTimeout } from '@/auth/fetchMetTimeout'
import { veiligeBlob } from '@/bestanden/blobVeilig'
import {
  isPatientMePad,
  onthoudPatientMeTerugval,
  patientPadTerugval,
  resetPatientPadVoorTests,
} from '@/api/patientId'

export type ApiFoutCode =
  | 'geen-toegang'
  | 'niet-ingelogd'
  | 'storing'
  | 'validatie'
  | 'api-niet-gebouwd'

export class ApiFout extends Error {
  constructor(
    public readonly status: number,
    public readonly code: ApiFoutCode,
    melding: string,
  ) {
    super(melding)
    this.name = 'ApiFout'
  }
}

export interface RequestOpties {
  method?: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE'
  body?: unknown
  signal?: AbortSignal
  /** Relatief pad via same-origin S2S-proxy (`/crm-s2s/...`), geen Bearer-basis-URL. */
  s2s?: boolean
  /** Geen 429-wacht/retry — voor soft-fail callers (.catch → fallback). */
  geenRetry?: boolean
}

type OnUnauthorized = () => void

let onUnauthorized: OnUnauthorized | null = null

export function registreerUnauthorizedHandler(handler: OnUnauthorized): void {
  onUnauthorized = handler
}

function bouwUrl(pad: string, s2s?: boolean): string {
  if (s2s) {
    const schoon = pad.startsWith('/') ? pad : `/${pad}`
    if (schoon.startsWith('/api/')) {
      return `/crm-s2s/${schoon.slice('/api/'.length)}`
    }
    if (schoon.startsWith('/crm-s2s/')) return schoon
    return `/crm-s2s${schoon}`
  }
  if (pad.startsWith('/')) return pad
  throw new ApiFout(503, 'api-niet-gebouwd', API_NIET_GEBOUWD_MELDING)
}

async function leesFoutMelding(response: Response, fallback: string): Promise<string> {
  try {
    const data = (await response.json()) as { message?: string; error?: string }
    const delen = [data.error, data.message]
      .filter((v): v is string => typeof v === 'string' && Boolean(v.trim()))
      .map((v) => v.trim())
    if (delen.length) return delen.join(' — ')
  } catch {
    /* negeer */
  }
  return fallback
}

function isCrmKeycloakTokenFout(melding: string): boolean {
  return /invalid keycloak token|keycloak access token is invalid/i.test(melding)
}

async function verwerkResponse<T>(
  response: Response,
  opties: { expectBlob?: boolean; expectEmpty?: boolean } = {},
): Promise<T> {
  if (response.status === 401) {
    const crmMelding = await leesFoutMelding(response, '')
    // Na mislukte vernieuwing: zonder refresh-pad is de sessie echt weg.
    if (!leesRefreshToken() && !heeftRefreshCookieVlag()) {
      wisTokens()
      onUnauthorized?.()
      throw new ApiFout(401, 'niet-ingelogd', 'Uw sessie is verlopen. Log opnieuw in.')
    }
    // CRM kan "Invalid Keycloak token" geven bij verkeerde realm-key/issuer-config
    // terwijl de browser-sessie wél geldig is — dan sessie niet wissen.
    if (isCrmKeycloakTokenFout(crmMelding)) {
      logVeiligeFout('http', 'crm-keycloak-token')
      throw new ApiFout(
        401,
        'storing',
        import.meta.env.DEV
          ? 'CRM weigert het Keycloak-token (controleer KEYCLOAK_REALM_PUBLIC_KEY / issuer op newcrm).'
          : VEILIGE_FOUTMELDING,
      )
    }
    // Een 401 na een tijdelijk mislukte vernieuwing wist de sessie niet.
    throw new ApiFout(401, 'storing', VEILIGE_FOUTMELDING)
  }

  if (response.status === 403 || response.status === 404) {
    throw new ApiFout(response.status, 'geen-toegang', GEEN_TOEGANG_MELDING)
  }

  if (response.status === 422) {
    // Geen ruwe CRM-tekst naar de UI (kan PII / interne details lekken).
    await response.text().catch(() => undefined)
    logVeiligeFout('http', 'validatie-422')
    throw new ApiFout(422, 'validatie', 'Controleer de ingevulde gegevens.')
  }

  if (!response.ok) {
    logVeiligeFout('http', `status-${response.status}`)
    throw new ApiFout(response.status, 'storing', VEILIGE_FOUTMELDING)
  }

  if (response.status === 204 || opties.expectEmpty) {
    return undefined as T
  }

  if (opties.expectBlob) {
    return (await response.blob()) as T
  }

  const tekst = await response.text()
  if (!tekst.trim()) {
    return undefined as T
  }

  try {
    return JSON.parse(tekst) as T
  } catch {
    logVeiligeFout('http', 'json')
    throw new ApiFout(500, 'storing', VEILIGE_FOUTMELDING)
  }
}

let crmPoortOpen = import.meta.env.MODE === 'test'

/** CRM-calls pas na geslaagde tweede factor. */
export function zetCrmPoort(open: boolean): void {
  crmPoortOpen = open
}

async function bearerHeaders(
  accept: string,
  s2s?: boolean,
): Promise<Record<string, string>> {
  if (!s2s && !crmPoortOpen) {
    throw new ApiFout(401, 'niet-ingelogd', VEILIGE_FOUTMELDING)
  }
  if (!s2s) await zorgVoorGeldigAccessToken()
  const headers: Record<string, string> = { Accept: accept }
  const token = leesAccessToken()
  if (token && !s2s) headers.Authorization = `Bearer ${token}`
  return headers
}

function isLeesverzoek(init: RequestInit): boolean {
  const methode = (init.method ?? 'GET').toUpperCase()
  return methode === 'GET' || methode === 'HEAD'
}

let lopendeVerzoeken = 0
const wachtrij: Array<() => void> = []
/**
 * Altijd 1: logs toonden dat MAX=2 + Strict Mode + snelle navigatie
 * meteen 6+ parallelle 429’s gaf (Bestanden/Overzicht).
 */
const MAX_TEGELIJK = 1
const FETCH_TIMEOUT_MS = 12_000
/** Voorkomt dat navigatie minutenlang wacht achter vastzittende 429-retries. */
const MAX_WACHT_OP_SLOT_MS = 8_000
/** Gedeelde cooldown na 429 — voorkomt parallelle retry-storm. */
let rateLimitTot = 0
/** Na cooldown nog even max 1 tegelijk (voorkomt retry-stampede). */
let rateLimitHerstelTot = 0
/** Opeenvolgende 429’s verlengen de pauze. */
let rateLimitStraf = 0
/** Actieve UI-abort (genest via metUiAbort) — annuleert 429-wacht bij navigatie. */
let uiAbortSignal: AbortSignal | null = null
/** Soft CRM-mode: geen 429-retry (voor .catch-fallbacks in overzicht e.d.). */
let softCrmMode = false

/** Voer werk uit zonder 429-wacht/retry — caller vangt fouten met fallback. */
export async function metSoftCrm<T>(werk: () => Promise<T>): Promise<T> {
  const vorige = softCrmMode
  softCrmMode = true
  try {
    return await werk()
  } finally {
    softCrmMode = vorige
  }
}

function maxTegelijkNu(): number {
  const nu = Date.now()
  if (nu < rateLimitTot || nu < rateLimitHerstelTot) return 1
  return MAX_TEGELIJK
}

/** True zolang CRM-cooldown/herstel actief is — skip optionele polls (badges). */
export function isCrmRateLimited(): boolean {
  const nu = Date.now()
  return nu < rateLimitTot || nu < rateLimitHerstelTot
}

export type ApiVerbindingStand = 'controleren' | 'verbonden' | 'niet-verbonden'

let apiVerbinding: ApiVerbindingStand = 'controleren'
let apiVerbindingGemetenOp = 0
const apiVerbindingLuisteraars = new Set<() => void>()

function meldApiVerbinding(stand: ApiVerbindingStand): void {
  apiVerbindingGemetenOp = Date.now()
  if (apiVerbinding === stand) return
  apiVerbinding = stand
  apiVerbindingLuisteraars.forEach((luister) => luister())
}

/** HTTP-antwoord van de live API, ook bij 401/429. Gatewayfouten tellen als niet verbonden. */
export function meldApiAntwoord(status: number): void {
  if (status === 0 || status === 502 || status === 503 || status === 504) {
    meldApiVerbinding('niet-verbonden')
    return
  }
  meldApiVerbinding('verbonden')
}

export function meldApiOffline(): void {
  meldApiVerbinding('niet-verbonden')
}

export function leesApiVerbinding(): ApiVerbindingStand {
  return apiVerbinding
}

export function apiVerbindingGemetenRecent(ms: number): boolean {
  return apiVerbinding !== 'controleren' && Date.now() - apiVerbindingGemetenOp < ms
}

export function abonneerApiVerbinding(luister: () => void): () => void {
  apiVerbindingLuisteraars.add(luister)
  return () => {
    apiVerbindingLuisteraars.delete(luister)
  }
}

/** Koppel abort van useCrmQuery aan in-flight HTTP (incl. 429-wacht). */
export async function metUiAbort<T>(signal: AbortSignal, werk: () => Promise<T>): Promise<T> {
  const vorige = uiAbortSignal
  uiAbortSignal = signal
  try {
    return await werk()
  } finally {
    // Alleen herstellen als deze aanroep nog de actieve UI-scope is.
    // Anders kan Strict Mode een afgebroken signaal laten hangen en latere saves aborten.
    if (uiAbortSignal === signal) {
      uiAbortSignal = vorige && !vorige.aborted ? vorige : null
    }
  }
}

function gooiAlsGeabort(signal?: AbortSignal | null): void {
  if (signal?.aborted) {
    throw new DOMException('Aborted', 'AbortError')
  }
}

async function respecteerRateLimit(signal?: AbortSignal | null): Promise<void> {
  gooiAlsGeabort(signal)
  const rest = rateLimitTot - Date.now()
  if (rest <= 0) return
  await new Promise<void>((resolve, reject) => {
    if (signal?.aborted) {
      reject(new DOMException('Aborted', 'AbortError'))
      return
    }
    const timer = window.setTimeout(() => resolve(), rest)
    const opAbort = () => {
      window.clearTimeout(timer)
      reject(new DOMException('Aborted', 'AbortError'))
    }
    signal?.addEventListener('abort', opAbort, { once: true })
  })
}

/** @internal Alleen voor unit-tests. */
export function resetHttpClientVoorTests(): void {
  crmPoortOpen = true
  lopendeVerzoeken = 0
  wachtrij.length = 0
  rateLimitTot = 0
  rateLimitHerstelTot = 0
  rateLimitStraf = 0
  uiAbortSignal = null
  getInFlight.clear()
  resetPatientPadVoorTests()
  apiVerbinding = 'controleren'
  apiVerbindingGemetenOp = 0
}

function registreer429(response: Response, poging: number): number {
  rateLimitStraf = Math.min(rateLimitStraf + 1, 5)
  const header = Number(response.headers.get('Retry-After'))
  // Max 2.5s: 10s-wacht hield Overzicht-spinner vast (logs notifications 429).
  const basis =
    Number.isFinite(header) && header > 0
      ? Math.min(header * 1000, 2_500)
      : Math.min(1_500 * poging * rateLimitStraf, 2_500)
  const jitter = Math.floor(Math.random() * 300)
  const ms = basis + jitter
  const tot = Date.now() + ms
  rateLimitTot = Math.max(rateLimitTot, tot)
  rateLimitHerstelTot = Math.max(rateLimitHerstelTot, tot + 3_000)
  return ms
}

function registreerSucces(): void {
  if (Date.now() >= rateLimitTot) rateLimitStraf = Math.max(0, rateLimitStraf - 1)
}

async function metVerzoeklimiet<T>(werk: () => Promise<T>): Promise<T> {
  while (lopendeVerzoeken >= maxTegelijkNu()) {
    await respecteerRateLimit()
    if (lopendeVerzoeken < maxTegelijkNu()) break
    await new Promise<void>((resolve, reject) => {
      let klaar = false
      const vrijgeven = () => {
        if (klaar) return
        klaar = true
        clearTimeout(timer)
        resolve()
      }
      const timer = setTimeout(() => {
        if (klaar) return
        klaar = true
        const idx = wachtrij.indexOf(vrijgeven)
        if (idx >= 0) wachtrij.splice(idx, 1)
        logVeiligeFout('http', 'verzoek-wachtrij')
        reject(new ApiFout(429, 'storing', VEILIGE_FOUTMELDING))
      }, MAX_WACHT_OP_SLOT_MS)
      wachtrij.push(vrijgeven)
    })
  }
  lopendeVerzoeken += 1
  try {
    return await werk()
  } finally {
    lopendeVerzoeken -= 1
    wachtrij.shift()?.()
  }
}

async function fetchMetTimeoutEnInit(
  url: string,
  init: RequestInit,
): Promise<Response> {
  return fetchMetTimeout(url, init, FETCH_TIMEOUT_MS)
}

async function fetchLiveApi(url: string, init: RequestInit): Promise<Response> {
  try {
    const response = await metVerzoeklimiet(() => fetchMetTimeoutEnInit(url, init))
    meldApiAntwoord(response.status)
    return response
  } catch (fout) {
    if (!(fout instanceof DOMException && fout.name === 'AbortError')) meldApiAntwoord(0)
    throw fout
  }
}

/**
 * 429-wacht en token-refresh gebeuren buiten de concurrency-slot,
 * zodat andere navigatie niet achter retries blijft hangen.
 */
function padUitUrl(url: string): string {
  try {
    const doel = url.startsWith('http') ? new URL(url) : new URL(url, 'https://portaal.local')
    return `${doel.pathname}${doel.search}`
  } catch {
    return url
  }
}

/**
 * `patient/me` is de bedoelde route. Zolang die 403 of 404 geeft,
 * één keer hetzelfde verzoek via `patient/{subject}` doen.
 */
async function patientMeTerugvalAntwoord(
  url: string,
  init: RequestInit,
  eerste: Response,
): Promise<Response | null> {
  const pad = padUitUrl(url)
  if (!isPatientMePad(pad)) return null
  let terugvalPad: string | null = null
  try {
    terugvalPad = patientPadTerugval(pad)
  } catch {
    return null
  }
  if (!terugvalPad) return null
  const terugvalUrl = url.startsWith('http')
    ? url.replace(pad, terugvalPad)
    : terugvalPad
  const tweede = await fetchLiveApi(terugvalUrl, init)
  if (tweede.ok || (tweede.status !== 403 && tweede.status !== 404)) {
    onthoudPatientMeTerugval()
    return tweede
  }
  return eerste
}

async function fetchMetTokenRetry(
  url: string,
  init: RequestInit,
  s2s?: boolean,
  geenRetry = false,
): Promise<Response> {
  // GET's worden gedeeld tussen Strict Mode-remounts. Een unmount mag die gedeelde
  // leesactie niet afbreken, anders start de volgende mount hetzelfde verzoek opnieuw.
  const gedeeldeLeesactie = isLeesverzoek(init) && !init.signal
  const signal = gedeeldeLeesactie ? null : (init.signal ?? uiAbortSignal)
  const initMetAbort = signal && init.signal !== signal ? { ...init, signal } : init
  gooiAlsGeabort(signal)
  // Soft-fail: niet achter andermans cooldown aan wachten.
  if (geenRetry && isCrmRateLimited()) {
    meldApiAntwoord(429)
    throw new ApiFout(429, 'storing', VEILIGE_FOUTMELDING)
  }
  await respecteerRateLimit(signal)
  let response = await fetchLiveApi(url, initMetAbort)
  if (response.ok) registreerSucces()
  // Kritieke calls (naw): altijd 1× wachten+retrien. Soft-calls: geen retry (caller vangt).
  const magRetry = !geenRetry && isLeesverzoek(init)
  for (let poging = 1; response.status === 429 && magRetry && poging <= 1; poging += 1) {
    registreer429(response, poging)
    gooiAlsGeabort(signal)
    await respecteerRateLimit(signal)
    gooiAlsGeabort(signal)
    response = await fetchLiveApi(url, initMetAbort)
    if (response.ok) registreerSucces()
  }
  if (response.status === 429) {
    registreer429(response, 3)
  }
  if (!s2s && (response.status === 403 || response.status === 404)) {
    const terugval = await patientMeTerugvalAntwoord(url, initMetAbort, response)
    if (terugval) return terugval
  }
  if (response.status !== 401 || s2s) return response
  if (!leesRefreshToken() && !heeftRefreshCookieVlag()) return response
  const vernieuwd = await vernieuwTokens()
  if (!vernieuwd) return response
  const headers = new Headers(init.headers)
  const token = leesAccessToken()
  if (token) headers.set('Authorization', `Bearer ${token}`)
  gooiAlsGeabort(signal)
  await respecteerRateLimit(signal)
  return metVerzoeklimiet(() => fetchMetTimeoutEnInit(url, { ...initMetAbort, headers }))
}

const getInFlight = new Map<string, Promise<unknown>>()

export async function apiRequest<T>(pad: string, opties: RequestOpties = {}): Promise<T> {
  const methode = opties.method ?? 'GET'
  if (methode === 'GET' && !opties.signal) {
    const sleutel = `${opties.s2s ? 's2s' : 'api'}:${pad}`
    const bestaand = getInFlight.get(sleutel)
    if (bestaand) return bestaand as Promise<T>
    const werk = apiRequestEenmalig<T>(pad, opties).finally(() => {
      if (getInFlight.get(sleutel) === werk) getInFlight.delete(sleutel)
    })
    getInFlight.set(sleutel, werk)
    return werk
  }
  return apiRequestEenmalig<T>(pad, opties)
}

async function apiRequestEenmalig<T>(pad: string, opties: RequestOpties): Promise<T> {
  let url: string
  try {
    url = bouwUrl(pad, opties.s2s)
  } catch (err) {
    if (err instanceof ApiFout) throw err
    throw new ApiFout(503, 'api-niet-gebouwd', API_NIET_GEBOUWD_MELDING)
  }

  const headers = await bearerHeaders('application/json', opties.s2s)
  if (opties.body !== undefined) {
    headers['Content-Type'] = 'application/json'
  }

  let response: Response
  try {
    response = await fetchMetTokenRetry(
      url,
      {
        method: opties.method ?? 'GET',
        headers,
        body: opties.body !== undefined ? JSON.stringify(opties.body) : undefined,
        signal: opties.signal,
        credentials: 'same-origin',
        cache: 'no-store',
      },
      opties.s2s,
      opties.geenRetry === true || softCrmMode,
    )
  } catch (fout) {
    if (fout instanceof ApiFout) throw fout
    // Navigatie/unmount: niet als "storing" maskeren.
    if (fout instanceof DOMException && fout.name === 'AbortError') throw fout
    logVeiligeFout('http', 'netwerk')
    throw new ApiFout(0, 'storing', VEILIGE_FOUTMELDING)
  }

  return verwerkResponse<T>(response)
}

function xhrNaarResponse(xhr: XMLHttpRequest): Response {
  return new Response(xhr.responseText, {
    status: xhr.status,
    headers: { 'Content-Type': xhr.getResponseHeader('Content-Type') ?? 'application/json' },
  })
}

function verstuurUpload(
  url: string,
  formData: FormData,
  token: string | null,
  opties: { signal?: AbortSignal; onVoortgang?: (percentage: number) => void },
): Promise<XMLHttpRequest> {
  return new Promise((resolve, reject) => {
    const xhr = new XMLHttpRequest()
    xhr.open('POST', url)
    xhr.withCredentials = true
    xhr.setRequestHeader('Accept', 'application/json')
    if (token) xhr.setRequestHeader('Authorization', `Bearer ${token}`)
    xhr.upload.onprogress = (event) => {
      if (!event.lengthComputable || event.total <= 0) return
      opties.onVoortgang?.(Math.min(100, Math.round((event.loaded / event.total) * 100)))
    }
    xhr.onload = () => resolve(xhr)
    xhr.onerror = () => reject(new ApiFout(0, 'storing', VEILIGE_FOUTMELDING))
    xhr.onabort = () => reject(new ApiFout(0, 'storing', 'Upload geannuleerd.'))
    if (opties.signal) {
      if (opties.signal.aborted) {
        xhr.abort()
        return
      }
      opties.signal.addEventListener('abort', () => xhr.abort(), { once: true })
    }
    xhr.send(formData)
  })
}

/** Multipart-upload met voortgang van 0 tot 100. */
export async function apiUploadMetVoortgang<T>(
  pad: string,
  formData: FormData,
  opties: { signal?: AbortSignal; onVoortgang?: (percentage: number) => void } = {},
): Promise<T> {
  const url = bouwUrl(pad)
  await zorgVoorGeldigAccessToken()
  opties.onVoortgang?.(0)
  let xhr: XMLHttpRequest
  try {
    xhr = await verstuurUpload(url, formData, leesAccessToken(), opties)
    if (xhr.status === 401) {
      const vernieuwd = await vernieuwTokens()
      if (vernieuwd) xhr = await verstuurUpload(url, formData, leesAccessToken(), opties)
    }
    if (xhr.status === 403 || xhr.status === 404) {
      let terugvalPad: string | null = null
      try {
        terugvalPad = isPatientMePad(pad) ? patientPadTerugval(pad) : null
      } catch {
        terugvalPad = null
      }
      if (terugvalPad) {
        const tweede = await verstuurUpload(bouwUrl(terugvalPad), formData, leesAccessToken(), opties)
        if (tweede.status !== 403 && tweede.status !== 404) {
          onthoudPatientMeTerugval()
          xhr = tweede
        }
      }
    }
  } catch (fout) {
    if (fout instanceof ApiFout) throw fout
    logVeiligeFout('http', 'netwerk')
    throw new ApiFout(0, 'storing', VEILIGE_FOUTMELDING)
  }
  const resultaat = await verwerkResponse<T>(xhrNaarResponse(xhr))
  opties.onVoortgang?.(100)
  return resultaat
}

/** Multipart-upload (geen Content-Type: browser zet boundary). */
export async function apiUpload<T>(
  pad: string,
  formData: FormData,
  opties: { signal?: AbortSignal } = {},
): Promise<T> {
  const url = bouwUrl(pad)
  const headers = await bearerHeaders('application/json')

  let response: Response
  try {
    response = await fetchMetTokenRetry(url, {
      method: 'POST',
      headers,
      body: formData,
      signal: opties.signal,
      credentials: 'same-origin',
      cache: 'no-store',
    })
  } catch {
    logVeiligeFout('http', 'netwerk')
    throw new ApiFout(0, 'storing', VEILIGE_FOUTMELDING)
  }

  return verwerkResponse<T>(response)
}

/** Binary download (blob). */
export async function apiDownload(
  pad: string,
  opties: { signal?: AbortSignal } = {},
): Promise<Blob> {
  const url = bouwUrl(pad)
  const headers = await bearerHeaders('*/*')

  let response: Response
  try {
    response = await fetchMetTokenRetry(url, {
      method: 'GET',
      headers,
      signal: opties.signal,
      credentials: 'same-origin',
      cache: 'no-store',
    })
  } catch (fout) {
    if (fout instanceof ApiFout) throw fout
    logVeiligeFout('http', 'netwerk')
    throw new ApiFout(0, 'storing', VEILIGE_FOUTMELDING)
  }

  const blob = await verwerkResponse<Blob>(response, { expectBlob: true })
  const type = blob.type.toLowerCase()
  // Een foutpagina of actieve inhoud mag niet als bestand worden geopend.
  if (
    type.includes('text/html') ||
    type.includes('application/json') ||
    type.includes('svg') ||
    type.includes('javascript') ||
    type.includes('xhtml')
  ) {
    logVeiligeFout('http', 'download-geen-bestand')
    throw new ApiFout(502, 'storing', VEILIGE_FOUTMELDING)
  }
  try {
    return await veiligeBlob(blob)
  } catch {
    logVeiligeFout('http', 'download-geen-bestand')
    throw new ApiFout(502, 'storing', VEILIGE_FOUTMELDING)
  }
}
