/**
 * Waarschuwt bij inactiviteit en beëindigt de sessie (FO AUTH-002).
 */

import { useEffect, useRef, useState } from 'react'
import { leesSessieTimeoutMs, leesSessieWaarschuwingMs } from '@/beveiliging/omgeving'
import { useAuth } from './useAuth'
import { useTaal } from '@/i18n/taalContext'

export function SessieTimeout() {
  const { t } = useTaal()
  const { ingelogd, beeindigVerlopenSessie } = useAuth()
  const [waarschuwing, setWaarschuwing] = useState(false)
  const timerRef = useRef<number | null>(null)
  const warnRef = useRef<number | null>(null)

  useEffect(() => {
    if (!ingelogd) {
      setWaarschuwing(false)
      return
    }

    const timeoutMs = leesSessieTimeoutMs()
    const warnMs = Math.max(0, timeoutMs - leesSessieWaarschuwingMs())

    const reset = () => {
      setWaarschuwing(false)
      if (timerRef.current) window.clearTimeout(timerRef.current)
      if (warnRef.current) window.clearTimeout(warnRef.current)
      warnRef.current = window.setTimeout(() => setWaarschuwing(true), warnMs)
      timerRef.current = window.setTimeout(() => {
        void beeindigVerlopenSessie()
      }, timeoutMs)
    }

    const events = ['mousemove', 'keydown', 'touchstart', 'click', 'scroll'] as const
    for (const ev of events) {
      window.addEventListener(ev, reset, { passive: true })
    }
    reset()

    return () => {
      for (const ev of events) {
        window.removeEventListener(ev, reset)
      }
      if (timerRef.current) window.clearTimeout(timerRef.current)
      if (warnRef.current) window.clearTimeout(warnRef.current)
    }
  }, [ingelogd, beeindigVerlopenSessie])

  if (!waarschuwing) return null

  return (
    <div className="sessie-waarschuwing" role="alertdialog" aria-labelledby="sessie-titel">
      <div className="sessie-waarschuwing__kaart">
        <h2 id="sessie-titel">{t.meldingen.sessieBijnaVerlopen}</h2>
        <p>{t.meldingen.sessieBijnaVerlopenLead}</p>
        <button type="button" className="btn btn--primair" onClick={() => setWaarschuwing(false)}>
          {t.meldingen.doorgaan}
        </button>
      </div>
    </div>
  )
}
