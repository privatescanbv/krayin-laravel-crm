import {
  useEffect,
  useId,
  useLayoutEffect,
  useMemo,
  useRef,
  useState,
  type MouseEvent as ReactMouseEvent,
} from 'react'
import { Icon } from './Icon'
import { KeuzeLijst } from './KeuzeLijst'
import {
  WEEKDAGEN,
  binnenBereik,
  kalenderDagen,
  leesIso,
  maandNaam,
  parseInvoer,
  toonDatum,
  vandaagIso,
} from './datumKalender'
import './datum-kiezer.css'

interface Props {
  id?: string
  value: string
  onChange: (waarde: string) => void
  onBlur?: (waarde: string) => void
  required?: boolean
  disabled?: boolean
  min?: string
  max?: string
  placeholder?: string
  toonVandaag?: boolean
  'aria-invalid'?: boolean
  'aria-describedby'?: string
}

function ankerZicht(value: string, max?: string) {
  const gekozen = leesIso(value) ?? leesIso(max ?? '')
  const nu = new Date()
  return {
    jaar: gekozen?.jaar ?? nu.getFullYear(),
    maand: gekozen?.maand ?? nu.getMonth(),
  }
}

export function DatumKiezer({
  id,
  value,
  onChange,
  onBlur,
  required = false,
  disabled = false,
  min,
  max,
  placeholder = 'dd-mm-jjjj',
  toonVandaag = true,
  'aria-invalid': ariaInvalid,
  'aria-describedby': ariaDescribedby,
}: Props) {
  const autoId = useId()
  const veldId = id ?? autoId
  const wortel = useRef<HTMLDivElement>(null)
  const [open, setOpen] = useState(false)
  const [omhoog, setOmhoog] = useState(false)
  const [tekst, setTekst] = useState(toonDatum(value))
  const [zicht, setZicht] = useState(() => ankerZicht(value, max))

  useEffect(() => {
    setTekst(toonDatum(value))
    if (leesIso(value)) setZicht(ankerZicht(value, max))
  }, [value, max])

  useLayoutEffect(() => {
    if (!open || !wortel.current) {
      setOmhoog(false)
      return
    }
    const rect = wortel.current.getBoundingClientRect()
    const ruimteOnder = window.innerHeight - rect.bottom
    setOmhoog(ruimteOnder < 360 && rect.top > ruimteOnder)
  }, [open])

  useEffect(() => {
    if (!open) return
    function buiten(event: MouseEvent) {
      if (!wortel.current?.contains(event.target as Node)) setOpen(false)
    }
    function toets(event: KeyboardEvent) {
      if (event.key !== 'Escape') return
      if (wortel.current?.querySelector('.keuze-lijst.is-open')) return
      setOpen(false)
    }
    document.addEventListener('mousedown', buiten)
    document.addEventListener('keydown', toets)
    return () => {
      document.removeEventListener('mousedown', buiten)
      document.removeEventListener('keydown', toets)
    }
  }, [open])

  const jaren = useMemo(() => {
    const nu = new Date().getFullYear()
    const van = leesIso(min ?? '')?.jaar ?? nu - 120
    const tot = leesIso(max ?? '')?.jaar ?? nu + 5
    const lijst: number[] = []
    for (let jaar = tot; jaar >= van; jaar -= 1) lijst.push(jaar)
    return lijst
  }, [min, max])

  const dagen = kalenderDagen(zicht.jaar, zicht.maand)
  const [vandaag] = useState(() => vandaagIso())

  function houdFocus(event: ReactMouseEvent) {
    event.preventDefault()
  }

  function kies(iso: string) {
    if (!binnenBereik(iso, min, max)) return
    onChange(iso)
    setTekst(toonDatum(iso))
    setZicht(ankerZicht(iso, max))
    setOpen(false)
    onBlur?.(iso)
  }

  function verschuif(delta: number) {
    const datum = new Date(zicht.jaar, zicht.maand + delta, 1)
    setZicht({ jaar: datum.getFullYear(), maand: datum.getMonth() })
  }

  function bevestigTekst() {
    const parsed = parseInvoer(tekst)
    if (parsed === '') {
      onChange('')
      onBlur?.('')
      return
    }
    if (parsed && binnenBereik(parsed, min, max)) {
      onChange(parsed)
      setTekst(toonDatum(parsed))
      onBlur?.(parsed)
      return
    }
    setTekst(toonDatum(value))
    onBlur?.(value)
  }

  function openKalender() {
    if (disabled) return
    setZicht(ankerZicht(parseInvoer(tekst) || value, max))
    setOpen(true)
  }

  return (
    <div className={`datum-kiezer${open ? ' is-open' : ''}`} ref={wortel}>
      <div className="datum-kiezer__veld">
        <input
          id={veldId}
          type="text"
          inputMode="numeric"
          autoComplete="bday"
          placeholder={placeholder}
          value={tekst}
          required={required}
          disabled={disabled}
          aria-invalid={ariaInvalid}
          aria-describedby={ariaDescribedby}
          aria-haspopup="dialog"
          aria-expanded={open}
          onChange={(e) => setTekst(e.target.value)}
          onBlur={bevestigTekst}
          onFocus={openKalender}
        />
        <button
          type="button"
          className="datum-kiezer__knop"
          aria-label="Kalender openen"
          disabled={disabled}
          onMouseDown={houdFocus}
          onClick={() => {
            if (open) setOpen(false)
            else openKalender()
          }}
        >
          <Icon name="calendar" size={18} />
        </button>
      </div>
      {open ? (
        <div
          className={`datum-kiezer__paneel${omhoog ? ' is-omhoog' : ''}`}
          role="dialog"
          aria-label="Datum kiezen"
          onMouseDown={houdFocus}
        >
          <div className="datum-kiezer__kop">
            <button type="button" className="datum-kiezer__nav" aria-label="Vorige maand" onClick={() => verschuif(-1)}>
              <Icon name="chevron-left" size={18} />
            </button>
            <KeuzeLijst
              id={`${veldId}-maand`}
              aria-label="Maand"
              value={String(zicht.maand)}
              options={Array.from({ length: 12 }, (_, maand) => ({
                value: String(maand),
                label: maandNaam(maand),
              }))}
              onChange={(waarde) => setZicht((huidig) => ({ ...huidig, maand: Number(waarde) }))}
            />
            <KeuzeLijst
              id={`${veldId}-jaar`}
              aria-label="Jaar"
              value={String(zicht.jaar)}
              options={jaren.map((jaar) => ({ value: String(jaar), label: String(jaar) }))}
              onChange={(waarde) => setZicht((huidig) => ({ ...huidig, jaar: Number(waarde) }))}
            />
            <button type="button" className="datum-kiezer__nav" aria-label="Volgende maand" onClick={() => verschuif(1)}>
              <Icon name="chevron" size={18} />
            </button>
          </div>
          <div className="datum-kiezer__week">
            {WEEKDAGEN.map((dag) => (
              <span key={dag}>{dag}</span>
            ))}
          </div>
          <div className="datum-kiezer__dagen">
            {dagen.map((dag) => {
              const uit = !binnenBereik(dag.iso, min, max)
              return (
                <button
                  key={dag.iso}
                  type="button"
                  className={[
                    'datum-kiezer__dag',
                    dag.buiten ? 'is-buiten' : '',
                    dag.iso === value ? 'is-gekozen' : '',
                    dag.iso === vandaag ? 'is-vandaag' : '',
                  ]
                    .filter(Boolean)
                    .join(' ')}
                  disabled={uit}
                  aria-label={toonDatum(dag.iso)}
                  aria-pressed={dag.iso === value}
                  onClick={() => kies(dag.iso)}
                >
                  {dag.dag}
                </button>
              )
            })}
          </div>
          <div className="datum-kiezer__voet">
            <button
              type="button"
              className="datum-kiezer__actie"
              onClick={() => {
                onChange('')
                setTekst('')
                setOpen(false)
                onBlur?.('')
              }}
            >
              Wissen
            </button>
            {toonVandaag ? (
              <button
                type="button"
                className="datum-kiezer__actie"
                disabled={!binnenBereik(vandaag, min, max)}
                onClick={() => kies(vandaag)}
              >
                Vandaag
              </button>
            ) : null}
          </div>
        </div>
      ) : null}
    </div>
  )
}
