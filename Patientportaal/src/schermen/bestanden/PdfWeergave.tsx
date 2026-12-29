import { useEffect, useRef, useState } from 'react'
import {
  getDocument,
  GlobalWorkerOptions,
  type PDFDocumentLoadingTask,
  type PDFDocumentProxy,
  type RenderTask,
} from 'pdfjs-dist'
import pdfWorker from 'pdfjs-dist/build/pdf.worker.min.mjs?url'
import { LaadIndicator } from '@/ontwerp/LaadIndicator'
import './pdf-weergave.css'

GlobalWorkerOptions.workerSrc = pdfWorker

interface Props {
  bestand: Blob
  titel: string
}

export function PdfWeergave({ bestand, titel }: Props) {
  const hostRef = useRef<HTMLDivElement>(null)
  const [status, setStatus] = useState<'laden' | 'klaar' | 'fout'>('laden')

  useEffect(() => {
    const host = hostRef.current
    if (!host) return
    let gestopt = false
    let ladenTaak: PDFDocumentLoadingTask | null = null
    let documentPdf: PDFDocumentProxy | null = null
    const taken: RenderTask[] = []
    let timer = 0
    let laatsteBreedte = 0
    let eersteKeer = true

    async function teken() {
      if (!host) return
      if (eersteKeer) setStatus('laden')
      try {
        if (!documentPdf) {
          const data = new Uint8Array(await bestand.arrayBuffer())
          if (gestopt) return
          ladenTaak = getDocument({
            data,
            disableAutoFetch: true,
            disableStream: true,
            useSystemFonts: true,
            useWasm: false,
          })
          documentPdf = await ladenTaak.promise
        }
        if (gestopt || !documentPdf) return
        for (const taak of taken) taak.cancel()
        taken.length = 0
        host.replaceChildren()
        const breedte = Math.max(host.clientWidth, 280)
        laatsteBreedte = breedte
        const dpr = Math.min(window.devicePixelRatio || 1, 2)
        for (let nummer = 1; nummer <= documentPdf.numPages; nummer += 1) {
          const pagina = await documentPdf.getPage(nummer)
          if (gestopt) return
          const basis = pagina.getViewport({ scale: 1 })
          const schaal = breedte / basis.width
          const viewport = pagina.getViewport({ scale: schaal * dpr })
          const canvas = document.createElement('canvas')
          canvas.width = Math.floor(viewport.width)
          canvas.height = Math.floor(viewport.height)
          canvas.style.width = '100%'
          canvas.style.height = 'auto'
          canvas.setAttribute('role', 'img')
          canvas.setAttribute(
            'aria-label',
            documentPdf.numPages > 1 ? `${titel}, pagina ${nummer}` : titel,
          )
          const vel = document.createElement('div')
          vel.className = 'pdf-weergave__pagina'
          vel.appendChild(canvas)
          host.appendChild(vel)
          const taak = pagina.render({ canvas, viewport })
          taken.push(taak)
          await taak.promise
        }
        if (!gestopt) {
          eersteKeer = false
          setStatus('klaar')
        }
      } catch (fout) {
        if (gestopt) return
        if (fout instanceof Error && fout.name === 'RenderingCancelledException') return
        setStatus('fout')
      }
    }

    void teken()
    const observer = new ResizeObserver(() => {
      const breedte = host.clientWidth
      if (Math.abs(breedte - laatsteBreedte) < 2) return
      window.clearTimeout(timer)
      timer = window.setTimeout(() => {
        void teken()
      }, 120)
    })
    observer.observe(host)

    return () => {
      gestopt = true
      window.clearTimeout(timer)
      observer.disconnect()
      for (const taak of taken) taak.cancel()
      void ladenTaak?.destroy()
    }
  }, [bestand, titel])

  return (
    <div className="pdf-weergave" aria-busy={status === 'laden'}>
      {status === 'laden' ? (
        <div className="pdf-weergave__laden">
          <LaadIndicator />
        </div>
      ) : null}
      {status === 'fout' ? (
        <p className="pdf-weergave__fout">
          Het document kan niet worden getoond. Download het bestand om het te openen.
        </p>
      ) : null}
      <div
        ref={hostRef}
        className="pdf-weergave__bladen"
        hidden={status === 'fout'}
        style={status === 'laden' ? { visibility: 'hidden', height: 0, overflow: 'hidden' } : undefined}
      />
    </div>
  )
}
