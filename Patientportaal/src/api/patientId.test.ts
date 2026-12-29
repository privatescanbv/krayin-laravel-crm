import { afterEach, describe, expect, it } from 'vitest'
import { bewaarTokens, wisTokens } from '@/auth/tokenOpslag'
import { apiRequest, resetHttpClientVoorTests } from './httpClient'
import {
  isEigenPatientPad,
  patientPad,
  resetPatientPadVoorTests,
} from './patientId'

function tokenMetSubject(sub: string): string {
  const payload = btoa(JSON.stringify({ sub })).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/g, '')
  return `kop.${payload}.sig`
}

describe('patientPad', () => {
  afterEach(() => {
    wisTokens()
    resetPatientPadVoorTests()
    resetHttpClientVoorTests()
  })

  it('gebruikt patient/me zolang die route niet is teruggevallen', () => {
    bewaarTokens({ accessToken: tokenMetSubject('patient-1') })
    expect(patientPad('/naw')).toBe('/api/patient/me/naw')
    expect(patientPad('forms?per_page=50')).toBe('/api/patient/me/forms?per_page=50')
  })

  it('valt terug op het subject als patient/me 403 geeft en het subjectpad werkt', async () => {
    bewaarTokens({ accessToken: tokenMetSubject('patient-1') })
    const gezien: string[] = []
    const fetchMock = async (url: string) => {
      gezien.push(String(url))
      if (String(url).includes('/api/patient/me/')) {
        return new Response(JSON.stringify({ message: 'nee' }), {
          status: 403,
          headers: { 'Content-Type': 'application/json' },
        })
      }
      return new Response(JSON.stringify({ ok: true }), {
        status: 200,
        headers: { 'Content-Type': 'application/json' },
      })
    }
    globalThis.fetch = fetchMock as typeof fetch

    await expect(apiRequest<{ ok: boolean }>(patientPad('/naw'))).resolves.toEqual({ ok: true })
    expect(gezien.some((url) => url.includes('/api/patient/me/naw'))).toBe(true)
    expect(gezien.some((url) => url.includes('/api/patient/patient-1/naw'))).toBe(true)
    expect(patientPad('/counters')).toBe('/api/patient/patient-1/counters')
  })

  it('herkent zowel me-paden als subjectpaden als eigen patientpad', () => {
    bewaarTokens({ accessToken: tokenMetSubject('patient-1') })
    expect(isEigenPatientPad('/api/patient/me/messages/1/attachments/2/download')).toBe(true)
    expect(isEigenPatientPad('/api/patient/patient-1/documents/3/download')).toBe(true)
    expect(isEigenPatientPad('/api/patient/ander/documents/3/download')).toBe(false)
  })
})
