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

export async function verifieerTweeFactorCode(code: string): Promise<boolean> {
  try {
    const response = await authFetch('/auth/sessie/2fa/verifieer', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ code: code.trim() }),
    })
    return response.ok
  } catch {
    logVeiligeFout('2fa', 'verifieer')
    return false
  }
}
