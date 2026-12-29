/**
 * Gedeelde schermstatussen (FO GEN-004).
 * Foutteksten bevatten geen medische inhoud.
 */

import { useEffect, useState } from 'react'
import { GEEN_TOEGANG_MELDING, VEILIGE_FOUTMELDING } from '@/beveiliging/fouten'
import type { SchermStatus } from '@/api/types'
import { LaadIndicator } from './LaadIndicator'
import { Icon } from './Icon'
import { useTaal } from '@/i18n/taalContext'
import { vertaalBekendeMelding } from '@/i18n/vertaalMelding'

/** Voorkomt spinner-flits bij snelle/cache-hits. */
const LAAD_VERTRAGING_MS = 500

interface Props {
  status: SchermStatus
  leegTekst?: string
  foutTekst?: string
  onOpnieuw?: () => void
  children?: React.ReactNode
}

export function StatusWeergave({ status, leegTekst, foutTekst, onOpnieuw, children }: Props) {
  const { t } = useTaal()
  const [toonLaden, setToonLaden] = useState(false)

  useEffect(() => {
    if (status !== 'laden') {
      setToonLaden(false)
      return
    }
    const timer = window.setTimeout(() => setToonLaden(true), LAAD_VERTRAGING_MS)
    return () => window.clearTimeout(timer)
  }, [status])

  if (status === 'laden') {
    return (
      <div className="status-scherm status-scherm--laden" aria-busy="true">
        {toonLaden ? <LaadIndicator /> : null}
      </div>
    )
  }
  if (status === 'fout') {
    return (
      <div className="status-scherm" role="alert">
        <div className="panel status-melding u-max-w-sm">
          <span className="status-melding__icoon" aria-hidden>
            <Icon name="alert" size={22} />
          </span>
          <p className="u-mb-0">{vertaalBekendeMelding(foutTekst ?? VEILIGE_FOUTMELDING, t)}</p>
          {onOpnieuw ? (
            <button type="button" className="btn btn--primair btn--pill btn--sm u-mt-15" onClick={onOpnieuw}>
              {t.meldingen.opnieuwProberen}
            </button>
          ) : null}
        </div>
      </div>
    )
  }
  if (status === 'geen-toegang') {
    return (
      <div className="status-scherm" role="alert">
        <div className="panel u-max-w-sm">
          <p className="u-mb-0">{vertaalBekendeMelding(foutTekst ?? GEEN_TOEGANG_MELDING, t)}</p>
        </div>
      </div>
    )
  }
  if (status === 'leeg') {
    return (
      <div className="panel">
        <p className="leegstaat leegstaat--links u-mb-0">
          {leegTekst ?? t.meldingen.nietsTeTonen}
        </p>
      </div>
    )
  }
  return <>{children}</>
}
