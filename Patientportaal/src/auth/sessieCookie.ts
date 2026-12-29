/**
 * Client voor same-origin httpOnly refresh-cookie.
 * Access-token blijft in geheugen; refresh-token blijft in de cookie (niet in JS).
 */

import { logVeiligeFout } from '@/beveiliging/fouten'
import { fetchMetTimeout } from './fetchMetTimeout'

export interface CookieVernieuwResultaat {
  accessToken: string
  idToken?: string
  expiresAt?: number
}

export interface SessieLoginResultaat {
  accessToken: string
  idToken?: string
  expiresAt?: number
}

/** Logt in via de portalserver. Het refresh-token blijft op de server en in de httpOnly-cookie. */
export async function loginViaSessie(email: string, wachtwoord: string): Promise<SessieLoginResultaat> {
  let response: Response
  try {
    response = await fetchMetTimeout(
      '/auth/sessie/login',
      {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify({ email, password: wachtwoord }),
        credentials: 'same-origin',
        cache: 'no-store',
      },
      15_000,
    )
  } catch {
    throw new Error('verbinding')
  }
  if (response.status === 401 || response.status === 400) {
    throw new Error('onjuist')
  }
  if (!response.ok) {
    throw new Error('verbinding')
  }
  const data = (await response.json()) as {
    access_token?: string
    id_token?: string
    expires_in?: number
  }
  if (!data.access_token) throw new Error('opnieuw')
  return {
    accessToken: data.access_token,
    idToken: data.id_token,
    expiresAt: data.expires_in ? Date.now() + data.expires_in * 1000 : undefined,
  }
}

/** Zet een door Keycloak uitgegeven refresh-token in de httpOnly-cookie (PKCE). */
export async function koppelViaSessie(
  accessToken: string,
  refreshToken: string,
): Promise<SessieLoginResultaat> {
  const response = await fetchMetTimeout(
    '/auth/sessie/koppel',
    {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify({ access_token: accessToken, refresh_token: refreshToken }),
      credentials: 'same-origin',
      cache: 'no-store',
    },
    15_000,
  )
  if (!response.ok) throw new Error('verbinding')
  const data = (await response.json()) as {
    access_token?: string
    id_token?: string
    expires_in?: number
  }
  if (!data.access_token) throw new Error('opnieuw')
  return {
    accessToken: data.access_token,
    idToken: data.id_token,
    expiresAt: data.expires_in ? Date.now() + data.expires_in * 1000 : undefined,
  }
}

/** @deprecated Refresh-token wordt niet meer vanuit de browser gezet. */
export async function bewaarRefreshCookie(_refreshToken: string): Promise<void> {
  logVeiligeFout('auth', 'cookie-bewaar-geweigerd')
}

/** Wist de httpOnly refresh-cookie. */
export async function wisRefreshCookie(): Promise<void> {
  try {
    await fetchMetTimeout(
      '/auth/sessie',
      {
        method: 'DELETE',
        credentials: 'same-origin',
        cache: 'no-store',
      },
      8_000,
    )
  } catch {
    logVeiligeFout('auth', 'cookie-wis')
  }
}

/**
 * Vernieuwt tokens via de httpOnly-cookie (F5-herstel + access-refresh).
 * @returns null bij geen cookie, tijdelijke fout, of afgewezen refresh
 */
export async function vernieuwViaCookie(): Promise<CookieVernieuwResultaat | null> {
  let response: Response
  try {
    response = await fetchMetTimeout(
      '/auth/sessie/vernieuw',
      {
        method: 'POST',
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
        cache: 'no-store',
      },
      10_000,
    )
  } catch {
    logVeiligeFout('auth', 'cookie-refresh-netwerk')
    return null
  }

  if (response.status === 204) {
    return null
  }
  if (response.status === 429) {
    logVeiligeFout('auth', 'cookie-refresh-429')
    return null
  }
  if (!response.ok) {
    logVeiligeFout('auth', `cookie-refresh-${response.status}`)
    return null
  }

  try {
    const data = (await response.json()) as {
      access_token?: string
      id_token?: string
      expires_in?: number
    }
    if (!data.access_token) return null
    return {
      accessToken: data.access_token,
      idToken: data.id_token,
      expiresAt: data.expires_in ? Date.now() + data.expires_in * 1000 : undefined,
    }
  } catch {
    logVeiligeFout('auth', 'cookie-refresh-json')
    return null
  }
}
