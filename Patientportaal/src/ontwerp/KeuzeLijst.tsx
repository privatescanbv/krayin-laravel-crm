/**
 * Gestylde dropdown (listbox) — gebruikt i.p.v. native <select> door heel het portaal.
 */

import {
  useEffect,
  useId,
  useRef,
  useState,
  type KeyboardEvent,
} from 'react'
import { Icon } from './Icon'
import './keuze-lijst.css'

export interface KeuzeOptie {
  value: string
  label: string
  disabled?: boolean
}

interface Props {
  label?: string
  value: string
  options: KeuzeOptie[]
  onChange: (value: string) => void
  id?: string
  disabled?: boolean
  className?: string
  /** Compacte variant voor filters. */
  variant?: 'standaard' | 'filter'
  'aria-label'?: string
}

export function KeuzeLijst({
  label,
  value,
  options,
  onChange,
  id: idProp,
  disabled = false,
  className = '',
  variant = 'standaard',
  'aria-label': ariaLabel,
}: Props) {
  const autoId = useId()
  const id = idProp ?? autoId
  const lijstId = `${id}-lijst`
  const rootRef = useRef<HTMLDivElement>(null)
  const [open, setOpen] = useState(false)
  const [focusIdx, setFocusIdx] = useState(-1)

  const actief = options.find((o) => o.value === value) ?? options[0]
  const enabled = options
    .map((o, i) => ({ o, i }))
    .filter(({ o }) => !o.disabled)

  useEffect(() => {
    if (!open) return
    const idx = options.findIndex((o) => o.value === value)
    setFocusIdx(idx >= 0 ? idx : enabled[0]?.i ?? 0)
    requestAnimationFrame(() => {
      rootRef.current?.querySelector('.is-geselecteerd')?.scrollIntoView({ block: 'nearest' })
    })

    function buiten(e: MouseEvent) {
      if (!rootRef.current?.contains(e.target as Node)) setOpen(false)
    }
    function escape(e: globalThis.KeyboardEvent) {
      if (e.key === 'Escape') setOpen(false)
    }
    document.addEventListener('mousedown', buiten)
    document.addEventListener('keydown', escape)
    return () => {
      document.removeEventListener('mousedown', buiten)
      document.removeEventListener('keydown', escape)
    }
  }, [open, value, options, enabled])

  function kies(opt: KeuzeOptie) {
    if (opt.disabled) return
    onChange(opt.value)
    setOpen(false)
  }

  function onTriggerKey(e: KeyboardEvent<HTMLButtonElement>) {
    if (disabled) return
    if (e.key === 'ArrowDown' || e.key === 'Enter' || e.key === ' ') {
      e.preventDefault()
      setOpen(true)
    }
  }

  function onLijstKey(e: KeyboardEvent<HTMLUListElement>) {
    if (e.key === 'ArrowDown') {
      e.preventDefault()
      setFocusIdx((cur) => {
        const pos = enabled.findIndex(({ i }) => i === cur)
        const next = enabled[Math.min(pos + 1, enabled.length - 1)]
        return next?.i ?? cur
      })
    } else if (e.key === 'ArrowUp') {
      e.preventDefault()
      setFocusIdx((cur) => {
        const pos = enabled.findIndex(({ i }) => i === cur)
        const prev = enabled[Math.max(pos - 1, 0)]
        return prev?.i ?? cur
      })
    } else if (e.key === 'Enter' || e.key === ' ') {
      e.preventDefault()
      const opt = options[focusIdx]
      if (opt) kies(opt)
    } else if (e.key === 'Home') {
      e.preventDefault()
      setFocusIdx(enabled[0]?.i ?? 0)
    } else if (e.key === 'End') {
      e.preventDefault()
      setFocusIdx(enabled[enabled.length - 1]?.i ?? 0)
    }
  }

  return (
    <div
      ref={rootRef}
      className={`keuze-lijst keuze-lijst--${variant}${open ? ' is-open' : ''}${className ? ` ${className}` : ''}`}
    >
      {label ? (
        <label className="keuze-lijst__label" id={`${id}-label`} htmlFor={id}>
          {label}
        </label>
      ) : null}
      <button
        type="button"
        id={id}
        className="keuze-lijst__trigger"
        disabled={disabled}
        aria-haspopup="listbox"
        aria-expanded={open}
        aria-controls={lijstId}
        aria-labelledby={label ? `${id}-label` : undefined}
        aria-label={ariaLabel ?? (!label ? actief?.label : undefined)}
        onClick={() => setOpen((v) => !v)}
        onKeyDown={onTriggerKey}
      >
        <span className="keuze-lijst__waarde">{actief?.label ?? '—'}</span>
        <span className="keuze-lijst__chevron" aria-hidden>
          <Icon name="chevron-down" size={16} />
        </span>
      </button>
      {open ? (
        <ul
          id={lijstId}
          className="keuze-lijst__menu"
          role="listbox"
          tabIndex={-1}
          aria-labelledby={label ? `${id}-label` : undefined}
          onKeyDown={onLijstKey}
          ref={(el) => el?.focus()}
        >
          {options.map((opt, i) => {
            const geselecteerd = opt.value === value
            return (
              <li key={`${opt.value}-${i}`} role="presentation">
                <button
                  type="button"
                  role="option"
                  aria-selected={geselecteerd}
                  disabled={opt.disabled}
                  className={`keuze-lijst__optie${geselecteerd ? ' is-geselecteerd' : ''}${i === focusIdx ? ' is-focus' : ''}`}
                  onMouseEnter={() => setFocusIdx(i)}
                  onClick={() => kies(opt)}
                >
                  <span>{opt.label}</span>
                  {geselecteerd ? (
                    <span className="keuze-lijst__check" aria-hidden>
                      <Icon name="check" size={14} />
                    </span>
                  ) : null}
                </button>
              </li>
            )
          })}
        </ul>
      ) : null}
    </div>
  )
}
