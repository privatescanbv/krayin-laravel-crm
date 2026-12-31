import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { krijgCrm } from '@/api'
import { useCrmQuery } from '@/app/useCrmQuery'
import { formatDatumTijd } from '@/app/datums'
import { useTaal } from '@/i18n/taalContext'
import { Icon } from '@/ontwerp/Icon'
import { StatusWeergave } from '@/ontwerp/StatusWeergave'
import { leesDossierKeuze } from '@/api/dossierKeuze'
import { GEEN_TOEGANG_MELDING } from '@/beveiliging/fouten'
import { useThema } from '@/ontwerp/ThemaProvider'
import './betaling.css'

const BEL_NUMMERS = {
  privatescan: { label: 'Privatescan', nummer: '074 - 255 26 80' },
  herniapoli: { label: 'Herniapoli', nummer: '074 - 8200 100' },
} as const

type Methode = 'ideal' | 'kaart'

export function BetalingPagina() {
  const { id = '' } = useParams()
  const crm = krijgCrm()
  const { t } = useTaal()
  const { setMerk } = useThema()
  const { data, status, foutTekst } = useCrmQuery(() => crm.haalBetaling(id), [id])
  const [methode, setMethode] = useState<Methode | null>(null)
  const [fout, setFout] = useState('')

  useEffect(() => {
    if (data?.merk) setMerk(data.merk)
  }, [data?.merk, setMerk])

  const keuze = leesDossierKeuze()
  if (keuze?.soort === 'gemachtigde' && !keuze.scopes.includes('financial')) {
    return <StatusWeergave status="fout" foutTekst={GEEN_TOEGANG_MELDING} />
  }

  if (status !== 'klaar' || !data) {
    return <StatusWeergave status={status} foutTekst={foutTekst} />
  }

  const bel = BEL_NUMMERS[data.merk]
  const bedrag = data.bedragTekst ?? t.zorg.betalingBedragVolgt
  const deadline = data.deadline ? formatDatumTijd(data.deadline) : t.zorg.betalingGeenDeadline

  if (data.betaald) {
    return (
      <div className="betaling-pagina">
        <p>
          <Link className="terug-link" to={`/zorg/${id}`}>
            <Icon name="chevron-left" size={15} />
            {t.zorg.terugNaarTraject}
          </Link>
        </p>
        <div className="betaling-klaar">
          <span className="betaling-klaar__icoon">
            <Icon name="check" size={26} />
          </span>
          <h1>{t.zorg.betalingOntvangen}</h1>
          <p>{t.zorg.betalingOntvangenTekst}</p>
          <div className="betaling-klaar__acties">
            <Link className="btn btn--secundair btn--pill" to="/bestanden">
              {t.zorg.betalingNaarBestanden}
            </Link>
            <Link className="btn btn--primair btn--pill" to="/">
              {t.zorg.betalingNaarOverzicht}
            </Link>
          </div>
        </div>
      </div>
    )
  }

  function betaal() {
    if (!methode) {
      setFout(t.zorg.betalingMethodeNodig)
      return
    }
    setFout(t.zorg.betalingNietBeschikbaar(bel.label, bel.nummer))
  }

  return (
    <div className="betaling-pagina">
      <p>
        <Link className="terug-link" to={`/zorg/${id}`}>
          <Icon name="chevron-left" size={15} />
          {t.zorg.terugNaarTraject}
        </Link>
      </p>
      <div>
        <h1 className="pagina-titel pagina-titel--sm">{t.zorg.betalingTitel}</h1>
        <p className="pagina-lead">{t.zorg.betalingIntro}</p>
      </div>

      {(data.documenten ?? []).length > 0 ? (
        <ul className="lijst-kaarten">
          {(data.documenten ?? []).map((doc) => (
            <li key={doc.id}>
              <Link to={`/bestanden/${doc.id}`}>{doc.titel}</Link>
            </li>
          ))}
        </ul>
      ) : null}

      <div className="betaling-box">
        <div>
          <p className="betaling-box__label">{t.zorg.betalingOpenstaand}</p>
          <p className="betaling-box__bedrag">{bedrag}</p>
        </div>
        <div className="betaling-box__rechts">
          <p className="betaling-box__label">{t.zorg.betalingDeadline}</p>
          <p className="betaling-box__datum">{deadline}</p>
        </div>
      </div>

      {data.regels.length > 0 ? (
        <div className="betaling-kaart">
          <h2>{t.zorg.betalingRegels}</h2>
          <div className="betaling-regels">
            {data.regels.map((regel) => (
              <div className="betaling-regel" key={regel.label}>
                <span>{regel.label}</span>
              </div>
            ))}
            <div className="betaling-totaal">
              <span>{t.zorg.betalingTotaal}</span>
              <span>{bedrag}</span>
            </div>
          </div>
        </div>
      ) : null}

      <div className="betaling-kaart">
        <h2>{t.zorg.betalingMethode}</h2>
        <div className="betaling-methoden" role="radiogroup" aria-label={t.zorg.betalingMethode}>
          <button
            type="button"
            className={`betaling-methode${methode === 'ideal' ? ' is-gekozen' : ''}`}
            role="radio"
            aria-checked={methode === 'ideal'}
            onClick={() => {
              setMethode('ideal')
              setFout('')
            }}
          >
            <span className="betaling-methode__ring" aria-hidden="true">
              <span className="betaling-methode__stip" />
            </span>
            <span className="betaling-methode__naam">{t.zorg.betalingIdeal}</span>
            <span className="betaling-methode__noot">{t.zorg.betalingIdealNoot}</span>
          </button>
          <button
            type="button"
            className={`betaling-methode${methode === 'kaart' ? ' is-gekozen' : ''}`}
            role="radio"
            aria-checked={methode === 'kaart'}
            onClick={() => {
              setMethode('kaart')
              setFout('')
            }}
          >
            <span className="betaling-methode__ring" aria-hidden="true">
              <span className="betaling-methode__stip" />
            </span>
            <span className="betaling-methode__naam">{t.zorg.betalingKaart}</span>
            <span className="betaling-methode__noot">{t.zorg.betalingKaartNoot}</span>
          </button>
        </div>
        <div className="betaling-actie">
          <span className="betaling-actie__hint">{t.zorg.betalingHint}</span>
          <button type="button" className="btn btn--primair btn--pill" onClick={betaal}>
            {t.zorg.betalingKnop}
          </button>
        </div>
        {fout ? <p className="betaling-fout">{fout}</p> : null}
      </div>
    </div>
  )
}
