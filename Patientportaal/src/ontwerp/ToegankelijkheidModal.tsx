import { useEffect, useRef, useState } from 'react'
import { Icon } from '@/ontwerp/Icon'
import { TaalKiezer } from '@/ontwerp/TaalKiezer'
import { useThema } from '@/ontwerp/ThemaProvider'
import { useTaal } from '@/i18n/taalContext'

export const A11Y_OPEN_EVENT = 'pp:a11y-open'

export function ToegankelijkheidModal({
  open,
  onSluit,
  ingeklapt,
}: {
  open: boolean
  onSluit: () => void
  ingeklapt: boolean
}) {
  const { contrast, letters, compact, setContrast, setLetters, setCompact, herstel } =
    useThema()
  const { t } = useTaal()
  const [melding, setMelding] = useState('')
  const sluitRef = useRef<HTMLButtonElement>(null)

  useEffect(() => {
    if (!open) return
    setMelding('')
    sluitRef.current?.focus()
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') onSluit()
    }
    window.addEventListener('keydown', onKey)
    return () => window.removeEventListener('keydown', onKey)
  }, [open, onSluit])

  if (!open) return null

  const opties = [
    {
      id: 'contrast',
      label: t.a11y.contrast,
      desc: t.a11y.contrastDesc,
      on: contrast === 'hoog',
      toggle: () => setContrast(contrast === 'hoog' ? 'normaal' : 'hoog'),
    },
    {
      id: 'letters',
      label: t.a11y.letters,
      desc: t.a11y.lettersDesc,
      on: letters === 'groot',
      toggle: () => setLetters(letters === 'groot' ? 'normaal' : 'groot'),
    },
    {
      id: 'compact',
      label: t.a11y.compact,
      desc: t.a11y.compactDesc,
      on: compact,
      toggle: () => setCompact(!compact),
    },
  ]

  return (
    <>
      <button
        type="button"
        className="a11y-overlay"
        aria-label={t.a11y.sluiten}
        onClick={onSluit}
      />
      <div
        className={`a11y-paneel a11y-paneel--modal${ingeklapt ? ' is-ingeklapt' : ''}`}
        role="dialog"
        aria-modal="true"
        aria-label={t.a11y.titel}
      >
        <div className="a11y-paneel__kop">
          <span className="a11y-paneel__icoon">
            <Icon name="accessibility" size={17} />
          </span>
          <div>
            <h2>{t.a11y.titel}</h2>
            <p>{t.a11y.lead}</p>
          </div>
          <button
            ref={sluitRef}
            type="button"
            className="a11y-paneel__sluit"
            aria-label={t.gemeenschappelijk.sluiten}
            onClick={onSluit}
          >
            <Icon name="x" size={16} />
          </button>
        </div>

        <div className="a11y-paneel__opties">
          {opties.map((o) => (
            <button
              key={o.id}
              type="button"
              className="toggle-rij"
              role="switch"
              aria-checked={o.on}
              onClick={o.toggle}
            >
              <span className="toggle-rij__tekst">
                <span className="toggle-rij__label">{o.label}</span>
                <span className="toggle-rij__desc">{o.desc}</span>
              </span>
              <span className={`toggle-track${o.on ? ' is-aan' : ''}`}>
                <span className="toggle-knob" />
              </span>
            </button>
          ))}
          <div className="a11y-paneel__taal">
            <span className="a11y-paneel__taal-tekst">
              <span className="a11y-paneel__taal-label">{t.a11y.taal}</span>
              <span className="a11y-paneel__taal-desc">{t.a11y.taalDesc}</span>
            </span>
            <TaalKiezer menuBoven />
          </div>
        </div>

        <div className="a11y-paneel__acties">
          <button
            type="button"
            className="btn btn--primair"
            onClick={() => setMelding(t.a11y.opgeslagen)}
          >
            {t.a11y.opslaan}
          </button>
          <button
            type="button"
            className="btn btn--ghost btn--sm"
            onClick={() => {
              herstel()
              setMelding('')
            }}
          >
            {t.a11y.herstel}
          </button>
        </div>

        {melding ? (
          <p className="a11y-paneel__melding" role="status">
            <Icon name="check" size={14} />
            {melding}
          </p>
        ) : null}
      </div>
    </>
  )
}
