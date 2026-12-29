import { describe, expect, it, beforeEach } from 'vitest'
import { bewaarTokens, heeftGeldigeSessie, leesAccessToken, wisTokens } from './tokenOpslag'

describe('tokenhouder', () => {
  beforeEach(() => {
    wisTokens()
    localStorage.clear()
    sessionStorage.clear()
  })

  it('bewaart tokens alleen in geheugen', () => {
    bewaarTokens({ accessToken: 'abc' })
    expect(leesAccessToken()).toBe('abc')
    expect(localStorage.length).toBe(0)
    expect(sessionStorage.length).toBe(0)
  })

  it('wist tokens bij logout', () => {
    bewaarTokens({ accessToken: 'abc' })
    wisTokens()
    expect(leesAccessToken()).toBeNull()
    expect(heeftGeldigeSessie()).toBe(false)
  })

  it('houdt de sessie vast als het access-token verlopen is maar refresh-cookie er is', () => {
    bewaarTokens({
      accessToken: 'abc',
      heeftRefreshCookie: true,
      expiresAt: Date.now() - 1_000,
    })
    expect(heeftGeldigeSessie()).toBe(true)
  })

  it('beeindigt de sessie als access verlopen is zonder refresh-pad', () => {
    bewaarTokens({
      accessToken: 'abc',
      expiresAt: Date.now() - 1_000,
    })
    expect(heeftGeldigeSessie()).toBe(false)
  })
})
