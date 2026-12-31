import { beforeEach, describe, expect, it, vi } from 'vitest'
import { JURIDISCH_VERSIE } from '@/schermen/juridisch/inhoud'
import {
  heeftVoorwaardenAkkoord,
  leesLokaalVoorwaardenAkkoord,
  schrijfLokaalVoorwaardenAkkoord,
  wisVoorwaardenCache,
} from './voorwaardenAkkoord'

vi.mock('@/api', () => ({
  krijgCrm: () => ({
    haalVoorkeuren: async () => ({ termsAcceptedVersion: undefined }),
  }),
}))

vi.mock('@/auth/tokenOpslag', () => ({
  leesAccessToken: () => 'token',
}))

vi.mock('@/api/patientId', () => ({
  leesKeycloakSubject: () => 'user-1',
}))

describe('voorwaardenAkkoord', () => {
  beforeEach(() => {
    localStorage.clear()
    wisVoorwaardenCache()
    vi.unstubAllGlobals()
  })

  it('bewaart het Keycloak-subject niet in localStorage', () => {
    schrijfLokaalVoorwaardenAkkoord('user-1')
    expect(leesLokaalVoorwaardenAkkoord('user-1')).toBe(false)
    expect(localStorage.getItem('pp.voorwaarden.versie')).toBeNull()
  })

  it('accepteert geen anoniem voorwaardenakkoord', () => {
    schrijfLokaalVoorwaardenAkkoord(null)
    expect(leesLokaalVoorwaardenAkkoord(null)).toBe(false)
    expect(JURIDISCH_VERSIE).toBeTruthy()
  })

  it('vraagt niet opnieuw als de portalserver het akkoord al heeft', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn(async () => ({
        ok: true,
        json: async () => ({ ok: true, versie: JURIDISCH_VERSIE }),
      })),
    )
    await expect(heeftVoorwaardenAkkoord('user-1')).resolves.toBe(true)
    expect(leesLokaalVoorwaardenAkkoord('user-1')).toBe(false)
  })
})
