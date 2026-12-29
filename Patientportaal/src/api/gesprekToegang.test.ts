import { describe, expect, it } from 'vitest'
import { magEigenGesprek } from './gesprekToegang'

describe('magEigenGesprek', () => {
  it('weigert een gespreks-id dat niet van de ingelogde patiënt is', () => {
    const eigen = new Set(['12', '18'])
    expect(magEigenGesprek('12', eigen)).toBe(true)
    expect(magEigenGesprek('99', eigen)).toBe(false)
    expect(magEigenGesprek('', eigen)).toBe(false)
  })
})
