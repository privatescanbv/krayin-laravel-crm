import { describe, expect, it } from 'vitest'

/**
 * Documenteert de productieregel: mock-auth + PROD mag het portaal niet tonen.
 * De runtime-check zit in isVeiligeAuthConfiguratie().
 */
describe('productie mock-blokkade', () => {
  it('definieert de blokkadeformule', () => {
    const magStarten = (authMode: string, prod: boolean) =>
      !(authMode === 'mock' && prod)
    expect(magStarten('mock', true)).toBe(false)
    expect(magStarten('mock', false)).toBe(true)
    expect(magStarten('keycloak', true)).toBe(true)
  })
})
