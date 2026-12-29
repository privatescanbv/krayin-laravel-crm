/**
 * Bevestigingsdialoog voor uitloggen.
 */

import { useEffect, useId, useRef } from 'react'
import { Icon } from './Icon'
import { useTaal } from '@/i18n/taalContext'

interface Props {
  open: boolean
  bezig?: boolean
  onBevestig: () => void
  onAnnuleer: () => void
}

export function UitloggenModal({ open, bezig = false, onBevestig, onAnnuleer }: Props) {
  const { t } = useTaal()
  const titelId = useId()
  const tekstId = useId()
  const annuleerRef = useRef<HTMLButtonElement>(null)

  useEffect(() => {
    if (!open) return
    annuleerRef.current?.focus()

    function opToets(e: KeyboardEvent) {
      if (e.key === 'Escape' && !bezig) onAnnuleer()
    }
    document.addEventListener('keydown', opToets)
    const vorige = document.body.style.overflow
    document.body.style.overflow = 'hidden'
    return () => {
      document.removeEventListener('keydown', opToets)
      document.body.style.overflow = vorige
    }
  }, [open, bezig, onAnnuleer])

  if (!open) return null

  return (
    <div
      className="bevestig-overlay"
      role="presentation"
      onClick={() => {
        if (!bezig) onAnnuleer()
      }}
    >
      <div
        className="bevestig-dialog"
        role="alertdialog"
        aria-modal="true"
        aria-labelledby={titelId}
        aria-describedby={tekstId}
        onClick={(e) => e.stopPropagation()}
      >
        <div className="bevestig-dialog__kop">
          <span className="bevestig-dialog__icoon" aria-hidden>
            <Icon name="user" size={19} />
          </span>
          <button
            type="button"
            className="btn btn--ghost u-btn-compact"
            aria-label={t.gemeenschappelijk.sluiten}
            disabled={bezig}
            onClick={onAnnuleer}
          >
            <Icon name="x" size={17} />
          </button>
        </div>

        <h2 id={titelId}>{t.uitloggen.titel}</h2>
        <p id={tekstId}>
          {t.uitloggen.tekst}
        </p>

        <div className="bevestig-dialog__acties">
          <button
            ref={annuleerRef}
            type="button"
            className="btn btn--ghost btn--pill"
            disabled={bezig}
            onClick={onAnnuleer}
          >
            {t.gemeenschappelijk.annuleren}
          </button>
          <button
            type="button"
            className="btn btn--primair btn--pill"
            disabled={bezig}
            onClick={onBevestig}
          >
            {bezig ? t.gemeenschappelijk.laden : t.uitloggen.ja}
          </button>
        </div>
      </div>
    </div>
  )
}
