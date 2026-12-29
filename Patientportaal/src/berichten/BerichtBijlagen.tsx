import { useEffect, useState } from 'react'
import { krijgCrm } from '@/api'
import type { BerichtBijlage } from '@/api/types'
import { leesEersteZipBestand } from './zipMedia'
import { leesBlobKop, soortVanKop } from '@/bestanden/blobVeilig'

interface Props {
  berichtId: string
  bijlagen: BerichtBijlage[]
}

interface Weergave {
  id: string
  naam: string
  soort: BerichtBijlage['soort']
  url?: string
  fout?: boolean
}

function mimeVanNaam(naam: string, fallback: string): string {
  const n = naam.toLowerCase()
  if (n.endsWith('.webm')) return fallback.startsWith('video/') ? 'video/webm' : 'audio/webm'
  if (n.endsWith('.mp4') || n.endsWith('.m4v')) return 'video/mp4'
  if (n.endsWith('.mov')) return 'video/quicktime'
  if (n.endsWith('.m4a')) return 'audio/mp4'
  if (n.endsWith('.ogg')) return 'audio/ogg'
  if (n.endsWith('.mp3')) return 'audio/mpeg'
  if (n.endsWith('.wav')) return 'audio/wav'
  if (n.endsWith('.png')) return 'image/png'
  if (n.endsWith('.jpg') || n.endsWith('.jpeg')) return 'image/jpeg'
  return fallback || 'application/octet-stream'
}

async function speelbareBlob(bijlage: BerichtBijlage, blob: Blob): Promise<{ blob: Blob; mime: string }> {
  const zipNodig =
    bijlage.naam.toLowerCase().endsWith('.zip') ||
    blob.type.includes('zip') ||
    bijlage.soort === 'audio' ||
    bijlage.soort === 'video'
  if (zipNodig) {
    const binnen = await leesEersteZipBestand(blob)
    if (binnen) {
      const mime = mimeVanNaam(binnen.naam, blob.type)
      return { blob: new Blob([binnen.inhoud], { type: mime }), mime }
    }
  }
  return { blob, mime: blob.type || bijlage.mime }
}

export function BerichtBijlagen({ berichtId, bijlagen }: Props) {
  const [items, setItems] = useState<Weergave[]>([])

  useEffect(() => {
    let actief = true
    const urls: string[] = []
    const crm = krijgCrm()

    void (async () => {
      const volgende: Weergave[] = []
      for (const bijlage of bijlagen) {
        try {
          const raw = await crm.downloadBerichtBijlage(berichtId, bijlage)
          const klaar = await speelbareBlob(bijlage, raw)
          const inhoud = soortVanKop(await leesBlobKop(klaar.blob))
          const soort =
            inhoud === 'jpeg' || inhoud === 'png'
              ? 'afbeelding'
              : bijlage.soort === 'afbeelding'
                ? 'bestand'
                : bijlage.soort
          const url = URL.createObjectURL(
            soort === 'afbeelding' || soort === 'audio' || soort === 'video'
              ? klaar.blob
              : new Blob([klaar.blob], { type: 'application/octet-stream' }),
          )
          if (!actief) {
            URL.revokeObjectURL(url)
            return
          }
          urls.push(url)
          volgende.push({
            id: bijlage.id,
            naam: bijlage.naam,
            soort,
            url,
          })
        } catch {
          volgende.push({
            id: bijlage.id,
            naam: bijlage.naam,
            soort: bijlage.soort,
            fout: true,
          })
        }
      }
      if (actief) setItems(volgende)
    })()

    return () => {
      actief = false
      for (const url of urls) URL.revokeObjectURL(url)
    }
  }, [berichtId, bijlagen])

  if (bijlagen.length === 0) return null

  return (
    <div className="bubble__bijlagen">
      {(items.length > 0
        ? items
        : bijlagen.map((b): Weergave => ({ id: b.id, naam: b.naam, soort: b.soort }))
      ).map(
        (item) => (
          <div key={item.id} className="bubble__bijlage">
            {item.url && item.soort === 'afbeelding' ? (
              <img src={item.url} alt={item.naam} />
            ) : null}
            {item.url && item.soort === 'video' ? (
              <video src={item.url} controls playsInline />
            ) : null}
            {item.url && item.soort === 'audio' ? <audio src={item.url} controls /> : null}
            {item.url && item.soort === 'bestand' ? (
              <a href={item.url} download={item.naam}>
                {item.naam}
              </a>
            ) : null}
            {!item.url ? (
              <span>{item.fout ? `${item.naam} kon niet worden geladen.` : item.naam}</span>
            ) : null}
          </div>
        ),
      )}
    </div>
  )
}
