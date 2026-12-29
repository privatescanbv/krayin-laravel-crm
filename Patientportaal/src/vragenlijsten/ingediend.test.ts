import { beforeEach, describe, expect, it } from 'vitest'
import {
  isVragenlijstIngediend,
  markeerVragenlijstIngediend,
  wisIngediendeVragenlijsten,
} from './ingediend'

describe('ingediende vragenlijsten', () => {
  beforeEach(() => {
    sessionStorage.clear()
  })

  it('markeert een vragenlijst als ingediend in deze sessie', () => {
    expect(isVragenlijstIngediend('5501')).toBe(false)
    markeerVragenlijstIngediend('5501')
    expect(isVragenlijstIngediend('5501')).toBe(true)
    expect(isVragenlijstIngediend('5502')).toBe(false)
  })

  it('wist de markering bij het opruimen van de sessie', () => {
    markeerVragenlijstIngediend('5501')
    wisIngediendeVragenlijsten()
    expect(isVragenlijstIngediend('5501')).toBe(false)
  })
})
