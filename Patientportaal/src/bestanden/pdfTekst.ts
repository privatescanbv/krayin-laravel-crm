import { getDocument, GlobalWorkerOptions } from 'pdfjs-dist'
import pdfWorker from 'pdfjs-dist/build/pdf.worker.min.mjs?url'

GlobalWorkerOptions.workerSrc = pdfWorker

export async function leesPdfTekst(bestand: Blob): Promise<string> {
  const data = new Uint8Array(await bestand.arrayBuffer())
  const ladenTaak = getDocument({
    data,
    disableAutoFetch: true,
    disableStream: true,
    useSystemFonts: true,
    useWasm: false,
  })
  try {
    const documentPdf = await ladenTaak.promise
    const delen: string[] = []
    for (let nummer = 1; nummer <= documentPdf.numPages; nummer += 1) {
      const pagina = await documentPdf.getPage(nummer)
      const inhoud = await pagina.getTextContent()
      delen.push(
        inhoud.items
          .map((item) => ('str' in item ? item.str : ''))
          .join(' '),
      )
    }
    return delen.join('\n')
  } finally {
    await ladenTaak.destroy()
  }
}
