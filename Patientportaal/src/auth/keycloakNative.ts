/**
 * Native APK: rechtstreeks Keycloak, zonder portal- of ibmhub-tussenstation.
 * Refresh-token blijft in geheugen, niet in webstorage.
 */

import { leesKeycloakConfig } from '@/beveiliging/omgeving'
import { fetchMetTimeout } from './fetchMetTimeout'

export interface KeycloakNativeSessie {
  accessToken: string
  refreshToken: string
  idToken?: string
  expiresAt?: number
}

function tokenUrl(): string {
  const cfg = leesKeycloakConfig()
  const basis = cfg.url.replace(/\/$/, '')
  if (!basis || !cfg.realm || !cfg.clientId) {
    throw new Error('verbinding')
  }
  return `${basis}/realms/${encodeURIComponent(cfg.realm)}/protocol/openid-connect/token`
}

function logoutUrl(): string {
  const cfg = leesKeycloakConfig()
  const basis = cfg.url.replace(/\/$/, '')
  return `${basis}/realms/${encodeURIComponent(cfg.realm)}/protocol/openid-connect/logout`
}

async function vraagToken(body: URLSearchParams): Promise<KeycloakNativeSessie> {
  let response: Response
  try {
    response = await fetchMetTimeout(
      tokenUrl(),
      {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded',
          Accept: 'application/json',
        },
        body: body.toString(),
        credentials: 'omit',
        cache: 'no-store',
      },
      15_000,
    )
  } catch {
    throw new Error('verbinding')
  }

  if (response.status === 400 || response.status === 401) {
    throw new Error('onjuist')
  }
  if (!response.ok) {
    throw new Error('verbinding')
  }

  const data = (await response.json()) as {
    access_token?: string
    refresh_token?: string
    id_token?: string
    expires_in?: number
  }
  if (!data.access_token || !data.refresh_token) {
    throw new Error('opnieuw')
  }
  return {
    accessToken: data.access_token,
    refreshToken: data.refresh_token,
    idToken: data.id_token,
    expiresAt: data.expires_in ? Date.now() + data.expires_in * 1000 : undefined,
  }
}

export async function loginViaKeycloak(
  email: string,
  wachtwoord: string,
): Promise<KeycloakNativeSessie> {
  const cfg = leesKeycloakConfig()
  return vraagToken(
    new URLSearchParams({
      grant_type: 'password',
      client_id: cfg.clientId,
      username: email,
      password: wachtwoord,
      scope: 'openid',
    }),
  )
}

export async function vernieuwViaKeycloak(refreshToken: string): Promise<KeycloakNativeSessie> {
  const cfg = leesKeycloakConfig()
  return vraagToken(
    new URLSearchParams({
      grant_type: 'refresh_token',
      client_id: cfg.clientId,
      refresh_token: refreshToken,
    }),
  )
}

export async function logoutViaKeycloak(refreshToken: string): Promise<void> {
  const cfg = leesKeycloakConfig()
  if (!cfg.url || !cfg.realm || !cfg.clientId || !refreshToken) return
  try {
    await fetchMetTimeout(
      logoutUrl(),
      {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded',
          Accept: 'application/json',
        },
        body: new URLSearchParams({
          client_id: cfg.clientId,
          refresh_token: refreshToken,
        }).toString(),
        credentials: 'omit',
        cache: 'no-store',
      },
      8_000,
    )
  } catch {
    /* uitloggen lokaal gaat altijd door */
  }
}
