import { afterEach, describe, expect, it } from 'vitest'
import { bewaarTokens, wisTokens } from '@/auth/tokenOpslag'
import { apiRequest, resetHttpClientVoorTests } from './httpClient'
import { zetDossierKeuze, wisDossierKeuze } from './dossierKeuze'
import { isEigenPatientPad, patientPad, resetPatientPadVoorTests } from './patientId'

function tokenMetSubject(sub: string): string {
  const payload = btoa(JSON.stringify({ sub })).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/g, '')
  return `kop.${payload}.sig`
}

describe('patientPad', () => {
  afterEach(() => {
    wisTokens()
    wisDossierKeuze()
    resetPatientPadVoorTests()
    resetHttpClientVoorTests()
  })

  it('gebruikt alleen patient/me', () => {
    bewaarTokens({ accessToken: tokenMetSubject('patient-1') })
    expect(patientPad('/details')).toBe('/api/patient/me/details')
    expect(patientPad('forms?per_page=50')).toBe('/api/patient/me/forms?per_page=50')
  })

  it('blijft op patient/me als die route 403 geeft', async () => {
    bewaarTokens({ accessToken: tokenMetSubject('patient-1') })
    const gezien: string[] = []
    globalThis.fetch = (async (url: string) => {
      gezien.push(String(url))
      return new Response(JSON.stringify({ message: 'nee' }), {
        status: 403,
        headers: { 'Content-Type': 'application/json' },
      })
    }) as typeof fetch

    await expect(apiRequest(patientPad('/details'))).rejects.toMatchObject({ status: 403 })
    expect(gezien.some((url) => url.includes('/api/patient/me/details'))).toBe(true)
    expect(gezien.some((url) => url.includes('/api/patient/patient-1/'))).toBe(false)
  })

  it('stuurt dossieraanroepen van een gemachtigde via het mandaat', () => {
    zetDossierKeuze({
      soort: 'gemachtigde',
      mandateId: '7',
      saleId: '101',
      canAct: false,
      scopes: ['dossier'],
      naam: 'Patiënt',
    })
    expect(patientPad('/sales/101/context')).toBe('/api/patient/me/mandates/7/sales/101/context')
    expect(patientPad('/details')).toBe('/api/patient/me/details')
  })

  it('herkent zowel me-paden als subjectpaden als eigen patientpad', () => {
    bewaarTokens({ accessToken: tokenMetSubject('patient-1') })
    expect(isEigenPatientPad('/api/patient/me/messages/1/attachments/2/download')).toBe(true)
    expect(isEigenPatientPad('/api/patient/patient-1/documents/3/download')).toBe(true)
    expect(isEigenPatientPad('/api/patient/ander/documents/3/download')).toBe(false)
  })
})
