import { useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { krijgCrm } from '@/api'
import { ApiFout } from '@/api/httpClient'
import { useCrmQuery } from '@/app/useCrmQuery'
import { StatusWeergave } from '@/ontwerp/StatusWeergave'
import { veiligeInfokaartHtml } from '@/zorg/infokaartHtml'

export function InfokaartDetailPagina() {
  const { id = '', kaartId = '' } = useParams()
  const crm = krijgCrm()
  const { data, status, foutTekst, herlaad } = useCrmQuery(() => crm.haalInfokaart(id, kaartId), [id, kaartId])
  const [melding, setMelding] = useState('')

  async function markeer() {
    if (!data) return
    setMelding('')
    try {
      await crm.markeerInfokaartGelezen(id, kaartId, data.versieId)
      void herlaad()
    } catch (err) {
      if (err instanceof ApiFout && err.status === 409) {
        setMelding('Deze infokaart is bijgewerkt. De nieuwe versie is opnieuw geladen.')
        void herlaad()
        return
      }
      setMelding(err instanceof ApiFout ? err.message : 'Opslaan is niet gelukt.')
    }
  }

  async function download() {
    const blob = await crm.downloadInfokaart(id, kaartId)
    const url = URL.createObjectURL(blob)
    const a = document.createElement('a')
    a.href = url
    a.download = `infokaart-${kaartId}.pdf`
    a.click()
    window.setTimeout(() => URL.revokeObjectURL(url), 1500)
  }

  if (status !== 'klaar' || !data) {
    return <StatusWeergave status={status} foutTekst={foutTekst} onOpnieuw={() => void herlaad()} />
  }

  return (
    <div>
      <p>
        <Link className="link-pijl" to={`/zorg/${id}/infokaarten`}>
          ← Infokaarten
        </Link>
      </p>
      <h1 className="pagina-titel pagina-titel--sm">{data.naam}</h1>
      {data.taalTerugval ? <p className="pagina-lead">Deze kaart is niet beschikbaar in de gevraagde taal.</p> : null}
      {melding ? <p className="veld__fout">{melding}</p> : null}
      {data.inhoudOnleesbaar || !data.inhoud ? (
        <p>De inhoud van deze kaart kan nu niet worden getoond. Download de pdf.</p>
      ) : (
        <div className="panel" dangerouslySetInnerHTML={{ __html: veiligeInfokaartHtml(data.inhoud) }} />
      )}
      <div className="u-gap-acties">
        <button type="button" className="btn btn--ghost btn--pill btn--sm" onClick={() => void download()}>
          Pdf downloaden
        </button>
        {data.status !== 'read' ? (
          <button type="button" className="btn btn--primair btn--pill btn--sm" onClick={() => void markeer()}>
            Markeer als gelezen
          </button>
        ) : null}
      </div>
    </div>
  )
}
