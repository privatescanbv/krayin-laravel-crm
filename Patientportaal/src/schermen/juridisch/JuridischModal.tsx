import { useEffect, useId, useRef } from 'react'
import { Icon } from '@/ontwerp/Icon'
import { useTaal } from '@/i18n/taalContext'
import { haalDocument } from './inhoud'
import './juridisch.css'

const TABS = [
  { id: 'voorwaarden', label: 'Gebruikersvoorwaarden' },
  { id: 'privacy', label: 'Privacybeleid' },
  { id: 'disclaimer', label: 'Disclaimer' },
] as const

export type JuridischModalId = (typeof TABS)[number]['id']

interface Props {
  documentId: JuridischModalId | null
  onSluit: () => void
  onWissel: (id: JuridischModalId) => void
}

export function JuridischModal({ documentId, onSluit, onWissel }: Props) {
  const { t } = useTaal()
  const titelId = useId()
  const sluitRef = useRef<HTMLButtonElement>(null)
  const open = documentId != null
  const doc = documentId ? haalDocument(documentId) : null

  useEffect(() => {
    if (!open) return
    const timer = window.setTimeout(() => sluitRef.current?.focus(), 40)

    function opToets(e: KeyboardEvent) {
      if (e.key === 'Escape') onSluit()
    }
    document.addEventListener('keydown', opToets)
    const vorige = document.body.style.overflow
    document.body.style.overflow = 'hidden'
    return () => {
      window.clearTimeout(timer)
      document.removeEventListener('keydown', opToets)
      document.body.style.overflow = vorige
    }
  }, [open, onSluit])

  if (!open || !doc) return null

  return (
    <div className="bevestig-overlay juridisch-modal-overlay" role="presentation" onClick={onSluit}>
      <div
        className="juridisch-modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby={titelId}
        onClick={(e) => e.stopPropagation()}
      >
        <div className="juridisch-modal__kop">
          <div className="juridisch-modal__kop-tekst">
            <h2 id={titelId}>{doc.titel}</h2>
            <p className="juridisch-modal__lead">{doc.lead}</p>
          </div>
          <button
            ref={sluitRef}
            type="button"
            className="btn btn--ghost u-btn-compact"
            aria-label={t.gemeenschappelijk.sluiten}
            onClick={onSluit}
          >
            <Icon name="x" size={17} />
          </button>
        </div>

        <div className="juridisch-modal__tabs" role="tablist" aria-label={doc.titel}>
          {TABS.map((tab) => (
            <button
              key={tab.id}
              type="button"
              role="tab"
              aria-selected={documentId === tab.id}
              className={`juridisch-modal__tab${documentId === tab.id ? ' is-actief' : ''}`}
              onClick={() => onWissel(tab.id)}
            >
              {tab.label}
            </button>
          ))}
        </div>

        <div className="juridisch-modal__body">
          {doc.blokken.map((blok) => (
            <section key={blok.titel} className="juridisch-blok">
              <h3>{blok.titel}</h3>
              {blok.alineas.map((tekst, i) => (
                <p key={`${blok.titel}-${i}`}>{tekst}</p>
              ))}
            </section>
          ))}
        </div>

        <div className="juridisch-modal__voet">
          <button type="button" className="btn btn--primair" onClick={onSluit}>
            {t.gemeenschappelijk.sluiten}
          </button>
        </div>
      </div>
    </div>
  )
}
