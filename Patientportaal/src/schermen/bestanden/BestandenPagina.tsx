import { useEffect, useMemo, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { krijgCrm } from '@/api'
import { useCrmQuery } from '@/app/useCrmQuery'
import { StatusWeergave } from '@/ontwerp/StatusWeergave'
import { KeuzeLijst } from '@/ontwerp/KeuzeLijst'
import { useSmalleFilters } from '@/ontwerp/FilterModal'
import { Icon } from '@/ontwerp/Icon'
import { TabelRij } from '@/ontwerp/TabelRij'
import { useToast } from '@/ontwerp/Toast'
import { useTaal } from '@/i18n/taalContext'
import { abonneerDocumentGelezen, isDocumentLokaalGelezen } from '@/bestanden/documentGelezen'
import { downloadBestandsnaam } from '@/bestanden/documentDownload'
import { maakVragenlijstDownload, moetVragenlijstPdfMaken } from '@/bestanden/vragenlijstDownload'
import { formatDatumTijd } from '@/app/datums'
import { UploadModal } from './UploadModal'
import type { DocumentItem } from '@/api/types'
import { leesDossierKeuze } from '@/api/dossierKeuze'

function uniekeWaarden(waarden: Array<string | undefined>): string[] {
  const gezien = new Set<string>()
  const uit: string[] = []
  for (const waarde of waarden) {
    const label = (waarde ?? '').trim()
    if (!label || gezien.has(label)) continue
    gezien.add(label)
    uit.push(label)
  }
  return uit.sort((a, b) => a.localeCompare(b, 'nl'))
}

export function BestandenPagina({ startUpload = false }: { startUpload?: boolean }) {
  const { t } = useTaal()
  const [typeFilter, setTypeFilter] = useState('')
  const [zorgFilter, setZorgFilter] = useState('')
  const [zoek, setZoek] = useState('')
  const [uploadOpen, setUploadOpen] = useState(startUpload)
  const smal = useSmalleFilters()
  const [gelezenTick, setGelezenTick] = useState(0)
  const [downloadBezig, setDownloadBezig] = useState<string | null>(null)
  const navigate = useNavigate()
  const toast = useToast()
  const crm = krijgCrm()

  useEffect(() => abonneerDocumentGelezen(() => setGelezenTick((n) => n + 1)), [])

  // Alleen documenten — types/trajecten CRM-calls joegen 429-storm (logs: 6+ vol-laden op /bestanden).
  const { data, status, foutTekst, herlaad } = useCrmQuery(() => crm.haalDocumenten(), [])

  const documenten = useMemo(() => {
    void gelezenTick
    return (data ?? []).map((d) =>
      isDocumentLokaalGelezen(d.id) ? { ...d, ongelezen: false } : d,
    )
  }, [data, gelezenTick])

  const typeOpties = useMemo(
    () => [
      { value: '', label: t.bestanden.alleTypen },
      ...uniekeWaarden(documenten.map((d) => d.type)).map((label) => ({ value: label, label })),
    ],
    [documenten, t.bestanden.alleTypen],
  )

  const zorgOpties = useMemo(
    () => [
      { value: '', label: smal ? t.bestanden.alleTrajecten : t.bestanden.alleZorgtrajecten },
      ...uniekeWaarden(documenten.map((d) => d.trajectLabel)).map((label) => ({
        value: label,
        label,
      })),
    ],
    [documenten, smal, t.bestanden.alleTrajecten, t.bestanden.alleZorgtrajecten],
  )

  const gefilterd = useMemo(() => {
    let items = documenten
    if (typeFilter) items = items.filter((d) => d.type === typeFilter)
    if (zorgFilter) items = items.filter((d) => (d.trajectLabel ?? '') === zorgFilter)
    if (zoek.trim()) {
      const q = zoek.toLowerCase()
      items = items.filter(
        (d) =>
          d.titel.toLowerCase().includes(q) ||
          (d.bestandsnaam ?? '').toLowerCase().includes(q) ||
          d.type.toLowerCase().includes(q) ||
          (d.trajectLabel ?? '').toLowerCase().includes(q),
      )
    }
    return items
  }, [documenten, typeFilter, zorgFilter, zoek])

  const filtersActief = Boolean(typeFilter || zorgFilter || zoek.trim())

  function wisFilters() {
    setTypeFilter('')
    setZorgFilter('')
    setZoek('')
  }

  const zoekVeld = (
    <label className="doc-filters__zoek-veld">
      <span>{t.bestanden.zoeken}</span>
      <span className="doc-filters__zoek">
        <Icon name="search" size={16} />
        <input
          type="text"
          placeholder={smal ? t.bestanden.zoeken : t.bestanden.zoekPlaceholder}
          value={zoek}
          onChange={(e) => setZoek(e.target.value)}
          aria-label={t.bestanden.zoeken}
        />
      </span>
    </label>
  )

  const typeVeld = (
    <KeuzeLijst
      label={smal ? undefined : t.bestanden.type}
      aria-label={t.bestanden.type}
      variant="filter"
      value={typeFilter}
      onChange={setTypeFilter}
      options={typeOpties}
    />
  )

  const zorgVeld = (
    <KeuzeLijst
      label={smal ? undefined : t.bestanden.zorgtraject}
      aria-label={t.bestanden.zorgtraject}
      variant="filter"
      value={zorgFilter}
      onChange={setZorgFilter}
      options={zorgOpties}
    />
  )

  function markeerGezien(docId: string) {
    void crm.markeerDocumentGelezen(docId)
  }

  async function download(doc: DocumentItem) {
    if (downloadBezig) return
    setDownloadBezig(doc.id)
    try {
      const vragenlijst = moetVragenlijstPdfMaken(doc)
      const bestand = vragenlijst
        ? await maakVragenlijstDownload(crm, doc)
        : { blob: await crm.downloadDocument(doc.id), naam: downloadBestandsnaam(doc) }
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
        objectId: doc.id,
        uitkomst: 'ok',
      })
      markeerGezien(doc.id)
    } catch (err) {
      toast.fout(err instanceof Error ? err.message : t.meldingen.downloadMislukt)
    } finally {
      setDownloadBezig(null)
    }
  }

  return (
    <div className="bestanden-pagina">
      <div>
        <h1 className="pagina-titel pagina-titel--sm">{t.bestanden.titel}</h1>
        <p className="pagina-lead pagina-lead--kort" style={{ marginBottom: 0 }}>
          {t.bestanden.lead}
        </p>
      </div>

      <div className="doc-filters" data-m="filt">
        {zoekVeld}
        {smal ? (
          <div className="bestanden-filters__keuzes">
            {typeVeld}
            {zorgVeld}
          </div>
        ) : (
          <>
            {typeVeld}
            {zorgVeld}
          </>
        )}
        <div className="doc-filters__rechts">
          {leesDossierKeuze()?.soort === 'gemachtigde' ? null : (
          <Link className="doc-filters__delen" to="/bestanden/delen">
            <Icon name="share" size={15} />
            {t.bestanden.delen}
          </Link>
          )}
          {(() => {
            const keuze = leesDossierKeuze()
            return keuze?.soort === 'gemachtigde' && !keuze.canAct
          })() ? null : (
          <button
            type="button"
            className="btn btn--primair btn--pill doc-filters__upload"
            onClick={() => setUploadOpen(true)}
          >
            <Icon name="upload" size={16} />
            {t.bestanden.upload}
          </button>
          )}
        </div>
      </div>

      <StatusWeergave
        status={status}
        foutTekst={foutTekst}
        leegTekst={t.bestanden.leeg}
        onOpnieuw={() => void herlaad()}
      >
        <div className="tabel-wrap tabel--docs">
          <div className="tabel-kop" data-m="thead">
            <span>{t.bestanden.bestand}</span>
            <span>{t.bestanden.type}</span>
            <span>{t.bestanden.datum}</span>
            <span>{t.bestanden.zorgtraject}</span>
            <span>{t.bestanden.actie}</span>
          </div>
          {gefilterd.length === 0 ? (
            <div className="tabel-leeg" role="status">
              <p>{filtersActief ? t.bestanden.filtersLeeg : t.bestanden.leeg}</p>
              {filtersActief ? (
                <button type="button" className="tabel-leeg__wissen" onClick={wisFilters}>
                  {t.bestanden.filtersWissen}
                </button>
              ) : null}
            </div>
          ) : (
            gefilterd.map((doc) => {
              const beelden = Boolean(doc.mriOnderzoekId)
              const doel = beelden ? `/mri/${doc.mriOnderzoekId}` : `/bestanden/${doc.id}`
              const datumLabel = formatDatumTijd(doc.datum)
              const ongelezen = Boolean(doc.ongelezen)
              return (
                <TabelRij
                  key={doc.id}
                  className={ongelezen ? 'is-ongelezen' : undefined}
                  primair={
                    <Link
                      className="tabel-titel-link"
                      to={doel}
                      onClick={() => markeerGezien(doc.id)}
                    >
                      {doc.titel}
                    </Link>
                  }
                  hint={datumLabel}
                >
                  <span className="tabel-cel tabel-cel--primair-dup">
                    <Link
                      className="rij-lijst__titel rij-lijst__titel--sm tabel-titel-link"
                      to={doel}
                      onClick={() => markeerGezien(doc.id)}
                    >
                      {doc.titel}
                    </Link>
                  </span>
                  <span className="tabel-cel tabel-type" data-label={t.bestanden.type}>
                    {doc.type}
                  </span>
                  <span className="tabel-cel tabel-cel--hint-dup tabel-datum" data-label={t.bestanden.datum}>
                    {datumLabel}
                  </span>
                  <span className="tabel-cel tabel-zorg" data-label={t.bestanden.zorgtraject}>
                    {doc.trajectLabel ?? '—'}
                  </span>
                  <span className="tabel-cel tabel-cel--acties" data-label={t.bestanden.actie}>
                    <Link
                      className={`tabel-cel__actie${beelden ? ' tabel-cel__actie--beelden' : ''}`}
                      to={doel}
                      onClick={() => markeerGezien(doc.id)}
                    >
                      {beelden ? t.bestanden.bekijkBeelden : t.bestanden.bekijken}
                      {beelden ? <Icon name="chevron-right" size={15} /> : null}
                    </Link>
                    {!beelden && doc.downloadbaar ? (
                      <button
                        type="button"
                        className="tabel-cel__actie"
                        disabled={downloadBezig === doc.id}
                        onClick={() => void download(doc)}
                      >
                        {t.bestanden.downloaden}
                      </button>
                    ) : null}
                  </span>
                </TabelRij>
              )
            })
          )}
        </div>
      </StatusWeergave>

      <UploadModal
        open={uploadOpen}
        onSluit={() => {
          setUploadOpen(false)
          if (startUpload) navigate('/bestanden', { replace: true })
        }}
        onKlaar={() => {
          setUploadOpen(false)
          toast.succes(t.meldingen.bestandOntvangen)
          void herlaad()
          if (startUpload) navigate('/bestanden', { replace: true })
        }}
      />
    </div>
  )
}
