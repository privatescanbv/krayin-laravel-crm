import { useEffect, useId, useRef, useState } from 'react'
import { useTaal } from '@/i18n/taalContext'
import type { Taal } from '@/i18n'
import { Icon } from './Icon'
import './taal-kiezer.css'

const OPTIES: { taal: Taal; naam: string }[] = [
  { taal: 'nl', naam: 'Nederlands' },
  { taal: 'en', naam: 'English' },
]

function Vlag({ taal }: { taal: Taal }) {
  if (taal === 'nl') {
    return (
      <svg className="taal-vlag" viewBox="0 0 9 6" aria-hidden>
        <rect width="9" height="6" fill="#21468B" />
        <rect width="9" height="4" fill="#fff" />
        <rect width="9" height="2" fill="#AE1C28" />
      </svg>
    )
  }
  return (
    <svg className="taal-vlag" viewBox="0 0 60 30" preserveAspectRatio="none" aria-hidden>
      <rect width="60" height="30" fill="#012169" />
      <path d="M0 0 L60 30 M60 0 L0 30" stroke="#fff" strokeWidth="6" />
      <path d="M0 0 L60 30 M60 0 L0 30" stroke="#C8102E" strokeWidth="4" />
      <path d="M30 0 V30 M0 15 H60" stroke="#fff" strokeWidth="10" />
      <path d="M30 0 V30 M0 15 H60" stroke="#C8102E" strokeWidth="6" />
    </svg>
  )
}

export function TaalKiezer({
  compact = false,
  menuBoven = false,
  className = '',
}: {
  compact?: boolean
  menuBoven?: boolean
  className?: string
}) {
  const { taal, setTaal, t } = useTaal()
  const [open, setOpen] = useState(false)
  const rootRef = useRef<HTMLDivElement>(null)
  const lijstId = useId()
  const huidig = OPTIES.find((o) => o.taal === taal) ?? OPTIES[0]!

  useEffect(() => {
    if (!open) return
    function buiten(e: MouseEvent) {
      if (!rootRef.current?.contains(e.target as Node)) setOpen(false)
    }
    function escape(e: KeyboardEvent) {
      if (e.key === 'Escape') setOpen(false)
    }
    document.addEventListener('mousedown', buiten)
    document.addEventListener('keydown', escape)
    return () => {
      document.removeEventListener('mousedown', buiten)
      document.removeEventListener('keydown', escape)
    }
  }, [open])

  return (
    <div
      ref={rootRef}
      className={`taal-kiezer${compact ? ' taal-kiezer--compact' : ''}${menuBoven ? ' taal-kiezer--boven' : ''}${open ? ' is-open' : ''}${className ? ` ${className}` : ''}`}
    >
      <button
        type="button"
        className="taal-kiezer__trigger"
        aria-haspopup="listbox"
        aria-expanded={open}
        aria-controls={lijstId}
        aria-label={t.taal.kiezen}
        onClick={() => setOpen((v) => !v)}
      >
        <Vlag taal={huidig.taal} />
        {compact ? null : <span>{huidig.naam}</span>}
        <Icon name="chevron-down" size={14} />
      </button>
      {open ? (
        <ul id={lijstId} className="taal-kiezer__menu" role="listbox" aria-label={t.taal.kiezen}>
          {OPTIES.map((opt) => {
            const geselecteerd = opt.taal === taal
            return (
              <li key={opt.taal} role="presentation">
                <button
                  type="button"
                  role="option"
                  aria-selected={geselecteerd}
                  className={`taal-kiezer__optie${geselecteerd ? ' is-geselecteerd' : ''}`}
                  onClick={() => {
                    setTaal(opt.taal)
                    setOpen(false)
                  }}
                >
                  <Vlag taal={opt.taal} />
                  <span>{opt.naam}</span>
                  {geselecteerd ? <Icon name="check" size={14} /> : null}
                </button>
              </li>
            )
          })}
        </ul>
      ) : null}
    </div>
  )
}
