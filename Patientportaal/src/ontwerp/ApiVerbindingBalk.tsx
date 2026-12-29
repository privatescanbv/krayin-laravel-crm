import { useEffect, useState } from 'react'
import {
  abonneerApiVerbinding,
  apiRequest,
  apiVerbindingGemetenRecent,
  isCrmRateLimited,
  leesApiVerbinding,
  meldApiAntwoord,
  meldApiOffline,
  type ApiVerbindingStand,
} from '@/api/httpClient'
import { patientPad } from '@/api/patientId'
import { useTaal } from '@/i18n/taalContext'

const VERVERS_NA_MS = 45_000

async function controleerLiveApi(forceer = false): Promise<void> {
  if (typeof navigator !== 'undefined' && navigator.onLine === false) {
    meldApiOffline()
    return
  }
  if (!forceer && apiVerbindingGemetenRecent(VERVERS_NA_MS)) return
  if (isCrmRateLimited()) {
    meldApiAntwoord(429)
    return
  }
  try {
    await apiRequest(patientPad('/counters'), { geenRetry: true })
  } catch {
    // De HTTP-client zet de verbindingsstand al op basis van het antwoord.
  }
}

export function ApiVerbindingBalk() {
  const { t } = useTaal()
  const [stand, setStand] = useState<ApiVerbindingStand>(() => leesApiVerbinding())

  useEffect(() => {
    const sync = () => setStand(leesApiVerbinding())
    const stop = abonneerApiVerbinding(sync)
    const opOffline = () => {
      meldApiOffline()
      sync()
    }
    const opOnline = () => {
      void controleerLiveApi(true)
      sync()
    }
    window.addEventListener('online', opOnline)
    window.addEventListener('offline', opOffline)
    if (navigator.onLine === false) meldApiOffline()
    const start = window.setTimeout(() => {
      void controleerLiveApi()
    }, 1_500)
    const timer = window.setInterval(() => {
      void controleerLiveApi()
    }, 60_000)
    sync()
    return () => {
      stop()
      window.clearTimeout(start)
      window.clearInterval(timer)
      window.removeEventListener('online', opOnline)
      window.removeEventListener('offline', opOffline)
    }
  }, [])

  const tekst =
    stand === 'verbonden'
      ? t.nav.apiVerbonden
      : stand === 'niet-verbonden'
        ? t.nav.apiNietVerbonden
        : t.nav.apiControleren

  return (
    <div className={`api-balk is-${stand}`} role="status" aria-live="polite">
      <span className="api-balk__stip" aria-hidden />
      <span>{tekst}</span>
    </div>
  )
}
