import { useCallback, useEffect, useMemo, useState, type ReactNode } from 'react'
import { veiligSchrijven } from '@/beveiliging/opslag'
import { krijgCrm } from '@/api'
import { leesOpgeslagenTaal, leesVertalingen, zetHuidigeTaal, type Taal } from './index'
import { TaalContext } from './taalContext'

export function TaalProvider({ children }: { children: ReactNode }) {
  const [taal, setTaalState] = useState<Taal>(() => {
    const start = leesOpgeslagenTaal()
    zetHuidigeTaal(start)
    return start
  })

  useEffect(() => {
    zetHuidigeTaal(taal)
    document.documentElement.lang = taal
  }, [taal])

  const setTaal = useCallback((volgende: Taal, opties?: { persistCrm?: boolean }) => {
    setTaalState(volgende)
    zetHuidigeTaal(volgende)
    veiligSchrijven('pp.taal', volgende)
    if (opties?.persistCrm === false) return
    void krijgCrm()
      .zetVoorkeuren({ language: volgende })
      .catch(() => {
        /* lokaal blijft staan als preferences niet bereikbaar zijn */
      })
  }, [])

  const waarde = useMemo(
    () => ({
      taal,
      t: leesVertalingen(taal),
      setTaal,
    }),
    [taal, setTaal],
  )

  return <TaalContext.Provider value={waarde}>{children}</TaalContext.Provider>
}
