import { describe, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import { ErrorBoundary } from './ErrorBoundary'
import { VEILIGE_FOUTMELDING } from '@/beveiliging/fouten'

function Ontploft(): never {
  throw new Error('geheime medische stacktrace met diagnose XYZ')
}

describe('ErrorBoundary', () => {
  it('toont geen stack of medische tekst', () => {
    const spy = vi.spyOn(console, 'error').mockImplementation(() => {})
    render(
      <ErrorBoundary>
        <Ontploft />
      </ErrorBoundary>,
    )
    expect(screen.getByRole('alert')).toHaveTextContent(VEILIGE_FOUTMELDING)
    expect(screen.queryByText(/diagnose XYZ/i)).toBeNull()
    spy.mockRestore()
  })
})
