import { afterEach, describe, expect, it, vi } from 'vitest'
import { loginViaKeycloak } from './keycloakNative'

describe('loginViaKeycloak', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('vraagt tokens rechtstreeks bij Keycloak', async () => {
    const fetchMock = vi.fn(async (url: string, init?: RequestInit) => {
      expect(String(url)).toContain('/protocol/openid-connect/token')
      expect(String(url)).not.toContain('ibmhub')
      expect(String(init?.body)).toContain('grant_type=password')
      return Response.json({
        access_token: 'access',
        refresh_token: 'refresh',
        id_token: 'id',
        expires_in: 60,
      })
    })
    vi.stubGlobal('fetch', fetchMock)

    const sessie = await loginViaKeycloak('patiënt@voorbeeld.nl', 'geheim')
    expect(sessie.accessToken).toBe('access')
    expect(sessie.refreshToken).toBe('refresh')
    expect(fetchMock).toHaveBeenCalledOnce()
  })

  it('zet foute gegevens om naar onjuist', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn(async () => Response.json({ error: 'invalid_grant' }, { status: 401 })),
    )
    await expect(loginViaKeycloak('a@b.nl', 'fout')).rejects.toThrow('onjuist')
  })
})
