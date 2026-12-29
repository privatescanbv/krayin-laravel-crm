import { useEffect, useId, useRef, useState, type ReactNode } from 'react'
import { Icon } from './Icon'

const SMAL = '(max-width: 640px)'

export function useSmalleFilters() {
  const [smal, setSmal] = useState(() =>
    typeof window !== 'undefined' ? window.matchMedia(SMAL).matches : false,
  )

  useEffect(() => {
    const mq = window.matchMedia(SMAL)
    const sync = () => setSmal(mq.matches)
    sync()
    mq.addEventListener('change', sync)
    return () => mq.removeEventListener('change', sync)
  }, [])

  return smal
}

interface Props {
  open: boolean
  titel: string
  sluitenLabel: string
  wissenLabel: string
  toepassenLabel: string
  onSluit: () => void
  onWissen: () => void
  onToepassen: () => void
  children: ReactNode
}

export function FilterModal({
  open,
  titel,
  sluitenLabel,
  wissenLabel,
  toepassenLabel,
  onSluit,
  onWissen,
  onToepassen,
  children,
}: Props) {
  const titelId = useId()
  const sluitRef = useRef<HTMLButtonElement>(null)
  const dialoogRef = useRef<HTMLDivElement>(null)

  useEffect(() => {
    if (!open) return
    const timer = window.setTimeout(() => sluitRef.current?.focus(), 40)

    function opToets(e: KeyboardEvent) {
      if (e.key !== 'Escape') return
      const dialoog = dialoogRef.current
      if (dialoog?.querySelector('.keuze-lijst.is-open, .datum-kiezer__knop[aria-expanded="true"]')) {
        return
      }
      onSluit()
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

  if (!open) return null

  return (
    <div className="filter-modal-overlay" role="presentation" onClick={onSluit}>
      <div
        ref={dialoogRef}
        className="filter-modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby={titelId}
        onClick={(e) => e.stopPropagation()}
      >
        <div className="filter-modal__kop">
          <h2 id={titelId}>{titel}</h2>
          <button
            ref={sluitRef}
            type="button"
            className="filter-modal__sluit"
            aria-label={sluitenLabel}
            onClick={onSluit}
          >
            <Icon name="x" size={18} />
          </button>
        </div>
        <div className="filter-modal__velden">{children}</div>
        <div className="filter-modal__acties">
          <button type="button" className="btn btn--secundair btn--pill" onClick={onWissen}>
            {wissenLabel}
          </button>
          <button type="button" className="btn btn--primair btn--pill" onClick={onToepassen}>
            {toepassenLabel}
          </button>
        </div>
      </div>
    </div>
  )
}
