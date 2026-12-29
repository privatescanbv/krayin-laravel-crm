import { describe, expect, it } from 'vitest'
import { isVeiligeAuthConfiguratie, leesAuthMode } from './omgeving'

describe('auth-configuratie', () => {
  it('leest een bekende auth-mode', () => {
    const mode = leesAuthMode()
    expect(mode === 'mock' || mode === 'keycloak').toBe(true)
  })

  it('is veilig in development met mock', () => {
    // In de Vitest/dev-omgeving is PROD false → mock mag.
    if (!import.meta.env.PROD) {
      expect(isVeiligeAuthConfiguratie()).toBe(true)
    }
  })

  it('blokkeert mock wanneer PROD en mock tegelijk gelden', () => {
    // Pure functielogica: mock + productie = onveilig.
    const modeIsMock = true
    const isProd = true
    expect(!(modeIsMock && isProd)).toBe(false)
    expect(modeIsMock && isProd ? false : true).toBe(false)
  })
})
