import { useEffect, useMemo, useState } from 'react'
import { Link } from 'react-router-dom'
import { krijgCrm } from '@/api'
import { useCrmQuery } from '@/app/useCrmQuery'
import { StatusWeergave } from '@/ontwerp/StatusWeergave'
import { Icon } from '@/ontwerp/Icon'
import { useTaal } from '@/i18n/taalContext'
import type { Zorgtraject } from '@/api/types'
import { formatDatumTijd, formatTijd } from '@/app/datums'

function MerkMini({ merk }: { merk?: 'privatescan' | 'herniapoli' }) {
  if (merk === 'herniapoli') {
    return (
      <img src="/merken/herniapoli-logo.svg" alt="Herniapoli" className="merk-mini merk-mini--hp" />
    )
  }
  if (merk === 'privatescan') {
    return (
      <img src="/merken/privatescan-logo.png" alt="Privatescan" className="merk-mini merk-mini--ps" />
    )
  }
  return null
}

function trajectAfspraak(z: Zorgtraject) {
  const lijst = [...(z.afspraken ?? [])].sort((a, b) => a.start.localeCompare(b.start))
  const nu = Date.now()
  return lijst.find((a) => new Date(a.start).getTime() >= nu) ?? lijst[lijst.length - 1]
}

function TrajectKaart({ z }: { z: Zorgtraject }) {
  const openActies = z.acties?.length ?? 0
  const afspraak = trajectAfspraak(z)
  const datumBron = afspraak?.start ?? z.afgerondOp
  const tijd = afspraak ? formatTijd(afspraak.start) : ''
  const locatie = afspraak?.locatie
  return (
    <Link
      to={`/zorg/${z.id}`}
      className={`traject-kaart${z.actief ? '' : ' traject-kaart--klaar'}`}
      style={{ padding: 28, gap: 18 }}
    >
      <div className="traject-kaart__top">
        <MerkMini merk={z.merk} />
        <span className="traject-kaart__pijl">
          <Icon name="arrow-right" size={15} />
        </span>
      </div>
      <strong className="traject-kaart__titel">
        {z.titel}
      </strong>
      <div className="traject-kaart__chips">
        {datumBron ? (
          <span className="traject-kaart__chip">
            <Icon name="calendar" size={15} />
            {formatDatumTijd(datumBron).split(' ')[0]}
          </span>
        ) : null}
        {tijd ? (
          <span className="traject-kaart__chip">
            <Icon name="clock" size={15} />
            {tijd}
          </span>
        ) : null}
        {locatie ? (
          <span className="traject-kaart__chip">
            <Icon name="map-pin" size={15} />
            {locatie}
          </span>
        ) : null}
      </div>
      <span className="traject-kaart__footer">
        <span className="traject-kaart__status">
          <span className="traject-kaart__status-stip" />
          {z.actief ? z.faseNu : 'Afgerond'}
        </span>
        {openActies > 0 ? (
          <span className="traject-kaart__acties">
            {openActies} {openActies === 1 ? 'actie' : 'acties'}
          </span>
        ) : null}
      </span>
    </Link>
  )
}

export function ZorgPagina() {
  const { t } = useTaal()
  const [filter, setFilter] = useState<'open' | 'afgerond'>('open')
  const [filterHandmatig, setFilterHandmatig] = useState(false)
  const crm = krijgCrm()
  const { data, status, foutTekst } = useCrmQuery(() => crm.haalTrajecten(), [])
  const actief = useMemo(() => (data ?? []).filter((t) => t.actief), [data])
  const afgerond = useMemo(() => (data ?? []).filter((t) => !t.actief), [data])
  const lijst = filter === 'open' ? actief : afgerond
  const geladen = status === 'klaar' || status === 'leeg'

  useEffect(() => {
    if (filterHandmatig) return
    if (!geladen) return
    if (actief.length === 0 && afgerond.length > 0) setFilter('afgerond')
  }, [filterHandmatig, geladen, actief.length, afgerond.length])

  return (
    <div className="pagina-kolom pagina-kolom--middel pagina-stapel">
      <div className="pagina-kop">
        <h1 className="pagina-titel pagina-titel--sm">{t.nav.zorg}</h1>
        <p className="pagina-lead">{t.zorg.lead}</p>
      </div>

      <section className="pagina-sectie">
      <div className="seg-filter" role="tablist" aria-label="Filter zorgtrajecten">
        <button
          type="button"
          role="tab"
          aria-selected={filter === 'open'}
          className={`seg-filter__tab${filter === 'open' ? ' is-actief' : ''}`}
          onClick={() => {
            setFilterHandmatig(true)
            setFilter('open')
          }}
        >
          Open
          <span className="seg-filter__count">{geladen ? actief.length : '–'}</span>
        </button>
        <button
          type="button"
          role="tab"
          aria-selected={filter === 'afgerond'}
          className={`seg-filter__tab${filter === 'afgerond' ? ' is-actief' : ''}`}
          onClick={() => {
            setFilterHandmatig(true)
            setFilter('afgerond')
          }}
        >
          Afgerond
          <span className="seg-filter__count">{geladen ? afgerond.length : '–'}</span>
        </button>
      </div>

      <StatusWeergave
        status={status === 'klaar' && lijst.length === 0 ? 'leeg' : status}
        foutTekst={foutTekst}
        leegTekst={
          filter === 'open'
            ? afgerond.length > 0
              ? 'Geen open zorgtrajecten. Afgeronde trajecten staan onder Afgerond.'
              : 'Geen open zorgtrajecten.'
            : 'Nog geen afgeronde trajecten.'
        }
      >
        {lijst.length === 0 ? (
          <div className="panel leegstaat">
            {filter === 'open'
              ? 'Geen open zorgtrajecten.'
              : 'Nog geen afgeronde trajecten.'}
          </div>
        ) : (
          <div className="traject-grid">
            {lijst.map((t) => (
              <TrajectKaart key={t.id} z={t} />
            ))}
          </div>
        )}
      </StatusWeergave>
      </section>
    </div>
  )
}
