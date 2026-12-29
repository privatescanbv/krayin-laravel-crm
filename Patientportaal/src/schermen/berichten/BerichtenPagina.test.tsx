import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router-dom'
import { describe, expect, it, vi } from 'vitest'
import { TaalProvider } from '@/i18n/TaalProvider'
import { BerichtenPagina } from './BerichtenPagina'

vi.mock('@/api', () => ({
  krijgCrm: () => ({
    haalBerichten: async () => [
      {
        id: 'm1',
        conversatieId: '165446',
        van: 'zorg',
        tekst: 'Unieke zin in een ouder bericht',
        verzondenOp: '2026-12-18T09:00:00+01:00',
        status: 'verzonden',
      },
    ],
    haalConversaties: async () => [
      {
        id: '165445',
        titel: 'Dit is een test',
        categorie: 'Voorbereiding',
        laatsteBericht: 'Hoi',
        laatsteOp: '2026-12-19T10:00:00+01:00',
        ongelezen: true,
        ongelezenAantal: 1,
        merk: 'privatescan',
      },
      {
        id: '165446',
        titel: 'Afgerond gesprek',
        categorie: 'Algemeen',
        laatsteBericht: 'Dank je',
        laatsteOp: '2026-12-18T10:00:00+01:00',
        ongelezen: false,
        merk: 'herniapoli',
      },
    ],
  }),
}))

describe('BerichtenPagina', () => {
  it('toont 1 nieuw en het merklogo bij een gesprek', async () => {
    render(
      <TaalProvider>
        <MemoryRouter>
          <BerichtenPagina />
        </MemoryRouter>
      </TaalProvider>,
    )

    expect(await screen.findByText('Dit is een test')).toBeInTheDocument()
    expect(screen.getByText('1 nieuw')).toBeInTheDocument()
    expect(screen.getByAltText('Privatescan')).toBeInTheDocument()
    expect(screen.getByAltText('Herniapoli')).toBeInTheDocument()
  })

  it('vindt een gesprek via de tekst van een bericht', async () => {
    const user = userEvent.setup()
    render(
      <TaalProvider>
        <MemoryRouter>
          <BerichtenPagina />
        </MemoryRouter>
      </TaalProvider>,
    )

    expect(await screen.findByText('Afgerond gesprek')).toBeInTheDocument()
    await user.type(screen.getByLabelText('Zoek in berichten'), 'Unieke zin')

    expect(await screen.findByText('Afgerond gesprek')).toBeInTheDocument()
    expect(screen.queryByText('Dit is een test')).not.toBeInTheDocument()
    expect(screen.getByText(/Unieke zin in een ouder bericht/)).toBeInTheDocument()
  })
})
