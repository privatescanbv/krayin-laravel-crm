import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it, vi } from 'vitest'
import { DatumKiezer } from './DatumKiezer'

describe('DatumKiezer', () => {
  it('toont een Nederlandse kalender en geeft een ISO-datum terug', async () => {
    const user = userEvent.setup()
    const onChange = vi.fn()
    render(<DatumKiezer id="geboortedatum" value="1990-07-20" max="2014-12-19" toonVandaag={false} onChange={onChange} />)

    expect(screen.getByDisplayValue('20-07-1990')).toBeInTheDocument()

    await user.click(screen.getByRole('button', { name: 'Kalender openen' }))

    expect(screen.getByRole('dialog', { name: 'Datum kiezen' })).toBeInTheDocument()
    expect(screen.getByText('ma')).toBeInTheDocument()
    expect(screen.getByText('zo')).toBeInTheDocument()
    expect(screen.queryByText('Vandaag')).not.toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Jaar' })).toHaveTextContent('1990')
    expect(screen.getByRole('button', { name: 'Maand' })).toHaveTextContent('Juli')

    await user.click(screen.getByRole('button', { name: '21-07-1990' }))
    expect(onChange).toHaveBeenCalledWith('1990-07-21')
  })
})
