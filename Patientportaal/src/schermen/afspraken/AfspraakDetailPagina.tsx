import { useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { krijgCrm } from '@/api'
import { useCrmQuery } from '@/app/useCrmQuery'
import {
  downloadTekstbestand,
  formatDatumTijd,
  formatTijd,
  maakIcs,
} from '@/app/datums'
import { StatusWeergave } from '@/ontwerp/StatusWeergave'
import { Icon } from '@/ontwerp/Icon'
import { EVIDIA_BOCHUM, LocatieModal } from '@/ontwerp/LocatieModal'
import { useTaal } from '@/i18n/taalContext'
import { ApiFout } from '@/api/httpClient'

export function AfspraakDetailPagina() {
  const { t } = useTaal()
  const { id = '' } = useParams()
  const crm = krijgCrm()
  const { data, status, foutTekst } = useCrmQuery(() => crm.haalAfspraak(id), [id])
  const [locatieOpen, setLocatieOpen] = useState(false)
  const [verzoekType, setVerzoekType] = useState<'change' | 'cancel'>('change')
  const [toelichting, setToelichting] = useState('')
  const [verzoekBezig, setVerzoekBezig] = useState(false)
  const [verzoekFout, setVerzoekFout] = useState('')
  const [verzoekKlaar, setVerzoekKlaar] = useState(false)

  if (status !== 'klaar' || !data) {
    return <StatusWeergave status={status} foutTekst={foutTekst} />
  }

  const telefoon = data.telefoon ?? '+31 88 000 0000'
  const isEvidia = data.locatie.toLowerCase().includes('evidia')
  const toekomstig = new Date(data.start).getTime() >= Date.now()

  async function verstuurVerzoek() {
    if (!toelichting.trim()) {
      setVerzoekFout(t.afspraken.verzoekToelichtingNodig)
      return
    }
    setVerzoekBezig(true)
    setVerzoekFout('')
    try {
      await crm.vraagAfspraakVerzoek(id, { type: verzoekType, reason: toelichting })
      setVerzoekKlaar(true)
    } catch (fout) {
      setVerzoekFout(fout instanceof ApiFout ? fout.message : t.afspraken.verzoekMislukt)
    } finally {
      setVerzoekBezig(false)
    }
  }

  return (
    <div className="pagina-kolom pagina-kolom--middel pagina-stapel--32">
      <Link className="terug-link" to="/afspraken">
        <Icon name="chevron-left" size={15} />
        {t.afspraken.terug}
      </Link>

      <div className="pagina-kop afspraak-kop">
        {data.merk === 'herniapoli' ? (
          <img src="/merken/herniapoli-logo.svg" alt="Herniapoli" height={16} />
        ) : data.merk === 'privatescan' ? (
          <img src="/merken/privatescan-logo.png" alt="Privatescan" height={13} />
        ) : null}
        <div className="afspraak-kop__rij">
          <h1 className="pagina-titel pagina-titel--sm">{data.titel}</h1>
          <span className="form-flow__status afspraak-kop__status">{data.status}</span>
        </div>
      </div>

      <div className="detail-split">
        <section className="detail-split__main">
          <h2 className="sectie-titel sectie-titel--panel">Over deze afspraak</h2>

          <div className="kv" data-m="kv">
            <span className="kv__label">Datum</span>
            <span className="kv__waarde">{formatDatumTijd(data.start).split(' ')[0]}</span>
          </div>
          <div className="kv" data-m="kv">
            <span className="kv__label">Tijd</span>
            <span className="kv__waarde">
              {formatTijd(data.start) || 'Tijd volgt'}
            </span>
          </div>
          <div className="kv" data-m="kv">
            <span className="kv__label">Locatie</span>
            <span className="kv__waarde">{data.locatie}</span>
          </div>
          {data.trajectLabel ? (
            <div className="kv" data-m="kv">
              <span className="kv__label">Traject</span>
              <span className="kv__waarde">
                <Link to={`/zorg/${data.trajectId}`}>{data.trajectLabel}</Link>
              </span>
            </div>
          ) : null}
          {data.onderdelen && data.onderdelen.length > 0 ? (
            <div className="kv" data-m="kv">
              <span className="kv__label">Onderzoek</span>
              <span className="kv__waarde">
                {data.onderdelen.length === 1 ? (
                  data.onderdelen[0]
                ) : (
                  <ul style={{ margin: 0, paddingLeft: 18 }}>
                    {data.onderdelen.map((item) => (
                      <li key={item}>{item}</li>
                    ))}
                  </ul>
                )}
              </span>
            </div>
          ) : null}

          {data.voorbereiding && data.voorbereiding.length > 0 ? (
            <>
              <div className="kv" data-m="kv">
                <span className="kv__label">Voorbereiding</span>
                <span className="kv__waarde">
                  <ul style={{ margin: 0, paddingLeft: 18 }}>
                    {data.voorbereiding.map((item) => (
                      <li key={item}>{item}</li>
                    ))}
                  </ul>
                </span>
              </div>
            </>
          ) : null}

          <div className="u-gap-acties" style={{ marginTop: 20 }}>
            <button
              type="button"
              className="btn btn--primair btn--pill btn--sm"
              onClick={() =>
                downloadTekstbestand(
                  `afspraak-${data.id}.ics`,
                  maakIcs(data),
                  'text/calendar;charset=utf-8',
                )
              }
            >
              <Icon name="calendar" size={15} />
              {t.afspraken.agenda}
            </button>
            {data.trajectId ? (
              <Link className="btn btn--ghost btn--pill btn--sm" to={`/zorg/${data.trajectId}`}>
                Naar zorgtraject
              </Link>
            ) : null}
            {data.bevestigingId ? (
              <Link className="btn btn--ghost btn--pill btn--sm" to={`/bestanden/${data.bevestigingId}`}>
                {t.afspraken.bevestiging}
              </Link>
            ) : null}
          </div>

          {toekomstig ? (
            <section className="form-kaart" style={{ marginTop: 24 }}>
              <h2 className="sectie-titel sectie-titel--panel">{t.afspraken.verzoekTitel}</h2>
              <p className="pagina-lead pagina-lead--kort">{t.afspraken.verzoekLead}</p>
              {verzoekKlaar ? (
                <p className="pagina-noot" role="status">
                  {t.afspraken.verzoekVerstuurd}
                </p>
              ) : (
                <>
                  <div className="u-gap-acties" style={{ marginBottom: 12 }}>
                    <button
                      type="button"
                      className={`btn btn--pill btn--sm${verzoekType === 'change' ? ' btn--primair' : ' btn--ghost'}`}
                      onClick={() => setVerzoekType('change')}
                    >
                      {t.afspraken.verzoekWijzigen}
                    </button>
                    <button
                      type="button"
                      className={`btn btn--pill btn--sm${verzoekType === 'cancel' ? ' btn--primair' : ' btn--ghost'}`}
                      onClick={() => setVerzoekType('cancel')}
                    >
                      {t.afspraken.verzoekAnnuleren}
                    </button>
                  </div>
                  <div className="veld">
                    <label htmlFor="afspraak-toelichting">{t.afspraken.verzoekToelichting}</label>
                    <textarea
                      id="afspraak-toelichting"
                      rows={4}
                      value={toelichting}
                      placeholder={t.afspraken.verzoekToelichtingHint}
                      onChange={(e) => setToelichting(e.target.value)}
                    />
                  </div>
                  {verzoekFout ? <p className="veld__fout">{verzoekFout}</p> : null}
                  <button
                    type="button"
                    className="btn btn--primair btn--pill btn--sm"
                    disabled={verzoekBezig}
                    onClick={() => void verstuurVerzoek()}
                  >
                    {t.afspraken.verzoekVersturen}
                  </button>
                </>
              )}
            </section>
          ) : null}
        </section>

        <aside className="detail-split__aside">
          <h2 className="sectie-titel sectie-titel--panel" style={{ margin: 0 }}>
            Route &amp; contact
          </h2>
          <div>
            <h3 style={{ margin: '0 0 6px', fontSize: 16, fontWeight: 500 }}>Routebeschrijving</h3>
            <p style={{ margin: 0, fontSize: 15, color: '#465068', lineHeight: 1.55 }}>
              {data.route ?? 'Routebeschrijving volgt via je bevestiging.'}
            </p>
            {data.registratieNote ? (
              <p style={{ margin: '12px 0 0', fontSize: 15, color: '#465068', lineHeight: 1.55 }}>
                {data.registratieNote}
              </p>
            ) : null}
          </div>
          {isEvidia ? (
            <button
              type="button"
              className="btn btn--ghost btn--pill btn--sm"
              onClick={() => setLocatieOpen(true)}
            >
              <Icon name="map-pin" size={15} />
              Kaart &amp; route
            </button>
          ) : (
            <a
              className="btn btn--ghost btn--pill btn--sm"
              href={`https://www.openstreetmap.org/search?query=${encodeURIComponent(data.locatie)}`}
              target="_blank"
              rel="noreferrer"
            >
              <Icon name="map-pin" size={15} />
              Open route
            </a>
          )}
          <div className="bel-blok">
            <a
              className="bel-blok__icoon"
              href={`tel:${telefoon.replace(/\s/g, '')}`}
              aria-label="Bellen"
            >
              <Icon name="phone" size={18} />
            </a>
            <div>
              <a className="bel-blok__nr" href={`tel:${telefoon.replace(/\s/g, '')}`}>
                {telefoon}
              </a>
              <div className="bel-blok__meta">Werkdagen 08:00–17:00</div>
            </div>
          </div>
        </aside>
      </div>

      {isEvidia ? (
        <LocatieModal
          open={locatieOpen}
          locatie={EVIDIA_BOCHUM}
          onSluit={() => setLocatieOpen(false)}
        />
      ) : null}
    </div>
  )
}
