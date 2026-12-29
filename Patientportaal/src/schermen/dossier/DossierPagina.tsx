import { useMemo, useState } from 'react'
import { Link } from 'react-router-dom'
import { krijgCrm } from '@/api'
import { useCrmQuery } from '@/app/useCrmQuery'
import { StatusWeergave } from '@/ontwerp/StatusWeergave'
import { KeuzeLijst } from '@/ontwerp/KeuzeLijst'
import { DatumKiezer } from '@/ontwerp/DatumKiezer'
import { FilterModal, useSmalleFilters } from '@/ontwerp/FilterModal'
import { Icon } from '@/ontwerp/Icon'
import { TabelRij } from '@/ontwerp/TabelRij'
import { useTaal } from '@/i18n/taalContext'
import type { TijdlijnItem } from '@/api/types'
import { formatDatumTijd } from '@/app/datums'

type DossierStatus = 'Actief' | 'Afgerond'

function csvCel(waarde: string): string {
  const veilig = /^[=+\-@]/.test(waarde) ? `'${waarde}` : waarde
  if (/[;"\n]/.test(veilig)) return `"${veilig.replace(/"/g, '""')}"`
  return veilig
}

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

function typeLabel(item: TijdlijnItem, t: ReturnType<typeof useTaal>['t']): string {
  if (item.type === 'afspraak') return t.dossier.typeAfspraak
  if (item.type === 'mri') return t.dossier.typeMri
  if (item.type === 'bericht') return t.dossier.typeBericht
  if (item.type === 'mijlpaal') return t.dossier.typeTraject
  if (item.type === 'document') return t.dossier.typeDocument
  return item.tag || item.type
}

function dossierStatus(item: TijdlijnItem, nu = Date.now()): DossierStatus {
  const tag = (item.tag ?? '').toLowerCase()
  if (tag === 'afgerond' || tag.includes('geannuleerd') || tag.includes('afgezegd')) return 'Afgerond'
  if (item.type === 'afspraak') {
    const start = new Date(item.wanneer).getTime()
    return Number.isFinite(start) && start >= nu ? 'Actief' : 'Afgerond'
  }
  if (item.type === 'mijlpaal') return tag === 'actief' ? 'Actief' : 'Afgerond'
  if (/^behandelingsovereenkomst$/i.test(item.titel.trim())) return 'Actief'
  if (tag.includes('gepland') || tag.includes('open') || tag === 'actief') return 'Actief'
  return 'Afgerond'
}

function actieLabel(item: TijdlijnItem, t: ReturnType<typeof useTaal>['t']): string {
  return item.type === 'document' || item.type === 'mri' ? t.dossier.bekijken : t.dossier.openen
}

function lokaleDag(waarde: string): string {
  const trim = waarde.trim()
  if (!trim) return ''
  const alleenDatum = /^(\d{4})-(\d{2})-(\d{2})$/.exec(trim)
  if (alleenDatum) return `${alleenDatum[1]}-${alleenDatum[2]}-${alleenDatum[3]}`
  const datum = new Date(trim)
  if (!Number.isFinite(datum.getTime())) return ''
  const maand = String(datum.getMonth() + 1).padStart(2, '0')
  const dag = String(datum.getDate()).padStart(2, '0')
  return `${datum.getFullYear()}-${maand}-${dag}`
}

function csvRegel(item: TijdlijnItem, typeVan: (item: TijdlijnItem) => string): string {
  return [
    csvCel(formatDatumTijd(item.wanneer)),
    csvCel(item.titel),
    csvCel(typeVan(item)),
    csvCel(item.trajectLabel ?? ''),
    csvCel(dossierStatus(item)),
  ].join(';')
}

function downloadCsv(blob: Blob) {
  const url = URL.createObjectURL(blob)
  const a = document.createElement('a')
  a.href = url
  a.download = 'mijn-dossier.csv'
  a.rel = 'noopener'
  document.body.appendChild(a)
  a.click()
  a.remove()
  window.setTimeout(() => URL.revokeObjectURL(url), 4000)
}

function wacht(ms: number) {
  return new Promise<void>((resolve) => {
    window.setTimeout(resolve, ms)
  })
}

export function DossierPagina() {
  const { t } = useTaal()
  const [typeKeuze, setTypeKeuze] = useState('')
  const [zorgKeuze, setZorgKeuze] = useState('')
  const [statusKeuze, setStatusKeuze] = useState('')
  const [vanKeuze, setVanKeuze] = useState('')
  const [totKeuze, setTotKeuze] = useState('')
  const [type, setType] = useState('')
  const [zorg, setZorg] = useState('')
  const [status, setStatus] = useState('')
  const [van, setVan] = useState('')
  const [tot, setTot] = useState('')
  const [filterOpen, setFilterOpen] = useState(false)
  const [inzageOpen, setInzageOpen] = useState(false)
  const [exportOpen, setExportOpen] = useState(false)
  const [exportPct, setExportPct] = useState(0)
  const [exportKlaar, setExportKlaar] = useState(false)
  const [exportFout, setExportFout] = useState(false)
  const [exportBlob, setExportBlob] = useState<Blob | null>(null)
  const smal = useSmalleFilters()
  const crm = krijgCrm()
  const { data, status: laadStatus, foutTekst, herlaad } = useCrmQuery(() => crm.haalDossier(), [])
  const inzage = useCrmQuery(
    () => (inzageOpen ? crm.haalDossier({ audit: true }) : Promise.resolve([])),
    [inzageOpen],
  )

  const zichtbaar = useMemo(() => (data ?? []).filter((item) => !item.isAudit), [data])

  const typeOpties = useMemo(
    () => [
      { value: '', label: t.dossier.alleTypen },
      ...uniekeWaarden(zichtbaar.map((item) => typeLabel(item, t))).map((label) => ({
        value: label,
        label,
      })),
    ],
    [zichtbaar, t],
  )

  const zorgOpties = useMemo(
    () => [
      { value: '', label: t.dossier.alleZorgtrajecten },
      ...uniekeWaarden(zichtbaar.map((item) => item.trajectLabel)).map((label) => ({
        value: label,
        label,
      })),
    ],
    [zichtbaar, t.dossier.alleZorgtrajecten],
  )

  const gefilterd = useMemo(() => {
    return zichtbaar.filter((item) => {
      if (type && typeLabel(item, t) !== type) return false
      if (zorg && (item.trajectLabel ?? '') !== zorg) return false
      if (status && dossierStatus(item) !== status) return false
      if (van || tot) {
        const dag = lokaleDag(item.wanneer)
        if (!dag) return false
        if (van && dag < van) return false
        if (tot && dag > tot) return false
      }
      return true
    })
  }, [zichtbaar, type, zorg, status, van, tot, t])

  const filtersActief = Boolean(type || zorg || status || van || tot)
  const filterAantal = [type, zorg, status, van, tot].filter(Boolean).length
  const auditRegels = (inzage.data ?? []).filter((item) => item.isAudit)

  function pasFiltersToe() {
    setType(typeKeuze)
    setZorg(zorgKeuze)
    setStatus(statusKeuze)
    setVan(vanKeuze)
    setTot(totKeuze)
    setFilterOpen(false)
  }

  function herstelKeuze() {
    setTypeKeuze(type)
    setZorgKeuze(zorg)
    setStatusKeuze(status)
    setVanKeuze(van)
    setTotKeuze(tot)
  }

  function openFilters() {
    herstelKeuze()
    setFilterOpen(true)
  }

  function sluitFilters() {
    herstelKeuze()
    setFilterOpen(false)
  }

  function wisFilters() {
    setTypeKeuze('')
    setZorgKeuze('')
    setStatusKeuze('')
    setVanKeuze('')
    setTotKeuze('')
    setType('')
    setZorg('')
    setStatus('')
    setVan('')
    setTot('')
    setFilterOpen(false)
  }

  async function startExport() {
    if (exportOpen && !exportKlaar && !exportFout) return
    const items = gefilterd
    setExportOpen(true)
    setExportPct(0)
    setExportKlaar(false)
    setExportFout(false)
    setExportBlob(null)
    try {
      const regels = ['Datum;Gebeurtenis;Type;Zorgtraject;Status']
      const totaal = Math.max(items.length, 1)
      for (let i = 0; i < items.length; i += 1) {
        regels.push(csvRegel(items[i]!, (item) => typeLabel(item, t)))
        setExportPct(Math.round(((i + 1) / totaal) * 90))
        await wacht(items.length > 12 ? 30 : 70)
      }
      const blob = new Blob([`\uFEFF${regels.join('\n')}`], { type: 'text/csv;charset=utf-8' })
      setExportBlob(blob)
      setExportPct(100)
      setExportKlaar(true)
      downloadCsv(blob)
    } catch {
      setExportFout(true)
    }
  }

  function sluitExport() {
    if (!exportKlaar && !exportFout) return
    setExportOpen(false)
  }

  const filterVelden = (
    <>
      <KeuzeLijst
        label={t.dossier.type}
        variant="filter"
        value={typeKeuze}
        onChange={setTypeKeuze}
        options={typeOpties}
      />
      <KeuzeLijst
        label={t.dossier.zorgtraject}
        variant="filter"
        value={zorgKeuze}
        onChange={setZorgKeuze}
        options={zorgOpties}
      />
      <div className="doc-filters__datums">
        <label className="doc-filters__datum">
          <span>{t.dossier.van}</span>
          <DatumKiezer
            id="dossier-van"
            value={vanKeuze}
            onChange={setVanKeuze}
            max={totKeuze || undefined}
          />
        </label>
        <label className="doc-filters__datum doc-filters__datum--tot">
          <span>{t.dossier.tot}</span>
          <DatumKiezer
            id="dossier-tot"
            value={totKeuze}
            onChange={setTotKeuze}
            min={vanKeuze || undefined}
          />
        </label>
      </div>
      <KeuzeLijst
        label={t.dossier.status}
        variant="filter"
        value={statusKeuze}
        onChange={setStatusKeuze}
        options={[
          { value: '', label: t.dossier.alleStatussen },
          { value: 'Actief', label: t.dossier.actief },
          { value: 'Afgerond', label: t.dossier.afgerond },
        ]}
      />
    </>
  )

  return (
    <div className="dossier-pagina">
      <div>
        <h1 className="pagina-titel pagina-titel--sm">{t.dossier.titel}</h1>
        <p className="pagina-lead pagina-lead--kort" style={{ marginBottom: 0 }}>
          {t.dossier.lead}
        </p>
      </div>

      {smal ? (
        <div className="doc-filters doc-filters--mobiel" data-m="filt">
          <button
            type="button"
            className="btn btn--primair btn--pill doc-filters__open"
            onClick={openFilters}
          >
            <Icon name="filter" size={16} />
            {t.dossier.filter}
            {filterAantal > 0 ? <span className="doc-filters__tel">{filterAantal}</span> : null}
          </button>
        </div>
      ) : (
        <div className="doc-filters" data-m="filt">
          {filterVelden}
          <button
            type="button"
            className="btn btn--primair btn--pill dossier-pagina__filter"
            onClick={pasFiltersToe}
          >
            {t.dossier.filter}
          </button>
        </div>
      )}

      <FilterModal
        open={smal && filterOpen}
        titel={t.dossier.filtersTitel}
        sluitenLabel={t.dossier.filtersSluiten}
        wissenLabel={t.dossier.filtersWissen}
        toepassenLabel={t.dossier.filtersToepassen}
        onSluit={sluitFilters}
        onWissen={wisFilters}
        onToepassen={pasFiltersToe}
      >
        {filterVelden}
      </FilterModal>

      <StatusWeergave
        status={laadStatus}
        foutTekst={foutTekst}
        leegTekst={t.dossier.leeg}
        onOpnieuw={() => void herlaad()}
      >
        <div className="dossier-pagina__lijst">
          {filtersActief ? (
            <div className="dossier-pagina__filterstand">
              <span>
                {gefilterd.length === 1 ? t.dossier.tellingEen : t.dossier.tellingMeer(gefilterd.length)}
              </span>
              <button type="button" onClick={wisFilters}>
                {t.dossier.filtersWissen}
              </button>
            </div>
          ) : null}
          <div className="tabel-wrap tabel--dossier">
            <div className="tabel-kop" data-m="thead">
              <span>{t.dossier.datum}</span>
              <span>{t.dossier.gebeurtenis}</span>
              <span>{t.dossier.type}</span>
              <span>{t.dossier.zorgtraject}</span>
              <span>{t.dossier.status}</span>
              <span>{t.dossier.actie}</span>
            </div>
            {gefilterd.length === 0 ? (
              <div className="tabel-leeg" role="status">
                <p>{filtersActief ? t.dossier.geenResultaat : t.dossier.leeg}</p>
                {filtersActief ? (
                  <button type="button" className="tabel-leeg__wissen" onClick={wisFilters}>
                    {t.dossier.allesWeergeven}
                  </button>
                ) : null}
              </div>
            ) : (
              gefilterd.map((item) => {
                const datumLabel = formatDatumTijd(item.wanneer)
                const rijStatus = dossierStatus(item)
                const titel = item.objectPad ? (
                  <Link className="tabel-titel-link" to={item.objectPad}>
                    {item.titel}
                  </Link>
                ) : (
                  <span className="rij-lijst__titel rij-lijst__titel--sm">{item.titel}</span>
                )

                return (
                  <TabelRij key={item.id} primair={titel} hint={datumLabel}>
                    <span className="tabel-cel tabel-cel--hint-dup tabel-datum" data-label={t.dossier.datum}>
                      {datumLabel}
                    </span>
                    <span className="tabel-cel tabel-cel--primair-dup">{titel}</span>
                    <span className="tabel-cel tabel-type" data-label={t.dossier.type}>
                      {typeLabel(item, t)}
                    </span>
                    <span className="tabel-cel tabel-zorg" data-label={t.dossier.zorgtraject}>
                      {item.trajectLabel ?? '—'}
                    </span>
                    <span className="tabel-cel" data-label={t.dossier.status}>
                      <span
                        className={`dossier-status${rijStatus === 'Actief' ? ' is-actief' : ' is-afgerond'}`}
                      >
                        {rijStatus === 'Actief' ? t.dossier.actief : t.dossier.afgerond}
                      </span>
                    </span>
                    <span className="tabel-cel tabel-cel--acties" data-label={t.dossier.actie}>
                      {item.objectPad ? (
                        <Link className="tabel-cel__actie tabel-cel__actie--beelden" to={item.objectPad}>
                          {actieLabel(item, t)}
                          <Icon name="chevron-right" size={15} />
                        </Link>
                      ) : (
                        '—'
                      )}
                    </span>
                  </TabelRij>
                )
              })
            )}
          </div>
          {gefilterd.length > 0 ? (
            <button
              type="button"
              className="dossier-pagina__export"
              onClick={() => void startExport()}
            >
              {t.dossier.exporteren}
            </button>
          ) : null}
        </div>
      </StatusWeergave>

      <div className="dossier-inzage">
        <div className="dossier-inzage__kop">
          <strong>{t.dossier.inzageTitel}</strong>
          <span>{t.dossier.inzageLead}</span>
          <button
            type="button"
            className="btn btn--pill btn--sm dossier-inzage__knop"
            aria-expanded={inzageOpen}
            onClick={() => setInzageOpen((open) => !open)}
          >
            {t.dossier.bekijken}
          </button>
        </div>
        {inzageOpen ? (
          <div className="dossier-inzage__paneel">
            {inzage.status === 'laden' ? null : auditRegels.length === 0 ? (
              <p>{t.dossier.inzageLeeg}</p>
            ) : (
              auditRegels.map((regel) => (
                <div key={regel.id} className="dossier-inzage__rij">
                  <span>{formatDatumTijd(regel.wanneer)}</span>
                  <strong>{regel.titel}</strong>
                  <span>{regel.sub ?? '—'}</span>
                </div>
              ))
            )}
          </div>
        ) : null}
      </div>

      {exportOpen ? (
        <div className="export-modal-overlay" role="presentation" onClick={sluitExport}>
          <div
            className="export-modal"
            role="dialog"
            aria-modal="true"
            aria-labelledby="dossier-export-titel"
            onClick={(e) => e.stopPropagation()}
          >
            <h2 id="dossier-export-titel">{t.dossier.exporteren}</h2>
            <p className="export-modal__status">
              {exportFout ? t.dossier.exportMislukt : exportKlaar ? t.dossier.exportKlaar : t.dossier.exportBezig}
            </p>
            <div
              className="export-modal__balk"
              role="progressbar"
              aria-valuemin={0}
              aria-valuemax={100}
              aria-valuenow={exportPct}
            >
              <span style={{ width: `${exportPct}%` }} />
            </div>
            <p className="export-modal__pct">{exportPct}%</p>
            <div className="export-modal__acties">
              {exportKlaar && exportBlob ? (
                <button
                  type="button"
                  className="btn btn--primair btn--pill"
                  onClick={() => downloadCsv(exportBlob)}
                >
                  {t.dossier.exportDownload}
                </button>
              ) : null}
              <button
                type="button"
                className="btn btn--secundair btn--pill"
                onClick={sluitExport}
                disabled={!exportKlaar && !exportFout}
              >
                {t.dossier.exportSluiten}
              </button>
            </div>
          </div>
        </div>
      ) : null}
    </div>
  )
}
