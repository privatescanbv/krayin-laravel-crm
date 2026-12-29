import { createContext } from 'react'

export type ToastVariant = 'succes' | 'fout' | 'info'

export interface ToastOpties {
  variant?: ToastVariant
  duurMs?: number
}

export interface ToastContextWaarde {
  toon: (tekst: string, opties?: ToastOpties) => void
  succes: (tekst: string, opties?: Omit<ToastOpties, 'variant'>) => void
  fout: (tekst: string, opties?: Omit<ToastOpties, 'variant'>) => void
  info: (tekst: string, opties?: Omit<ToastOpties, 'variant'>) => void
}

/** Stabiele noop-default — voorkomt crashes bij HMR als provider/hook even uit sync zijn. */
export const noopToast: ToastContextWaarde = {
  toon: () => undefined,
  succes: () => undefined,
  fout: () => undefined,
  info: () => undefined,
}

export const ToastContext = createContext<ToastContextWaarde>(noopToast)
