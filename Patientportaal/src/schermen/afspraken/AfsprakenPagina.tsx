import { useEffect, useMemo, useState } from 'react'
import { Link } from 'react-router-dom'
import { krijgCrm } from '@/api'
import { useCrmQuery } from '@/app/useCrmQuery'
import { formatDatumTijd, formatTijd } from '@/app/datums'
import { StatusWeergave } from '@/ontwerp/StatusWeergave'
import { Icon } from '@/ontwerp/Icon'
import { useTaal } from '@/i18n/taalContext'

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

function isToekomstigeAfspraak(start: string, nu = Date.now()): boolean {
  const t = new Date(start).getTime()
  // Zonder geldige starttijd niet laten verdwijnen: toon bij toekomstig.
  return Number.isFinite(t) ? t >= nu : true
}

function alleenDatum(start: string): string {
  return formatDatumTijd(start).split(' ')[0] ?? ''
}

export function AfsprakenPagina() {
  const { t } = useTaal()
  const [filter, setFilter] = useState<'aankomend' | 'eerder'>('aankomend')
  const [filterHandmatig, setFilterHandmatig] = useState(false)
  const crm = krijgCrm()
  // Eén lijst ophalen en lokaal splitsen: CRM future/past + twee parallelle calls
  // lieten tellers op 0 staan terwijl de afspraak onder Eerder hoorde.
  const { data, status, foutTekst } = useCrmQuery(() => crm.haalAfspraken('alle'), [])

  const { aankomend, eerder } = useMemo(() => {
    const items = data ?? []
    const nu = Date.now()
    return {
      aankomend: items.filter((a) => isToekomstigeAfspraak(a.start, nu)),
      eerder: items
        .filter((a) => !isToekomstigeAfspraak(a.start, nu))
        .sort((a, b) => b.start.localeCompare(a.start)),
    }
  }, [data])

  useEffect(() => {
    if (filterHandmatig) return
    if (status !== 'klaar' && status !== 'leeg') return
    if (aankomend.length === 0 && eerder.length > 0) setFilter('eerder')
  }, [filterHandmatig, status, aankomend.length, eerder.length])

  const counts = {
    aankomend: aankomend.length,
    eerder: eerder.length,
  }
  const geladen = status === 'klaar' || status === 'leeg'
  const zichtbaar = filter === 'aankomend' ? aankomend : eerder

  return (
    <div className="pagina-kolom pagina-kolom--smal pagina-stapel">
      <div className="pagina-kop">
        <h1 className="pagina-titel pagina-titel--sm">{t.afspraken.titel}</h1>
        <p className="pagina-lead">{t.afspraken.lead}</p>
      </div>

      <section className="pagina-sectie">
        <div className="seg-filter" role="tablist" aria-label="Filter afspraken">
          <button
            type="button"
            role="tab"
            aria-selected={filter === 'aankomend'}
            className={`seg-filter__tab${filter === 'aankomend' ? ' is-actief' : ''}`}
            onClick={() => {
              setFilterHandmatig(true)
              setFilter('aankomend')
            }}
          >
            {t.afspraken.aankomend}
            <span className="seg-filter__count">{geladen ? counts.aankomend : '–'}</span>
          </button>
          <button
            type="button"
            role="tab"
            aria-selected={filter === 'eerder'}
            className={`seg-filter__tab${filter === 'eerder' ? ' is-actief' : ''}`}
            onClick={() => {
              setFilterHandmatig(true)
              setFilter('eerder')
            }}
          >
            {t.afspraken.eerder}
            <span className="seg-filter__count">{geladen ? counts.eerder : '–'}</span>
          </button>
        </div>

        <StatusWeergave
          status={status === 'klaar' && zichtbaar.length === 0 ? 'leeg' : status}
          foutTekst={foutTekst}
          leegTekst={filter === 'aankomend' ? t.afspraken.leeg : t.afspraken.leegEerder}
        >
          <ul className="tl">
            {zichtbaar.map((a, i, arr) => {
              const past = filter === 'eerder'
              const tijd = formatTijd(a.start)
              return (
                <li key={a.id} className="tl__item">
                  <div className="tl__rail" aria-hidden>
                    {past ? (
                      <span className="tl__dot tl__dot--past">
                        <Icon name="check" size={13} />
                      </span>
                    ) : (
                      <span className="tl__dot" />
                    )}
                    {i < arr.length - 1 ? <span className="tl__line" /> : null}
                  </div>
                  <Link
                    to={`/afspraken/${a.id}`}
                    className={`tl__card${past ? ' tl__card--past' : ''}`}
                  >
                    <div className="tl__card-boven">
                      <div className="tl__card-kop">
                        <span className="tl__card-merk">
                          <MerkMini merk={a.merk} />
                        </span>
                        <h2 className="tl__card-titel">
                          {a.titel}
                        </h2>
                        {a.onderdelen && a.onderdelen.length > 1 ? (
                          <p className="tl__card-onderdelen">{a.onderdelen.join(' · ')}</p>
                        ) : null}
                      </div>
                      {past ? (
                        <span className="tl__card-status">
                          {!a.status || /^gepland$/i.test(a.status) ? 'Afgerond' : a.status}
                        </span>
                      ) : a.status && !/^gepland$/i.test(a.status) ? (
                        <span className="rij-lijst__chip">{a.status}</span>
                      ) : null}
                    </div>
                    <div className="tl__card-meta">
                      <span>
                        <Icon name="calendar" size={16} />
                        {alleenDatum(a.start)}
                      </span>
                      {tijd ? (
                        <span>
                          <Icon name="clock" size={16} />
                          {tijd}
                        </span>
                      ) : null}
                      <span>
                        <Icon name="map-pin" size={16} />
                        {a.locatie}
                      </span>
                    </div>
                    <div className="tl__card-voet">
                      <span className="tl__card-link">{t.afspraken.bekijk}</span>
                      <span className="tl__card-pijl">
                        <Icon name="arrow-right" size={15} />
                      </span>
                    </div>
                  </Link>
                </li>
              )
            })}
          </ul>
        </StatusWeergave>
      </section>

      <p className="pagina-noot">{t.afspraken.wijzigen}</p>
    </div>
  )
}
