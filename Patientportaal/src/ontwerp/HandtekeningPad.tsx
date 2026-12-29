import { useCallback, useEffect, useRef, useState } from 'react'
import { useTaal } from '@/i18n/taalContext'
import './handtekening-pad.css'

interface Props {
  id: string
  value: string
  onChange: (waarde: string) => void
  invalid?: boolean
  describedBy?: string
}

interface Punt {
  x: number
  y: number
}

const MIN_AFSTAND = 12

function puntVanEvent(canvas: HTMLCanvasElement, event: React.PointerEvent<HTMLCanvasElement>): Punt {
  const rect = canvas.getBoundingClientRect()
  return {
    x: event.clientX - rect.left,
    y: event.clientY - rect.top,
  }
}

function afstand(a: Punt, b: Punt): number {
  return Math.hypot(b.x - a.x, b.y - a.y)
}

export function HandtekeningPad({ id, value, onChange, invalid, describedBy }: Props) {
  const { t } = useTaal()
  const canvasRef = useRef<HTMLCanvasElement | null>(null)
  const tekenen = useRef(false)
  const laatste = useRef<Punt | null>(null)
  const lengte = useRef(0)
  const laatsteExport = useRef('')
  const [inkt, setInkt] = useState(Boolean(value))
  const leeg = !inkt && !value

  const tekenContext = useCallback(() => {
    const canvas = canvasRef.current
    if (!canvas) return null
    const ctx = canvas.getContext('2d')
    if (!ctx) return null
    const ratio = window.devicePixelRatio || 1
    ctx.setTransform(ratio, 0, 0, ratio, 0, 0)
    ctx.lineCap = 'round'
    ctx.lineJoin = 'round'
    ctx.strokeStyle = '#17213f'
    ctx.lineWidth = 2.4
    return ctx
  }, [])

  const pasMaatAan = useCallback(() => {
    const canvas = canvasRef.current
    if (!canvas) return
    const rect = canvas.getBoundingClientRect()
    const ratio = window.devicePixelRatio || 1
    const breedte = Math.max(1, Math.round(rect.width * ratio))
    const hoogte = Math.max(1, Math.round(rect.height * ratio))
    if (canvas.width === breedte && canvas.height === hoogte) return
    const vorige = canvas.width > 0 && canvas.height > 0 ? canvas.toDataURL('image/png') : ''
    canvas.width = breedte
    canvas.height = hoogte
    const ctx = tekenContext()
    if (!ctx) return
    ctx.clearRect(0, 0, rect.width, rect.height)
    if (vorige && !leeg) {
      const img = new Image()
      img.onload = () => {
        ctx.drawImage(img, 0, 0, rect.width, rect.height)
      }
      img.src = vorige
    }
  }, [leeg, tekenContext])

  useEffect(() => {
    pasMaatAan()
    const canvas = canvasRef.current
    if (!canvas) return
    const observer = new ResizeObserver(() => pasMaatAan())
    observer.observe(canvas)
    return () => observer.disconnect()
  }, [pasMaatAan])

  useEffect(() => {
    const canvas = canvasRef.current
    const ctx = tekenContext()
    if (!canvas || !ctx) return
    const rect = canvas.getBoundingClientRect()
    if (!value) {
      if (!tekenen.current) {
        ctx.clearRect(0, 0, rect.width, rect.height)
        lengte.current = 0
        setInkt(false)
      }
      return
    }
    if (value === laatsteExport.current) return
    const img = new Image()
    img.onload = () => {
      const actueel = tekenContext()
      if (!actueel) return
      const maat = canvas.getBoundingClientRect()
      actueel.clearRect(0, 0, maat.width, maat.height)
      actueel.drawImage(img, 0, 0, maat.width, maat.height)
      lengte.current = Math.max(lengte.current, MIN_AFSTAND)
      setInkt(true)
    }
    img.src = value
  }, [value, tekenContext])

  function start(event: React.PointerEvent<HTMLCanvasElement>) {
    const canvas = canvasRef.current
    const ctx = tekenContext()
    if (!canvas || !ctx) return
    event.preventDefault()
    try {
      canvas.setPointerCapture(event.pointerId)
    } catch {
      /* sommige browsers weigeren capture buiten een echte pointer */
    }
    tekenen.current = true
    const punt = puntVanEvent(canvas, event)
    laatste.current = punt
    ctx.beginPath()
    ctx.moveTo(punt.x, punt.y)
  }

  function beweeg(event: React.PointerEvent<HTMLCanvasElement>) {
    if (!tekenen.current) return
    const canvas = canvasRef.current
    const ctx = tekenContext()
    if (!canvas || !ctx || !laatste.current) return
    event.preventDefault()
    const punt = puntVanEvent(canvas, event)
    lengte.current += afstand(laatste.current, punt)
    ctx.lineTo(punt.x, punt.y)
    ctx.stroke()
    ctx.beginPath()
    ctx.moveTo(punt.x, punt.y)
    laatste.current = punt
    if (lengte.current >= MIN_AFSTAND) setInkt(true)
  }

  function stop(event: React.PointerEvent<HTMLCanvasElement>) {
    if (!tekenen.current) return
    const canvas = canvasRef.current
    tekenen.current = false
    laatste.current = null
    try {
      if (canvas?.hasPointerCapture(event.pointerId)) {
        canvas.releasePointerCapture(event.pointerId)
      }
    } catch {
      /* capture was niet gezet */
    }
    if (!canvas || lengte.current < MIN_AFSTAND) {
      onChange('')
      setInkt(false)
      return
    }
    setInkt(true)
    const png = canvas.toDataURL('image/png')
    laatsteExport.current = png
    onChange(png)
  }

  function wissen() {
    const canvas = canvasRef.current
    const ctx = tekenContext()
    if (canvas && ctx) {
      const rect = canvas.getBoundingClientRect()
      ctx.clearRect(0, 0, rect.width, rect.height)
    }
    lengte.current = 0
    laatsteExport.current = ''
    setInkt(false)
    onChange('')
  }

  return (
    <div className={`sign-pad${invalid ? ' is-ongeldig' : ''}${leeg ? '' : ' is-gevuld'}`}>
      <canvas
        ref={canvasRef}
        id={id}
        className="sign-pad__doek"
        aria-label={t.vragenlijsten.handtekeningVeld}
        aria-invalid={invalid}
        aria-describedby={describedBy}
        onPointerDown={start}
        onPointerMove={beweeg}
        onPointerUp={stop}
        onPointerCancel={stop}
      />
      {leeg ? <span className="sign-pad__hint">{t.vragenlijsten.handtekeningHint}</span> : null}
      <button
        type="button"
        className="btn btn--ghost btn--pill btn--sm sign-pad__wissen"
        onClick={wissen}
        disabled={leeg}
      >
        {t.vragenlijsten.handtekeningWissen}
      </button>
    </div>
  )
}
