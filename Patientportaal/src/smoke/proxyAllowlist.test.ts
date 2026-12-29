import { describe, expect, it } from 'vitest'
// @ts-expect-error servermodule zonder types
import { isToegestaanPatientApiPad, isVeiligeQuery } from '../../server/proxyBeveiliging.mjs'
// @ts-expect-error servermodule zonder types
import { resourceEis } from '../../server/resourceEigendom.mjs'
// @ts-expect-error servermodule zonder types
import { uploadGeweigerd } from '../../server/uploadControle.mjs'
// @ts-expect-error servermodule zonder types
import { s2sBodyFout } from '../../server/s2sBody.mjs'
// @ts-expect-error servermodule zonder types
import { isS2sPadToegestaan } from '../../server/s2sAllowlist.mjs'
// @ts-expect-error servermodule zonder types
import { leesTweeFactorSubject, maakTweeFactorCookieWaarde } from '../../server/tweeFactor.mjs'

describe('proxy-allowlist', () => {
  it('laat alleen eigen patiëntpaden door', () => {
    expect(isToegestaanPatientApiPad('/api/patient/me/naw', 'abc')).toBe(true)
    expect(isToegestaanPatientApiPad('/api/patient/abc/documents/1/download', 'abc')).toBe(true)
    expect(isToegestaanPatientApiPad('/api/keycloak/persons/abc', 'abc')).toBe(true)
    expect(isToegestaanPatientApiPad('/api/patient/ander/naw', 'abc')).toBe(false)
    expect(isToegestaanPatientApiPad('/api/two-factor/code', 'abc')).toBe(false)
    expect(isToegestaanPatientApiPad('/api/patient/me/password/reset', 'abc')).toBe(false)
    expect(isToegestaanPatientApiPad('/api/patient/forgot-password', 'abc')).toBe(false)
  })

  it('weigert procenttekens in de query', () => {
    expect(isVeiligeQuery('per_page=50')).toBe(true)
    expect(isVeiligeQuery('per_page=50%0d%0a')).toBe(false)
  })

  it('koppelt een item-id aan de eigen lijst', () => {
    expect(resourceEis('/api/patient/me/documents/35/download')).toEqual({ soort: 'documents', id: '35' })
    expect(resourceEis('/api/patient/me/messages/mark_as_read')).toBeNull()
    expect(resourceEis('/api/patient/me/naw')).toBeNull()
  })

  it('weigert een upload waarvan de inhoud niet bij het type past', () => {
    const boundary = 'abc'
    const body = Buffer.from(
      `--${boundary}\r\nContent-Disposition: form-data; name="file"; filename="nota.pdf"\r\n\r\nNOTPDF\r\n--${boundary}--\r\n`,
    )
    expect(uploadGeweigerd('/api/patient/me/documents', `multipart/form-data; boundary=${boundary}`, body)).toBe(true)
  })

  it('eist een resettoken bij wachtwoordherstel', () => {
    expect(s2sBodyFout('/patient/forgot-password', JSON.stringify({ email: 'a@b.nl' }))).toBe(false)
    expect(s2sBodyFout('/patient/abc/password/reset', JSON.stringify({ email: 'a@b.nl' }))).toBe(true)
    expect(
      s2sBodyFout(
        '/patient/abc/password/reset',
        JSON.stringify({
          email: 'a@b.nl',
          reset_token: 'token',
          password: 'geheim',
          password_confirmation: 'geheim',
        }),
      ),
    ).toBe(false)
  })

  it('weigert puntsegmenten op de S2S-resetroute', () => {
    expect(isS2sPadToegestaan('POST', '/patient/forgot-password')).toBe(true)
    expect(isS2sPadToegestaan('POST', '/patient/./password/reset')).toBe(false)
    expect(isS2sPadToegestaan('POST', '/patient/../password/reset')).toBe(false)
  })

  it('leest de 2FA-cookie in hetzelfde formaat als hij wordt gezet', async () => {
    const env = { AUTH_SESSIE_SECRET: 'x'.repeat(32) }
    const waarde = await maakTweeFactorCookieWaarde(env, 'patient-1')
    const sub = await leesTweeFactorSubject({ headers: { cookie: `pp_2fa=${waarde}` } }, env)
    expect(sub).toBe('patient-1')
  })
})
