import { describe, expect, it, beforeEach } from 'vitest'
import {
  bevatVerbodenOpslagPatroon,
  isToegestaneOpslagSleutel,
  veiligSchrijven,
  vindVerbodenOpslagSleutels,
} from './opslag'

describe('webstorage-bewaking', () => {
  beforeEach(() => {
    localStorage.clear()
  })

  it('staat alleen weergavevoorkeuren toe', () => {
    expect(isToegestaneOpslagSleutel('pp.a11y.contrast')).toBe(true)
    expect(isToegestaneOpslagSleutel('access_token')).toBe(false)
    expect(isToegestaneOpslagSleutel('patient_naam')).toBe(false)
  })

  it('herkent verboden patronen', () => {
    expect(bevatVerbodenOpslagPatroon('refresh_token')).toBe(true)
    expect(bevatVerbodenOpslagPatroon('pp.a11y.contrast')).toBe(false)
  })

  it('schrijft geen patiëntvelden', () => {
    expect(() => veiligSchrijven('token', 'geheim')).toThrow()
    veiligSchrijven('pp.a11y.compact', 'aan')
    expect(localStorage.getItem('pp.a11y.compact')).toBe('aan')
  })

  it('vindt verboden sleutels in storage', () => {
    localStorage.setItem('accessToken', 'x')
    expect(vindVerbodenOpslagSleutels()).toContain('accessToken')
  })
})
