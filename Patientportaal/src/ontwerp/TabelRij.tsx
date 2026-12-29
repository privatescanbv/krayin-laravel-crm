import { useId, useState, type ReactNode } from 'react'
import { Icon } from '@/ontwerp/Icon'

type Props = {
  className?: string
  /** Inhoud van de compacte mobiele hoofdregel (bijv. titel). */
  primair: ReactNode
  /** Optionele korte hint rechts op de mobiele hoofdregel (bijv. datum). */
  hint?: ReactNode
  /** Kolomcellen: op desktop in het grid, op mobiel in de uitklap. */
  children: ReactNode
}

/**
 * Tabelrij die op desktop als grid-kolommen werkt en op mobiel
 * als één compacte regel met uitklap voor de overige velden.
 */
export function TabelRij({ className = '', primair, hint, children }: Props) {
  const [open, setOpen] = useState(false)
  const paneelId = useId()

  return (
    <div
      className={`tabel-rij${open ? ' is-open' : ''}${className ? ` ${className}` : ''}`}
      data-m="trow"
    >
      <div className="tabel-rij__hoofd">
        <div className="tabel-rij__primair">{primair}</div>
        {hint ? <div className="tabel-rij__hint">{hint}</div> : null}
        <button
          type="button"
          className="tabel-rij__toggle"
          aria-expanded={open}
          aria-controls={paneelId}
          aria-label={open ? 'Details verbergen' : 'Details tonen'}
          onClick={() => setOpen((v) => !v)}
        >
          <Icon name="chevron-down" size={16} />
        </button>
      </div>
      <div className="tabel-rij__inhoud" id={paneelId}>
        {children}
      </div>
    </div>
  )
}
