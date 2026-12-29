import { createContext, useContext } from 'react'
import type { Taal, Vertalingen } from './index'

export interface TaalContextWaarde {
  taal: Taal
  t: Vertalingen
  setTaal: (taal: Taal, opties?: { persistCrm?: boolean }) => void
}

const sleutel = '__ppTaalContext'

type TaalGlobal = typeof globalThis & {
  [sleutel]?: ReturnType<typeof createContext<TaalContextWaarde | null>>
}

const geheugen = globalThis as TaalGlobal

/** Zelfde context-object na HMR, zodat useTaal de provider blijft zien. */
export const TaalContext = geheugen[sleutel] ?? createContext<TaalContextWaarde | null>(null)
geheugen[sleutel] = TaalContext

export function useTaal(): TaalContextWaarde {
  const ctx = useContext(TaalContext)
  if (!ctx) throw new Error('useTaal moet binnen TaalProvider')
  return ctx
}
