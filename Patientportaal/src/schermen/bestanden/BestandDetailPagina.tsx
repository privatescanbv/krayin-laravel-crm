import { useEffect, useMemo, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { krijgCrm } from '@/api'
import { useCrmQuery } from '@/app/useCrmQuery'
import { useToast } from '@/ontwerp/Toast'
import { StatusWeergave } from '@/ontwerp/StatusWeergave'
import { Icon } from '@/ontwerp/Icon'
import { useTaal } from '@/i18n/taalContext'
import type { DocumentItem } from '@/api/types'
import { formatDatumTijd } from '@/app/datums'
import { downloadBestandsnaam } from '@/bestanden/documentDownload'
import { soortVanKop, leesBlobKop } from '@/bestanden/blobVeilig'
import {
  parseDocumentTekst,
  type DocumentVoorbeeldRegel,
} from '@/bestanden/documentVoorbeeld'
import { maakVragenlijstDownload, moetVragenlijstPdfMaken } from '@/bestanden/vragenlijstDownload'
import { toonDocumentWaarde } from '@/bestanden/vragenlijstPdf'
import { PdfWeergave } from './PdfWeergave'
import './bestand-detail.css'

function isFactuur(doc: DocumentItem) {
  const tekst = `${doc.categorie} ${doc.type} ${doc.titel}`.toLowerCase()
  return (
    doc.categorie === 'financieel' ||
    tekst.includes('factuur') ||
    tekst.includes('financ') ||
    Boolean(doc.bedrag || doc.financieelStatus)
  )
}

function soortLabel(doc: DocumentItem): string {
  if (doc.placeholder) return 'placeholder'
  if (doc.categorie === 'vragenlijst' || doc.titel.toLowerCase().includes('vragenlijst')) {
    return 'Vragenlijst'
  }
  if (doc.categorie === 'financieel') return 'Financieel'
  if (doc.categorie === 'mri') return 'Beelden'
  if (doc.categorie === 'infokaart') return 'Informatie'
  return doc.type || 'Document'
}

function groepeerRegels(regels: DocumentVoorbeeldRegel[]) {
  const groepen: Array<{ kop?: string; regels: DocumentVoorbeeldRegel[] }> = []
  for (const regel of regels) {
    if (regel.soort === 'kop') {
      groepen.push({ kop: regel.waarde, regels: [] })
      continue
    }
    if (groepen.length === 0) groepen.push({ regels: [] })
    groepen[groepen.length - 1]?.regels.push(regel)
  }
  return groepen.filter((groep) => groep.kop || groep.regels.length > 0)
}

export function BestandDetailPagina() {
  const { t } = useTaal()
  const { id = '' } = useParams()
  const crm = krijgCrm()
  const toast = useToast()
  const { data, status, foutTekst } = useCrmQuery(() => crm.haalDocument(id), [id])
  const [bezig, setBezig] = useState(false)
  const [handtekeningUrl, setHandtekeningUrl] = useState<string | null>(null)
  const [voorbeeldUrl, setVoorbeeldUrl] = useState<string | null>(null)
  const [voorbeeldPdf, setVoorbeeldPdf] = useState<Blob | null>(null)
  const [voorbeeldSoort, setVoorbeeldSoort] = useState<'tekst' | 'beeld' | 'pdf' | null>(null)
  const [voorbeeldRegels, setVoorbeeldRegels] = useState<DocumentVoorbeeldRegel[]>([])

  useEffect(() => {
    if (!id || status !== 'klaar') return
    void crm.markeerDocumentGelezen(id)
  }, [crm, id, status])

  useEffect(() => {
    const handtekeningId = data?.handtekeningId
    if (!handtekeningId) {
      setHandtekeningUrl(null)
      return
    }
    let url: string | null = null
    let gestopt = false
    void crm
      .downloadDocument(handtekeningId)
      .then(async (blob) => {
        if (gestopt) return
        const soort = soortVanKop(await leesBlobKop(blob))
        if (soort !== 'jpeg' && soort !== 'png') return
        url = URL.createObjectURL(blob)
        setHandtekeningUrl(url)
      })
      .catch(() => {
        if (!gestopt) setHandtekeningUrl(null)
      })
    return () => {
      gestopt = true
      if (url) URL.revokeObjectURL(url)
    }
  }, [crm, data?.handtekeningId])

  useEffect(() => {
    if (!data?.downloadbaar) {
      setVoorbeeldUrl(null)
      setVoorbeeldPdf(null)
      setVoorbeeldSoort(null)
      setVoorbeeldRegels([])
      return
    }
    let url: string | null = null
    let gestopt = false
    void crm
      .downloadDocument(data.id)
      .then(async (blob) => {
        if (gestopt) return
        const soort = soortVanKop(await leesBlobKop(blob))
        if (soort === 'tekst' || data.placeholder) {
          const tekst = await blob.text()
          if (gestopt) return
          setVoorbeeldSoort('tekst')
          setVoorbeeldRegels(parseDocumentTekst(tekst, data.titel))
          setVoorbeeldUrl(null)
          setVoorbeeldPdf(null)
          return
        }
        if (soort === 'jpeg' || soort === 'png' || soort === 'gif') {
          url = URL.createObjectURL(blob)
          setVoorbeeldSoort('beeld')
          setVoorbeeldUrl(url)
          setVoorbeeldPdf(null)
          setVoorbeeldRegels([])
          return
        }
        if (soort === 'pdf') {
          setVoorbeeldSoort('pdf')
          setVoorbeeldPdf(blob)
          setVoorbeeldUrl(null)
          setVoorbeeldRegels([])
        }
      })
      .catch(() => {
        if (!gestopt) {
          setVoorbeeldSoort(null)
          setVoorbeeldRegels([])
          setVoorbeeldUrl(null)
          setVoorbeeldPdf(null)
        }
      })
    return () => {
      gestopt = true
      if (url) URL.revokeObjectURL(url)
    }
  }, [crm, data])

  const groepen = useMemo(() => groepeerRegels(voorbeeldRegels), [voorbeeldRegels])

  if (status !== 'klaar' || !data) {
    return <StatusWeergave status={status} foutTekst={foutTekst} />
  }

  async function download() {
    setBezig(true)
    try {
      const vragenlijst = moetVragenlijstPdfMaken(data!)
      const bestand = vragenlijst
        ? await maakVragenlijstDownload(crm, data!)
        : { blob: await crm.downloadDocument(data!.id), naam: downloadBestandsnaam(data!) }
      const url = URL.createObjectURL(bestand.blob)
      const a = document.createElement('a')
      a.href = url
      a.download = bestand.naam
      a.rel = 'noopener'
      document.body.appendChild(a)
      a.click()
      a.remove()
      window.setTimeout(() => URL.revokeObjectURL(url), 1500)
      await crm.registreerAudit({
        actie: 'document-download',
        objectType: 'document',
        objectId: data!.id,
        uitkomst: 'ok',
      })
    } catch (err) {
      toast.fout(err instanceof Error ? err.message : t.meldingen.downloadMislukt)
    } finally {
      setBezig(false)
    }
  }

  return (
    <div className="pagina-kolom pagina-kolom--middel bestand-detail">
      <Link className="terug-link" to="/bestanden">
        <Icon name="chevron-left" size={15} />
        Terug naar bestanden
      </Link>

      <header className="bestand-detail__kop">
        <p className="bestand-detail__soort">{soortLabel(data)}</p>
        <h1 className="pagina-titel pagina-titel--sm">{data.titel}</h1>
        {data.placeholder ? (
          <p className="pagina-lead">placeholder. Dit bestand staat nog niet in het dossier.</p>
        ) : null}
      </header>

      <div className="detail-split print-vriendelijk">
        <section className="detail-split__main">
          {data.placeholder ? null : (
            <div className="kv" data-m="kv">
              <span className="kv__label">Datum</span>
              <span className="kv__waarde">{formatDatumTijd(data.datum)}</span>
            </div>
          )}
          {data.trajectLabel ? (
            <div className="kv" data-m="kv">
              <span className="kv__label">Traject</span>
              <span className="kv__waarde">
                {data.trajectId ? <Link to={`/zorg/${data.trajectId}`}>{data.trajectLabel}</Link> : data.trajectLabel}
              </span>
            </div>
          ) : null}
          {data.versie ? (
            <div className="kv" data-m="kv">
              <span className="kv__label">Versie</span>
              <span className="kv__waarde">{data.versie}</span>
            </div>
          ) : null}
          {data.bedrag ? (
            <div className="kv" data-m="kv">
              <span className="kv__label">Bedrag</span>
              <span className="kv__waarde">
                {data.bedrag}
                {data.financieelStatus ? ` (${data.financieelStatus})` : ''}
              </span>
            </div>
          ) : null}

          {voorbeeldSoort === 'tekst' && groepen.length > 0 ? (
            <div className="bestand-detail__voorbeeld">
              {groepen.map((groep, index) => (
                <section key={`${groep.kop ?? 'tekst'}-${index}`} className="bestand-detail__groep">
                  {groep.kop ? <h2>{groep.kop}</h2> : null}
                  {groep.regels.map((regel, regelIndex) =>
                    regel.soort === 'veld' ? (
                      <div key={`${regel.label}-${regelIndex}`} className="kv" data-m="kv">
                        <span className="kv__label">{regel.label}</span>
                        <span className="kv__waarde">{toonDocumentWaarde(regel.waarde)}</span>
                      </div>
                    ) : (
                      <p key={`${regel.waarde}-${regelIndex}`} className="bestand-detail__tekst">
                        {regel.waarde}
                      </p>
                    ),
                  )}
                </section>
              ))}
            </div>
          ) : null}

          {voorbeeldSoort === 'beeld' && voorbeeldUrl ? (
            <img className="bestand-detail__beeld" src={voorbeeldUrl} alt={data.titel} />
          ) : null}
          {voorbeeldSoort === 'pdf' && voorbeeldPdf ? (
            <PdfWeergave bestand={voorbeeldPdf} titel={data.titel} />
          ) : null}

          {handtekeningUrl ? (
            <figure className="document-handtekening">
              <figcaption>Handtekening</figcaption>
              <img src={handtekeningUrl} alt="Handtekening bij deze vragenlijst" />
            </figure>
          ) : null}

          {isFactuur(data) ? (
            <p className="pagina-lead">
              Online betalen is in deze versie niet beschikbaar. Neem contact op bij vragen over uw
              factuur.
            </p>
          ) : null}
        </section>

        <aside className="detail-split__aside">
          <h2 className="bestand-detail__acties-titel">Acties</h2>
          <p className="bestand-detail__acties-tekst">
            Download het bestand of druk deze pagina af voor je eigen administratie.
          </p>
          <div className="bestand-detail__acties">
            {data.downloadbaar ? (
              <button
                type="button"
                className="btn btn--primair btn--pill"
                disabled={bezig}
                onClick={() => void download()}
              >
                <Icon name="download" size={16} />
                {bezig ? t.gemeenschappelijk.laden : t.gemeenschappelijk.download}
              </button>
            ) : null}
            <button type="button" className="btn btn--secundair btn--pill" onClick={() => window.print()}>
              Afdrukken
            </button>
            {data.mriOnderzoekId ? (
              <Link className="btn btn--secundair btn--pill" to={`/mri/${data.mriOnderzoekId}`}>
                {t.bestanden.bekijkBeelden}
              </Link>
            ) : null}
          </div>
        </aside>
      </div>
    </div>
  )
}
