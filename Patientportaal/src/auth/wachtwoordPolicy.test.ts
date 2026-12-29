import { describe, expect, it } from 'vitest'
import { valideerTegenPolicy } from './wachtwoordPolicy'

describe('valideerTegenPolicy', () => {
  it('volgt de Keycloak-regels en verzint geen eis als de policy ontbreekt', () => {
    expect(valideerTegenPolicy('kort', { beschikbaar: false, regels: [] })).toBeUndefined()
    expect(
      valideerTegenPolicy('kort', {
        beschikbaar: true,
        minLengte: 10,
        minCijfers: 1,
        regels: ['Minimaal 10 tekens', 'Minimaal 1 cijfer'],
      }),
    ).toBe('Gebruik minimaal 10 tekens.')
    expect(
      valideerTegenPolicy('Langgenoeg1', {
        beschikbaar: true,
        minLengte: 10,
        minCijfers: 1,
        regels: [],
      }),
    ).toBeUndefined()
  })
})
