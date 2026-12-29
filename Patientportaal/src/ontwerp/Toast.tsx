/**
 * Lichte toast-meldingen voor succes, fout en info.
 */

import {
  useCallback,
  useContext,
  useEffect,
  useMemo,
  useRef,
  useState,
  type ReactNode,
} from 'react'
import { createPortal } from 'react-dom'
import { Icon, type IconName } from './Icon'
import {
  ToastContext,
  type ToastContextWaarde,
  type ToastOpties,
  type ToastVariant,
} from './toastContext'
import { useTaal } from '@/i18n/taalContext'
import { vertaalBekendeMelding } from '@/i18n/vertaalMelding'

export type { ToastOpties, ToastVariant } from './toastContext'

interface ToastItem {
  id: string
  tekst: string
  variant: ToastVariant
  duurMs: number
}

const DEFAULT_DUUR: Record<ToastVariant, number> = {
  succes: 4200,
  fout: 5600,
  info: 4200,
}

const VARIANT_ICOON: Record<ToastVariant, IconName> = {
  succes: 'check',
  fout: 'alert',
  info: 'info',
}

let toastTeller = 0

export function ToastProvider({ children }: { children: ReactNode }) {
  const [items, setItems] = useState<ToastItem[]>([])
  const timers = useRef<Map<string, number>>(new Map())

  const verwijder = useCallback((id: string) => {
    const t = timers.current.get(id)
    if (t) {
      window.clearTimeout(t)
      timers.current.delete(id)
    }
    setItems((lijst) => lijst.filter((i) => i.id !== id))
  }, [])

  const toon = useCallback(
    (tekst: string, opties?: ToastOpties) => {
      const variant = opties?.variant ?? 'info'
      const duurMs = opties?.duurMs ?? DEFAULT_DUUR[variant]
      const id = `toast-${++toastTeller}`
      setItems((lijst) => [...lijst.slice(-3), { id, tekst, variant, duurMs }])
      const timer = window.setTimeout(() => verwijder(id), duurMs)
      timers.current.set(id, timer)
    },
    [verwijder],
  )

  useEffect(() => {
    const map = timers.current
    return () => {
      for (const t of map.values()) window.clearTimeout(t)
      map.clear()
    }
  }, [])

  const waarde = useMemo<ToastContextWaarde>(
    () => ({
      toon,
      succes: (tekst, opties) => toon(tekst, { ...opties, variant: 'succes' }),
      fout: (tekst, opties) => toon(tekst, { ...opties, variant: 'fout' }),
      info: (tekst, opties) => toon(tekst, { ...opties, variant: 'info' }),
    }),
    [toon],
  )

  return (
    <ToastContext.Provider value={waarde}>
      {children}
      <ToastHost items={items} onSluit={verwijder} />
    </ToastContext.Provider>
  )
}

export function useToast(): ToastContextWaarde {
  return useContext(ToastContext)
}

function ToastHost({
  items,
  onSluit,
}: {
  items: ToastItem[]
  onSluit: (id: string) => void
}) {
  const { t } = useTaal()
  if (typeof document === 'undefined') return null

  return createPortal(
    <div className="toast-host" aria-live="polite" aria-relevant="additions">
      {items.map((item) => (
        <div
          key={item.id}
          className={`toast toast--${item.variant}`}
          role={item.variant === 'fout' ? 'alert' : 'status'}
        >
          <span className="toast__icoon" aria-hidden>
            <Icon name={VARIANT_ICOON[item.variant]} size={18} />
          </span>
          <p className="toast__tekst">{vertaalBekendeMelding(item.tekst, t)}</p>
          <button
            type="button"
            className="toast__sluit"
            aria-label={t.nav.meldingSluiten}
            onClick={() => onSluit(item.id)}
          >
            <Icon name="x" size={16} />
          </button>
          <span
            className="toast__voortgang"
            style={{ animationDuration: `${item.duurMs}ms` }}
            aria-hidden
          />
        </div>
      ))}
    </div>,
    document.body,
  )
}
