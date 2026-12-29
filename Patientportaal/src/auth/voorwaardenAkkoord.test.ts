import { beforeEach, describe, expect, it, vi } from 'vitest'
import { JURIDISCH_VERSIE } from '@/schermen/juridisch/inhoud'
import { veiligSchrijven } from '@/beveiliging/opslag'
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

  it('vraagt opnieuw bij een andere versie', () => {
    veiligSchrijven('pp.voorwaarden.versie', `user-1|oud`)
    expect(leesLokaalVoorwaardenAkkoord('user-1')).toBe(false)
  })

  it('koppelt akkoord aan de gebruiker', () => {
    schrijfLokaalVoorwaardenAkkoord('user-1')
    expect(leesLokaalVoorwaardenAkkoord('user-1')).toBe(true)
    expect(leesLokaalVoorwaardenAkkoord('user-2')).toBe(false)
  })

  it('accepteert geen anoniem voorwaardenakkoord', () => {
    schrijfLokaalVoorwaardenAkkoord(null)
    expect(leesLokaalVoorwaardenAkkoord(null)).toBe(false)
    expect(leesLokaalVoorwaardenAkkoord('user-1')).toBe(false)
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
    expect(leesLokaalVoorwaardenAkkoord('user-1')).toBe(true)
  })
})
