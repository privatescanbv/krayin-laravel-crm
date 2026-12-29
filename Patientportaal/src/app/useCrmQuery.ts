/**
 * Eenvoudige data-hook voor CRM-poorten.
 * Zet ApiFout om naar schermstatus zonder body te lekken.
 * Harde laadtijd-limiet voorkomt een eeuwige spinner.
 */

import { useCallback, useEffect, useRef, useState } from 'react'
import { ApiFout, metUiAbort } from '@/api/httpClient'
import {
  API_NIET_GEBOUWD_MELDING,
  GEEN_TOEGANG_MELDING,
  VEILIGE_FOUTMELDING,
} from '@/beveiliging/fouten'
import type { SchermStatus } from '@/api/types'

/**
 * Moet 2× CRM Retry-After (~10s) + fetches dekken.
 * UI brak af na 15s terwijl 429-retry daarna wél 200 gaf.
 */
const MAX_LAADTIJD_MS = 45_000

function metLaadTimeout<T>(werk: Promise<T>, ms: number, signal: AbortSignal): Promise<T> {
  return new Promise<T>((resolve, reject) => {
    if (signal.aborted) {
      reject(new ApiFout(0, 'storing', VEILIGE_FOUTMELDING))
      return
    }
    const opAbort = () => {
      window.clearTimeout(timer)
      reject(new ApiFout(0, 'storing', VEILIGE_FOUTMELDING))
    }
    const timer = window.setTimeout(() => {
      signal.removeEventListener('abort', opAbort)
      reject(new ApiFout(0, 'storing', VEILIGE_FOUTMELDING))
    }, ms)
    signal.addEventListener('abort', opAbort, { once: true })
    werk.then(
      (waarde) => {
        window.clearTimeout(timer)
        signal.removeEventListener('abort', opAbort)
        resolve(waarde)
      },
      (fout) => {
        window.clearTimeout(timer)
        signal.removeEventListener('abort', opAbort)
        reject(fout)
      },
    )
  })
}

export function useCrmQuery<T>(lader: () => Promise<T>, deps: unknown[] = []) {
  const [data, setData] = useState<T | null>(null)
  const [status, setStatus] = useState<SchermStatus>('laden')
  const [foutTekst, setFoutTekst] = useState<string | undefined>()
  const aanvraagRef = useRef(0)
  const abortRef = useRef<AbortController | null>(null)
  const dataRef = useRef<T | null>(null)
  dataRef.current = data

  const herlaad = useCallback(async (opts?: { reset?: boolean }) => {
    const aanvraag = ++aanvraagRef.current
    const controller = new AbortController()
    abortRef.current = controller
    const timer = window.setTimeout(() => controller.abort(), MAX_LAADTIJD_MS)

    // reset: deps-wissel / eerste load → spinner. Anders: stale-while-revalidate (geen spinner bij 429-wacht).
    const reset = opts?.reset === true || dataRef.current == null
    if (reset) {
      dataRef.current = null
      setData(null)
      setStatus('laden')
    }
    setFoutTekst(undefined)
    try {
      const resultaat = await metLaadTimeout(
        metUiAbort(controller.signal, () => lader()),
        MAX_LAADTIJD_MS,
        controller.signal,
      )
      if (aanvraag !== aanvraagRef.current) return
      dataRef.current = resultaat
      setData(resultaat)
      if (Array.isArray(resultaat) && resultaat.length === 0) {
        setStatus('leeg')
      } else {
        setStatus('klaar')
      }
    } catch (fout) {
      if (aanvraag !== aanvraagRef.current) return
      const geabort =
        controller.signal.aborted ||
        (fout instanceof DOMException && fout.name === 'AbortError')
      // Navigatie-abort: geen foutscherm (nieuwe pagina laadt al).
      if (geabort) return
      dataRef.current = null
      setData(null)
      if (fout instanceof ApiFout && fout.code === 'geen-toegang') {
        setStatus('geen-toegang')
        setFoutTekst(GEEN_TOEGANG_MELDING)
      } else if (fout instanceof ApiFout && fout.code === 'api-niet-gebouwd') {
        setStatus('fout')
        setFoutTekst(API_NIET_GEBOUWD_MELDING)
      } else if (
        fout instanceof ApiFout &&
        import.meta.env.DEV &&
        fout.message &&
        fout.message !== VEILIGE_FOUTMELDING
      ) {
        setStatus('fout')
        setFoutTekst(fout.message)
      } else {
        setStatus('fout')
        setFoutTekst(VEILIGE_FOUTMELDING)
      }
    } finally {
      window.clearTimeout(timer)
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, deps)

  useEffect(() => {
    void herlaad({ reset: true })
    return () => {
      // Niet afbreken: Strict Mode unmount anders het lopende verzoek en de
      // volgende mount vraagt dezelfde CRM-data opnieuw (429).
      aanvraagRef.current += 1
    }
  }, [herlaad])

  return { data, status, foutTekst, herlaad, setData, setStatus }
}
