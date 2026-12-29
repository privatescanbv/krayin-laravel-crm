import { afterEach, describe, expect, it, vi } from 'vitest'
import { vernieuwViaCookie } from './sessieCookie'

describe('vernieuwViaCookie', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('ziet 204 zonder sessiecookie als uitgelogd', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn(async () => new Response(null, { status: 204 })),
    )
    await expect(vernieuwViaCookie()).resolves.toBeNull()
  })

  it('geeft tokens terug bij een geldige vernieuwing', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn(async () =>
        Response.json({
          access_token: 'access',
          id_token: 'id',
          expires_in: 60,
        }),
      ),
    )
    const resultaat = await vernieuwViaCookie()
    expect(resultaat?.accessToken).toBe('access')
    expect(resultaat?.idToken).toBe('id')
  })
})
