import { useEffect } from 'react'
import { krijgCrm } from '@/api'
import { useAuth } from '@/auth/useAuth'
import { isTaal } from './index'
import { useTaal } from './taalContext'

/** Haalt de taalvoorkeur uit het CRM na login; lokale keuze blijft fallback. */
export function TaalSync() {
  const { ingelogd, tweedeFactor } = useAuth()
  const { setTaal } = useTaal()

  useEffect(() => {
    if (!ingelogd || tweedeFactor === 'wachtend') return
    let actief = true
    void krijgCrm()
      .haalVoorkeuren()
      .then((prefs) => {
        if (!actief) return
        if (isTaal(prefs.language)) setTaal(prefs.language, { persistCrm: false })
      })
      .catch(() => {
        /* lokale taal blijft staan */
      })
    return () => {
      actief = false
    }
  }, [ingelogd, tweedeFactor, setTaal])

  return null
}
