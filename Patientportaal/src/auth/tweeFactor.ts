/**
 * Client voor server-side tweestapsverificatie.
 * De code wordt nooit in de browser gemaakt of bewaard.
 */

import { leesAccessToken } from './tokenOpslag'
import { fetchMetTimeout } from './fetchMetTimeout'
import { logVeiligeFout } from '@/beveiliging/fouten'
async function authFetch(pad: string, init: RequestInit): Promise<Response> {
  const token = leesAccessToken()
  const headers = new Headers(init.headers)
  headers.set('Accept', 'application/json')
  if (token) headers.set('Authorization', `Bearer ${token}`)
  return fetchMetTimeout(
    pad,
    {
      ...init,
      headers,
      credentials: 'same-origin',
      cache: 'no-store',
    },
    12_000,
  )
}

export async function leesTweeFactorStand(): Promise<boolean> {
  try {
    const response = await authFetch('/auth/sessie/2fa', { method: 'GET' })
    if (!response.ok) return false
    const data = (await response.json()) as { geverifieerd?: boolean }
    return data.geverifieerd === true
  } catch {
    logVeiligeFout('2fa', 'stand')
    return false
  }
}

export async function leesTweeFactorAdres(): Promise<string> {
  try {
    const response = await authFetch('/auth/sessie/2fa', { method: 'GET' })
    if (!response.ok) return ''
    const data = (await response.json()) as { adres?: string }
    return typeof data.adres === 'string' ? data.adres : ''
  } catch {
    logVeiligeFout('2fa', 'adres')
    return ''
  }
}

export async function verstuurTweeFactorCode(opnieuw = false): Promise<boolean> {
  try {
    const response = await authFetch('/auth/sessie/2fa/verzend', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(opnieuw ? { opnieuw: true } : {}),
    })
    return response.ok
  } catch {
    logVeiligeFout('2fa', 'verzend')
    return false
  }
}

export async function verifieerTweeFactorCode(
  code: string,
): Promise<{ ok: boolean; accessToken?: string; idToken?: string; expiresAt?: number }> {
  try {
    const response = await authFetch('/auth/sessie/2fa/verifieer', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ code: code.trim() }),
    })
    if (!response.ok) return { ok: false }
    const data = (await response.json()) as {
      access_token?: string
      id_token?: string
      expires_in?: number
    }
    return {
      ok: true,
      accessToken: data.access_token,
      idToken: data.id_token,
      expiresAt: data.expires_in ? Date.now() + data.expires_in * 1000 : undefined,
    }
  } catch {
    logVeiligeFout('2fa', 'verifieer')
    return { ok: false }
  }
}
