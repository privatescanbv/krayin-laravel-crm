import { describe, expect, it } from 'vitest'
import type { Bericht, BerichtConversatie } from '@/api/types'
import { eersteTreffer, gesprekPast, normaliseerZoek, snippetVan } from './gesprekZoek'

const gesprek: BerichtConversatie = {
  id: '12',
  titel: 'Dit is een test',
  categorie: 'Algemeen',
  laatsteBericht: '🎉',
  laatsteOp: '2026-12-19T10:00:00+01:00',
  ongelezen: false,
}

const berichten: Bericht[] = [
  {
    id: '1',
    conversatieId: '12',
    van: 'patient',
    tekst: 'Test',
    verzondenOp: '2026-12-19T09:00:00+01:00',
    status: 'verzonden',
  },
  {
    id: '2',
    conversatieId: '12',
    van: 'zorg',
    tekst: 'Test 2',
    verzondenOp: '2026-12-19T09:30:00+01:00',
    status: 'verzonden',
  },
]

describe('gesprekZoek', () => {
  it('vindt een gesprek op een ouder bericht, niet alleen op het laatste', () => {
    const zoek = normaliseerZoek('Test 2')
    expect(gesprekPast(gesprek, berichten, zoek)).toBe(true)
    expect(eersteTreffer(berichten, zoek)?.tekst).toBe('Test 2')
  })

  it('laat een gesprek weg als geen bericht en geen onderwerp past', () => {
    expect(gesprekPast(gesprek, berichten, normaliseerZoek('afspraak'))).toBe(false)
  })

  it('toont een fragment rond de gevonden tekst', () => {
    expect(snippetVan('Eerst Test 2 en daarna nog meer tekst', 'test 2')).toContain('Test 2')
  })
})
