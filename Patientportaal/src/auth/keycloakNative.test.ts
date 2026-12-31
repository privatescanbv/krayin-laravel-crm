import { afterEach, describe, expect, it, vi } from 'vitest'
import { loginViaKeycloak } from './keycloakNative'

describe('loginViaKeycloak', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('weigert de wachtwoord-grant', async () => {
    const fetchMock = vi.fn()
    vi.stubGlobal('fetch', fetchMock)
    await expect(loginViaKeycloak('patiënt@voorbeeld.nl', 'geheim')).rejects.toThrow('opnieuw')
    expect(fetchMock).not.toHaveBeenCalled()
  })
})
