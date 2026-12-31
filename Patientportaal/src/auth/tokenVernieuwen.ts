/**
 * Vernieuwt het Keycloak access-token.
 * Refresh-token blijft in de httpOnly-cookie en komt niet in JavaScript.
 */

import { gebruiktDirecteKeycloak, leesAuthMode } from '@/beveiliging/omgeving'
import { logVeiligeFout } from '@/beveiliging/fouten'
import {
  accessTokenBijnaVerlopen,
  bewaarTokens,
  heeftRefreshCookieVlag,
  leesTokens,
  markeerRefreshCookie,
} from './tokenOpslag'
import { vernieuwViaCookie } from './sessieCookie'
import { vernieuwViaKeycloak } from './keycloakNative'

type SessieVerlopen = () => void

let sessieVerlopen: SessieVerlopen | null = null
let lopend: Promise<boolean> | null = null
/** Na een mislukte cookie-refresh even niet opnieuw proberen. */
let cookieCooldownTot = 0

export function registreerSessieVerlopenHandler(handler: SessieVerlopen | null): void {
  sessieVerlopen = handler
}

function leesJwtExpMs(token: string): number | undefined {
  try {
    const deel = token.split('.')[1]
    if (!deel) return undefined
    const json = atob(deel.replace(/-/g, '+').replace(/_/g, '/'))
    const parsed = JSON.parse(json) as { exp?: number }
    return parsed.exp ? parsed.exp * 1000 : undefined
  } catch {
    return undefined
  }
}

async function doeVernieuwenViaCookie(): Promise<boolean | 'tijdelijk'> {
  if (Date.now() < cookieCooldownTot) return 'tijdelijk'
  const viaCookie = await vernieuwViaCookie()
  if (!viaCookie) {
    cookieCooldownTot = Date.now() + 60_000
    logVeiligeFout('auth', 'cookie-refresh-mislukt')
    if (heeftRefreshCookieVlag() && !leesTokens()?.accessToken && !leesTokens()?.heeftRefreshCookie) {
      sessieVerlopen?.()
    }
    return false
  }
  bewaarTokens({
    accessToken: viaCookie.accessToken,
    idToken: viaCookie.idToken,
    expiresAt: viaCookie.expiresAt ?? leesJwtExpMs(viaCookie.accessToken),
    heeftRefreshCookie: true,
  })
  markeerRefreshCookie(true)
  cookieCooldownTot = 0
  return true
}

async function doeVernieuwenViaKeycloak(): Promise<boolean> {
  const refresh = leesTokens()?.refreshToken
  if (!refresh) return false
  try {
    const sessie = await vernieuwViaKeycloak(refresh)
    bewaarTokens({
      accessToken: sessie.accessToken,
      refreshToken: sessie.refreshToken,
      idToken: sessie.idToken,
      expiresAt: sessie.expiresAt ?? leesJwtExpMs(sessie.accessToken),
      heeftRefreshCookie: false,
    })
    return true
  } catch {
    logVeiligeFout('auth', 'keycloak-refresh-mislukt')
    return false
  }
}

async function doeVernieuwen(opties: { cookieToegestaan?: boolean } = {}): Promise<boolean> {
  if (leesAuthMode() !== 'keycloak') return false
  if (gebruiktDirecteKeycloak()) return doeVernieuwenViaKeycloak()
  if (!opties.cookieToegestaan && !heeftRefreshCookieVlag()) return false
  const viaCookie = await doeVernieuwenViaCookie()
  return viaCookie === true
}

export function vernieuwTokens(): Promise<boolean> {
  if (!lopend) {
    lopend = doeVernieuwen({ cookieToegestaan: true }).finally(() => {
      lopend = null
    })
  }
  return lopend
}

/** Zorgt dat een bijna verlopen access-token eerst wordt vernieuwd. */
export async function zorgVoorGeldigAccessToken(): Promise<void> {
  if (leesAuthMode() !== 'keycloak') return
  if (!accessTokenBijnaVerlopen()) return
  await vernieuwTokens()
}

/** Herstelt een sessie na F5 via de httpOnly refresh-cookie. */
export async function herstelSessieUitCookie(): Promise<boolean> {
  if (leesAuthMode() !== 'keycloak') return false
  if (leesTokens()?.accessToken && !accessTokenBijnaVerlopen()) return true
  if (Date.now() < cookieCooldownTot) return false

  if (!lopend) {
    lopend = doeVernieuwen({ cookieToegestaan: true }).finally(() => {
      lopend = null
    })
  }
  return lopend
}
