import { useEffect, useMemo, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { krijgCrm } from '@/api'
import { useCrmQuery } from '@/app/useCrmQuery'
import { StatusWeergave } from '@/ontwerp/StatusWeergave'
import { ApiFout } from '@/api/httpClient'
import { useToast } from '@/ontwerp/Toast'
import type { Vraag } from '@/api/types'
import { valideerVraag, valideerVragen } from '@/vragenlijsten/gvlValidatie'
import { DatumKiezer } from '@/ontwerp/DatumKiezer'
import { jarenTerugIso } from '@/ontwerp/datumKalender'
import { useTaal } from '@/i18n/taalContext'
import { vertaalBekendeMelding } from '@/i18n/vertaalMelding'
import { HandtekeningPad } from '@/ontwerp/HandtekeningPad'
import { isGetekendeHandtekening } from '@/vragenlijsten/handtekening'
import { formatDatumTijd } from '@/app/datums'
import { vorigeVragenlijstStap } from '@/vragenlijsten/stapNavigatie'

function PapierenVliegtuig() {
  return (
    <svg viewBox="0 0 32 32" width="28" height="28" aria-hidden="true">
      <path
        d="M3 15.2 29 4.4 18.6 28.2l-4.1-9.3L3 15.2Z"
        fill="#22376c"
      />
      <path d="M14.5 18.9 29 4.4" fill="none" stroke="#f6f4ee" strokeWidth="1.4" />
      <path d="M14.5 18.9 18.6 28.2" fill="none" stroke="#8ea0c4" strokeWidth="1.2" />
    </svg>
  )
}

const VLIEGTUIG_MS = 1700

export function VragenlijstInvullen() {
  const { t } = useTaal()
  const { id = '' } = useParams()
  const crm = krijgCrm()
  const navigate = useNavigate()
  const toast = useToast()
  const { data, status, foutTekst } = useCrmQuery(() => crm.haalVragenlijst(id), [id])
  const [stapIndex, setStapIndex] = useState(0)
  const [antwoorden, setAntwoorden] = useState<Record<string, string>>({})
  const [handtekening, setHandtekening] = useState('')
  const [akkoord, setAkkoord] = useState(false)
  const [fase, setFase] = useState<'vragen' | 'tekenen'>('vragen')
  const [fout, setFout] = useState('')
  const [veldFouten, setVeldFouten] = useState<Record<string, string>>({})
  const [alarm, setAlarm] = useState(false)
  const [verzonden, setVerzonden] = useState(false)
  const [bezig, setBezig] = useState(false)

  useEffect(() => {
    if (!data || verzonden) return
    setAntwoorden(data.antwoorden ?? {})
    setStapIndex(0)
    setFase('vragen')
    setFout('')
    setVeldFouten({})
  }, [data, verzonden])

  const stap = data?.stappen[stapIndex]
  const zichtbareVragen = useMemo(
    () => (stap?.vragen ?? []).filter((v) => isZichtbaar(v, antwoorden)),
    [stap, antwoorden],
  )

  const progressPct = data
    ? Math.round(((stapIndex + (fase === 'tekenen' ? 1 : 0)) / data.stappen.length) * 100)
    : 0

  if (status !== 'klaar' || !data) {
    return <StatusWeergave status={status} foutTekst={foutTekst} />
  }

  if (data.status === 'verzonden') {
    return (
      <div className="panel">
        <h1 className="pagina-titel">{data.titel}</h1>
        <p>{t.vragenlijsten.alVoltooid}</p>
        <Link to="/">{t.vragenlijsten.terugOverzicht}</Link>
      </div>
    )
  }

  if (data.stappen.length === 0) {
    return (
      <div className="panel">
        <h1 className="pagina-titel">{data.titel}</h1>
        <p>
          {data.deadline
            ? `Deze vragenlijst staat voor je klaar. Invullen vóór ${formatDatumTijd(data.deadline)}.`
            : 'Deze vragenlijst staat voor je klaar.'}
        </p>
        {data.openUrl ? (
          <>
            <p>
              Deze vragenlijst opent in een beveiligde omgeving van Privatescan. De open actie
              verdwijnt pas als het CRM de status op verzonden zet.
            </p>
            <a
              className="btn btn--primair"
              href={data.openUrl}
              target="_blank"
              rel="noopener noreferrer"
            >
              Vragenlijst openen
            </a>
          </>
        ) : (
          <p>Deze vragenlijst kan hier nog niet worden geopend.</p>
        )}
        <p>
          <Link to="/vragenlijsten">Terug naar vragenlijsten</Link>
        </p>
      </div>
    )
  }

  function setAntwoord(vraagId: string, waarde: string) {
    setAntwoorden((a) => ({ ...a, [vraagId]: waarde }))
    setVeldFouten((huidig) => {
      if (!huidig[vraagId]) return huidig
      const vraag = zichtbareVragen.find((v) => v.id === vraagId)
      if (!vraag) return huidig
      const volgende = valideerVraag(vraag, waarde)
      if (!volgende) {
        const kopie = { ...huidig }
        delete kopie[vraagId]
        return kopie
      }
      return { ...huidig, [vraagId]: volgende }
    })
  }

  async function tussentijdsOpslaan() {
    setFout('')
    try {
      await crm.bewaarVragenlijstAntwoorden(id, antwoorden)
      toast.succes(t.meldingen.tussentijdsOpgeslagen)
    } catch (err) {
      setFout(err instanceof ApiFout ? err.message : t.meldingen.opslaanMislukt)
    }
  }

  async function naarVolgende() {
    setFout('')
    const fouten = valideerVragen(zichtbareVragen, antwoorden)
    setVeldFouten(fouten)
    if (Object.keys(fouten).length > 0) {
      setFout(t.meldingen.controleerVelden)
      const eerste = zichtbareVragen.find((vraag) => fouten[vraag.id])
      if (eerste) document.getElementById(eerste.id)?.focus()
      return
    }
    for (const vraag of zichtbareVragen) {
      if (
        (vraag.id === 'v4' || vraag.id === 'v4b') &&
        antwoorden[vraag.id] === '1'
      ) {
        setAlarm(true)
      }
      if (
        [
          'step3_heeft_metaal',
          'step3_heeft_pacemaker',
          'step3_heeft_stent',
          'step3_heeft_hartkleppen',
        ].includes(vraag.id) &&
        antwoorden[vraag.id] === 'ja'
      ) {
        setAlarm(true)
      }
    }
    if (stapIndex < data!.stappen.length - 1) {
      setStapIndex((i) => i + 1)
      return
    }
    setFase('tekenen')
  }

  async function verzenden() {
    if (bezig || verzonden) return
    setFout('')
    if (!isGetekendeHandtekening(handtekening)) {
      setFout(t.meldingen.handtekening)
      return
    }
    if (!akkoord) {
      setFout(t.meldingen.documentAkkoord)
      return
    }
    setBezig(true)
    try {
      await crm.verzendVragenlijst(id, antwoorden, handtekening)
      setVerzonden(true)
      toast.succes(t.meldingen.vragenlijstVerzonden)
      const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches
      await new Promise((resolve) => {
        window.setTimeout(resolve, reduceMotion ? 350 : VLIEGTUIG_MS)
      })
      navigate('/')
    } catch (err) {
      setFout(err instanceof ApiFout ? err.message : t.meldingen.verzendenMislukt)
      setBezig(false)
    }
  }

  if (fase === 'tekenen') {
    return (
      <div className="form-flow">
        <Link
          className="link-pijl"
          to="#"
          onClick={(e) => {
            e.preventDefault()
            if (!verzonden && !bezig) setFase('vragen')
          }}
        >
          ← Terug
        </Link>
        <div>
          <div className="u-gap-acties" style={{ alignItems: 'center' }}>
            <h1 className="pagina-titel pagina-titel--sm" style={{ margin: 0 }}>
              Ondertekenen
            </h1>
            <span className={`form-flow__status${verzonden ? ' is-voltooid' : ''}`}>
              {verzonden ? t.vragenlijsten.voltooid : 'Nog invullen'}
            </span>
          </div>
          <p className="pagina-lead">
            Controleer je antwoorden en bevestig verzenden. Na definitief verzenden kun je je
            antwoorden nog bekijken, maar niet meer wijzigen.
          </p>
        </div>

        <div className={`form-flow__progress${verzonden ? ' is-verzonden' : ''}`}>
          <div
            className="form-flow__track"
            role="progressbar"
            aria-valuemin={0}
            aria-valuemax={100}
            aria-valuenow={100}
            aria-label={verzonden ? t.vragenlijsten.voltooid : 'Ondertekenen'}
          >
            <div className="form-flow__fill" style={{ width: '100%' }} />
            {verzonden ? (
              <span className="form-flow__vliegtuig" aria-hidden>
                <PapierenVliegtuig />
              </span>
            ) : null}
          </div>
          <span className="form-flow__step-label">
            {verzonden ? t.vragenlijsten.voltooid : 'Ondertekenen'}
          </span>
        </div>
        {verzonden ? (
          <p className="form-flow__klaar" role="status">
            {t.vragenlijsten.alVoltooid}
          </p>
        ) : null}
        {verzonden && alarm ? (
          <div className="spoedstrip" role="alert">
            <strong>Let op:</strong> Neem bij implantaten contact op met het team vóór je
            afspraak. Dit portaal is geen spoedkanaal.
          </div>
        ) : null}

        <section className="form-kaart">
          <h2>Handtekening</h2>
          <p className="pagina-lead" style={{ margin: 0 }}>
            {t.vragenlijsten.handtekeningLead}
          </p>
          <div className="veld">
            <label htmlFor="handtekening">
              Handtekening <span className="veld__verplicht">*</span>
            </label>
            <HandtekeningPad
              id="handtekening"
              value={handtekening}
              onChange={(waarde) => {
                setHandtekening(waarde)
                if (isGetekendeHandtekening(waarde)) setFout('')
              }}
              invalid={Boolean(fout) && !isGetekendeHandtekening(handtekening)}
            />
          </div>
          <div className="check-rij">
            <label>
              <input
                type="checkbox"
                checked={akkoord}
                onChange={(e) => setAkkoord(e.target.checked)}
              />
              <span>Ik heb het document gelezen en ga akkoord *</span>
            </label>
          </div>
          {fout ? <p className="veld__fout">{vertaalBekendeMelding(fout, t)}</p> : null}
        </section>

        <div className="stickybar" data-m="stickybar">
          <span className="stickybar__hint">Na verzenden niet meer wijzigen.</span>
          <div className="stickybar__acties">
            <button
              type="button"
              className="btn btn--ghost btn--pill btn--sm"
              onClick={() => setFase('vragen')}
              disabled={bezig || verzonden}
            >
              Terug
            </button>
            <button
              type="button"
              className="btn btn--primair btn--pill btn--sm"
              onClick={() => void verzenden()}
              disabled={bezig || verzonden}
            >
              Definitief verzenden
            </button>
          </div>
        </div>
      </div>
    )
  }

  const checkboxes = zichtbareVragen.filter((v) => v.type === 'checkbox')
  const overige = zichtbareVragen.filter((v) => v.type !== 'checkbox')

  return (
    <div className="form-flow">
      {stapIndex > 0 ? (
        <button
          type="button"
          className="link-pijl"
          onClick={() => {
            setStapIndex((huidig) => vorigeVragenlijstStap(huidig))
            setFout('')
          }}
        >
          ← Terug
        </button>
      ) : (
        <Link className="link-pijl" to="/vragenlijsten">
          ← Terug
        </Link>
      )}

      <div>
        <div className="u-gap-acties" style={{ alignItems: 'center', flexWrap: 'wrap' }}>
          <h1 className="pagina-titel pagina-titel--sm" style={{ margin: 0 }}>
            {data.titel}
          </h1>
          <span className="form-flow__status">Nog invullen</span>
        </div>
        <p className="pagina-lead">
          Je kunt tussentijds opslaan en later verdergaan zolang je ingelogd blijft. Het
          concept blijft in deze sessie; na uitloggen of sluiten van de browser is het weg.
          Na verzenden staat de ingevulde vragenlijst bij Bestanden en is deze taak voltooid.
        </p>
      </div>

      <div className="form-flow__progress">
        <div className="form-flow__track" role="progressbar" aria-valuenow={progressPct} aria-valuemin={0} aria-valuemax={100}>
          <div
            className="form-flow__fill"
            style={{ width: `${((stapIndex + 0.35) / data.stappen.length) * 100}%` }}
          />
        </div>
        <span className="form-flow__step-label">
          Stap {stapIndex + 1} van {data.stappen.length}
        </span>
      </div>

      <section className="form-kaart">
        <h2>{stap?.titel}</h2>
        <p className="form-flow__plicht">Velden met * zijn verplicht.</p>

        {overige.map((vraag) => (
          <VraagVeld
            key={vraag.id}
            vraag={vraag}
            waarde={antwoorden[vraag.id] ?? ''}
            fout={veldFouten[vraag.id]}
            onChange={(w) => setAntwoord(vraag.id, w)}
            onBlur={(waarde) => {
              const melding = valideerVraag(vraag, waarde)
              setVeldFouten((huidig) => {
                if (!melding) {
                  if (!huidig[vraag.id]) return huidig
                  const kopie = { ...huidig }
                  delete kopie[vraag.id]
                  return kopie
                }
                return { ...huidig, [vraag.id]: melding }
              })
            }}
          />
        ))}

        {checkboxes.length > 0 ? (
          <div className="check-rij check-rij--scheid">
            {checkboxes.map((vraag) => (
              <label key={vraag.id}>
                <input
                  type="checkbox"
                  checked={antwoorden[vraag.id] === '1'}
                  onChange={(e) => setAntwoord(vraag.id, e.target.checked ? '1' : '0')}
                />
                <span>
                  {vraag.tekst}
                  {vraag.verplicht ? ' *' : ''}
                </span>
              </label>
            ))}
          </div>
        ) : null}

        {fout ? <p className="veld__fout">{vertaalBekendeMelding(fout, t)}</p> : null}
      </section>

      <div className="stickybar" data-m="stickybar">
        <span className="stickybar__hint">Je antwoorden blijven bewaard zolang je ingelogd bent.</span>
        <div className="stickybar__acties">
          <button
            type="button"
            className="btn btn--ghost btn--pill btn--sm"
            onClick={() => void tussentijdsOpslaan()}
          >
            Tussentijds opslaan
          </button>
          <button
            type="button"
            className="btn btn--primair btn--pill btn--sm"
            onClick={() => void naarVolgende()}
          >
            {stapIndex < data.stappen.length - 1 ? 'Volgende' : 'Naar ondertekenen'}
          </button>
        </div>
      </div>
    </div>
  )
}

function VeldLabel({ vraag }: { vraag: Vraag }) {
  return (
    <label htmlFor={vraag.id}>
      {vraag.tekst}
      {vraag.verplicht ? (
        <span className="veld__verplicht" aria-hidden="true">
          {' '}
          *
        </span>
      ) : (
        <span className="veld__optioneel"> optioneel</span>
      )}
    </label>
  )
}

function invoerType(vraag: Vraag): string {
  if (vraag.id === 'email') return 'email'
  if (vraag.id === 'telefoon' || vraag.id === 'mobiel') return 'tel'
  return 'text'
}

function VraagVeld({
  vraag,
  waarde,
  fout,
  onChange,
  onBlur,
}: {
  vraag: Vraag
  waarde: string
  fout?: string
  onChange: (w: string) => void
  onBlur: (waarde: string) => void
}) {
  const ongeldig = Boolean(fout)
  const beschreven = fout ? `${vraag.id}-fout` : undefined

  if (vraag.type === 'toggle' || vraag.type === 'ja-nee' || vraag.type === 'keuze') {
    const opties = vraag.opties ?? ['Ja', 'Nee']
    const kleineLetters = vraag.type !== 'keuze'
    return (
      <div className={`veld${ongeldig ? ' is-ongeldig' : ''}`}>
        <div className="veld-label-upper" id={`${vraag.id}-label`}>
          {vraag.tekst}
          {vraag.verplicht ? (
            <span className="veld__verplicht" aria-hidden="true">
              {' '}
              *
            </span>
          ) : (
            <span className="veld__optioneel"> optioneel</span>
          )}
        </div>
        <div
          className="toggle-pills"
          role="group"
          aria-labelledby={`${vraag.id}-label`}
          aria-required={vraag.verplicht}
          aria-invalid={ongeldig}
          aria-describedby={beschreven}
        >
          {opties.map((opt) => {
            const val = kleineLetters ? opt.toLowerCase() : opt
            const actief = waarde === val || waarde === opt
            return (
              <button
                key={opt}
                id={opt === opties[0] ? vraag.id : undefined}
                type="button"
                className={`toggle-pills__btn${actief ? ' is-actief' : ''}`}
                aria-pressed={actief}
                onClick={() => onChange(val)}
              >
                {opt}
              </button>
            )
          })}
        </div>
        {fout ? (
          <p className="veld__fout" id={`${vraag.id}-fout`}>
            {vertaalBekendeMelding(fout)}
          </p>
        ) : null}
      </div>
    )
  }

  if (vraag.type === 'getal') {
    return (
      <div className={`veld${ongeldig ? ' is-ongeldig' : ''}`}>
        <VeldLabel vraag={vraag} />
        <input
          id={vraag.id}
          type="number"
          inputMode="decimal"
          placeholder={vraag.placeholder}
          value={waarde}
          required={vraag.verplicht}
          aria-invalid={ongeldig}
          aria-describedby={beschreven}
          onChange={(e) => onChange(e.target.value)}
          onBlur={(e) => onBlur(e.target.value)}
        />
        {fout ? (
          <p className="veld__fout" id={`${vraag.id}-fout`}>
            {vertaalBekendeMelding(fout)}
          </p>
        ) : null}
      </div>
    )
  }

  return (
    <div className={`veld${ongeldig ? ' is-ongeldig' : ''}`}>
      <VeldLabel vraag={vraag} />
      {vraag.id === 'geboortedatum' ? (
        <DatumKiezer
          id={vraag.id}
          value={waarde}
          required={vraag.verplicht}
          max={jarenTerugIso(12)}
          toonVandaag={false}
          aria-invalid={ongeldig}
          aria-describedby={beschreven}
          onChange={onChange}
          onBlur={onBlur}
        />
      ) : vraag.meerregels ? (
        <textarea
          id={vraag.id}
          rows={3}
          placeholder={vraag.placeholder}
          value={waarde}
          required={vraag.verplicht}
          aria-invalid={ongeldig}
          aria-describedby={beschreven}
          onChange={(e) => onChange(e.target.value)}
          onBlur={(e) => onBlur(e.target.value)}
        />
      ) : (
        <input
          id={vraag.id}
          type={invoerType(vraag)}
          placeholder={vraag.placeholder}
          value={waarde}
          required={vraag.verplicht}
          aria-invalid={ongeldig}
          aria-describedby={beschreven}
          autoComplete={vraag.id === 'email' ? 'email' : vraag.id === 'telefoon' ? 'tel' : undefined}
          onChange={(e) => onChange(e.target.value)}
          onBlur={(e) => onBlur(e.target.value)}
        />
      )}
      {fout ? (
        <p className="veld__fout" id={`${vraag.id}-fout`}>
          {vertaalBekendeMelding(fout)}
        </p>
      ) : null}
    </div>
  )
}

function isZichtbaar(vraag: Vraag, antwoorden: Record<string, string>): boolean {
  if (!vraag.zichtbaarAls) return true
  return antwoorden[vraag.zichtbaarAls.vraagId] === vraag.zichtbaarAls.waarde
}
