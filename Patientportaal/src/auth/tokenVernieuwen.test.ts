import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { bewaarTokens, leesAccessToken, leesRefreshToken, wisTokens } from './tokenOpslag'
import { vernieuwTokens, zorgVoorGeldigAccessToken } from './tokenVernieuwen'
import { vernieuwViaCookie } from './sessieCookie'

vi.mock('@/beveiliging/omgeving', () => ({
  leesAuthMode: () => 'keycloak',
  isNativeSchil: () => false,
  gebruiktDirecteKeycloak: () => false,
  leesKeycloakConfig: () => ({
    url: 'https://sso.example',
    realm: 'crm',
    clientId: 'patient-portal',
  }),
}))

vi.mock('./sessieCookie', () => ({
  wisRefreshCookie: vi.fn(async () => undefined),
  vernieuwViaCookie: vi.fn(async () => null),
}))

describe('token vernieuwen', () => {
  beforeEach(() => {
    wisTokens()
    vi.mocked(vernieuwViaCookie).mockReset()
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    wisTokens()
  })

  it('vervangt het access-token via cookie-refresh (geen refresh in JS)', async () => {
    bewaarTokens({
      accessToken: 'oud',
      expiresAt: Date.now() - 1_000,
      heeftRefreshCookie: true,
    })
    vi.mocked(vernieuwViaCookie).mockResolvedValue({
      accessToken: 'nieuw',
      expiresAt: Date.now() + 300_000,
    })

    await expect(vernieuwTokens()).resolves.toBe(true)
    expect(leesAccessToken()).toBe('nieuw')
    expect(leesRefreshToken()).toBeNull()
  })

  it('vernieuwt vóór een call als het token bijna verlopen is', async () => {
    bewaarTokens({
      accessToken: 'oud',
      expiresAt: Date.now() + 5_000,
      heeftRefreshCookie: true,
    })
    vi.mocked(vernieuwViaCookie).mockResolvedValue({
      accessToken: 'nieuw',
      expiresAt: Date.now() + 300_000,
    })

    await zorgVoorGeldigAccessToken()
    expect(vernieuwViaCookie).toHaveBeenCalledOnce()
    expect(leesAccessToken()).toBe('nieuw')
  })

  it('houdt de sessie vast als vernieuwen tijdelijk wordt begrensd', async () => {
    bewaarTokens({
      accessToken: 'oud',
      expiresAt: Date.now() - 1_000,
      heeftRefreshCookie: true,
    })
    vi.mocked(vernieuwViaCookie).mockResolvedValue(null)

    await expect(vernieuwTokens()).resolves.toBe(false)
    expect(leesAccessToken()).toBe('oud')
  })
})
