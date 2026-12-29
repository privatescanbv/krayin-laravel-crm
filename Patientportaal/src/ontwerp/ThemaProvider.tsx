/**
 * Merk- en toegankelijkheidsthema.
 * Voorkeuren in localStorage bevatten geen medische inhoud.
 */

import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useMemo,
  useState,
  type ReactNode,
} from 'react'
import { veiligLezen, veiligSchrijven } from '@/beveiliging/opslag'
import type { Merk } from '@/api/types'

interface ThemaContextWaarde {
  merk: Merk
  setMerk: (merk: Merk) => void
  contrast: 'normaal' | 'hoog'
  letters: 'normaal' | 'groot'
  compact: boolean
  setContrast: (v: 'normaal' | 'hoog') => void
  setLetters: (v: 'normaal' | 'groot') => void
  setCompact: (v: boolean) => void
  herstel: () => void
}

const ThemaContext = createContext<ThemaContextWaarde | null>(null)

export function ThemaProvider({ children }: { children: ReactNode }) {
  const [merk, setMerkState] = useState<Merk>(
    () => (veiligLezen('pp.theme.merk') as Merk) || 'privatescan',
  )
  const [contrast, setContrastState] = useState<'normaal' | 'hoog'>(
    () => (veiligLezen('pp.a11y.contrast') as 'normaal' | 'hoog') || 'normaal',
  )
  const [letters, setLettersState] = useState<'normaal' | 'groot'>(
    () => (veiligLezen('pp.a11y.letters') as 'normaal' | 'groot') || 'normaal',
  )
  const [compact, setCompactState] = useState(
    () => veiligLezen('pp.a11y.compact') === 'aan',
  )

  useEffect(() => {
    document.documentElement.dataset.merk = merk
    document.documentElement.dataset.a11yContrast = contrast
    document.documentElement.dataset.a11yLetters = letters
    document.documentElement.dataset.a11yCompact = compact ? 'aan' : 'uit'
  }, [merk, contrast, letters, compact])

  const setMerk = useCallback((v: Merk) => {
    setMerkState(v)
    veiligSchrijven('pp.theme.merk', v)
  }, [])

  const setContrast = useCallback((v: 'normaal' | 'hoog') => {
    setContrastState(v)
    veiligSchrijven('pp.a11y.contrast', v)
  }, [])

  const setLetters = useCallback((v: 'normaal' | 'groot') => {
    setLettersState(v)
    veiligSchrijven('pp.a11y.letters', v)
  }, [])

  const setCompact = useCallback((v: boolean) => {
    setCompactState(v)
    veiligSchrijven('pp.a11y.compact', v ? 'aan' : 'uit')
  }, [])

  const herstel = useCallback(() => {
    setContrast('normaal')
    setLetters('normaal')
    setCompact(false)
  }, [setContrast, setLetters, setCompact])

  const waarde = useMemo(
    () => ({
      merk,
      setMerk,
      contrast,
      letters,
      compact,
      setContrast,
      setLetters,
      setCompact,
      herstel,
    }),
    [merk, setMerk, contrast, letters, compact, setContrast, setLetters, setCompact, herstel],
  )

  return <ThemaContext.Provider value={waarde}>{children}</ThemaContext.Provider>
}

export function useThema(): ThemaContextWaarde {
  const ctx = useContext(ThemaContext)
  if (!ctx) throw new Error('useThema moet binnen ThemaProvider')
  return ctx
}
