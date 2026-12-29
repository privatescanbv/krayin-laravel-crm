import { describe, expect, it, vi } from 'vitest'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { render, screen } from '@testing-library/react'
import { BeschermdeRoute } from './BeschermdeRoute'

const authStand = {
  gereed: true,
  ingelogd: false,
  tweedeFactor: 'niet-nodig' as 'niet-nodig' | 'wachtend' | 'geverifieerd',
  sessieVerlopen: false,
  gebruiker: null as { id: string } | null,
}

vi.mock('./useAuth', () => ({
  useAuth: () => authStand,
}))

vi.mock('./voorwaardenAkkoord', () => ({
  heeftVoorwaardenAkkoord: async () => false,
}))

vi.mock('@/beveiliging/omgeving', async () => {
  const actual = await vi.importActual<typeof import('@/beveiliging/omgeving')>(
    '@/beveiliging/omgeving',
  )
  return {
    ...actual,
    isVeiligeAuthConfiguratie: () => true,
  }
})

describe('BeschermdeRoute', () => {
  it('toont geen dossier zonder sessie', () => {
    authStand.ingelogd = false
    authStand.gebruiker = null
    render(
      <MemoryRouter initialEntries={['/geheim']}>
        <Routes>
          <Route element={<BeschermdeRoute />}>
            <Route path="/geheim" element={<div>GEHEIM DOSSIER</div>} />
          </Route>
          <Route path="/auth/inloggen" element={<div>LOGIN</div>} />
        </Routes>
      </MemoryRouter>,
    )
    expect(screen.getByText('LOGIN')).toBeInTheDocument()
    expect(screen.queryByText('GEHEIM DOSSIER')).toBeNull()
  })

  it('stuurt na login zonder voorwaarden naar de voorwaardenpagina', async () => {
    authStand.ingelogd = true
    authStand.tweedeFactor = 'geverifieerd'
    authStand.gebruiker = { id: 'user-1' }
    render(
      <MemoryRouter initialEntries={['/geheim']}>
        <Routes>
          <Route element={<BeschermdeRoute />}>
            <Route path="/geheim" element={<div>GEHEIM DOSSIER</div>} />
          </Route>
          <Route path="/auth/voorwaarden" element={<div>VOORWAARDEN</div>} />
        </Routes>
      </MemoryRouter>,
    )
    expect(await screen.findByText('VOORWAARDEN')).toBeInTheDocument()
    expect(screen.queryByText('GEHEIM DOSSIER')).toBeNull()
  })
})
