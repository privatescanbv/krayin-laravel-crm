import { useMemo, useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { krijgCrm } from '@/api'
import { useCrmQuery } from '@/app/useCrmQuery'
import { ApiFout } from '@/api/httpClient'
import { KeuzeLijst } from '@/ontwerp/KeuzeLijst'
import { Icon } from '@/ontwerp/Icon'
import { StatusWeergave } from '@/ontwerp/StatusWeergave'
import type { DocumentItem } from '@/api/types'
import { formatDatumTijd } from '@/app/datums'
import { useTaal } from '@/i18n/taalContext'
import { vertaalBekendeMelding } from '@/i18n/vertaalMelding'
import './delen-wizard.css'

const STAPPEN = [
  { nr: 1, label: 'Documenten' },
  { nr: 2, label: 'Ontvanger' },
  { nr: 3, label: 'Bevestigen' },
] as const

function documentMeta(doc: DocumentItem) {
  const delen = [doc.type, formatDatumTijd(doc.datum), doc.versie ?? 'v1'].filter(Boolean)
  if (doc.trajectLabel) delen.splice(1, 0, doc.trajectLabel)
  return delen.join(' · ')
}

export function DelenWizard() {
  const { t } = useTaal()
  const crm = krijgCrm()
  const navigate = useNavigate()
  const [params] = useSearchParams()
  const voorselectie = useMemo(
    () => (params.get('ids') ?? '').split(',').filter(Boolean),
    [params],
  )
  const docs = useCrmQuery(() => crm.haalDocumenten(), [])
  const adresboek = useCrmQuery(() => crm.haalAdresboek(), [])
  const [stap, setStap] = useState(1)
  const [ids, setIds] = useState<string[]>(voorselectie)
  const [naam, setNaam] = useState('')
  const [email, setEmail] = useState('')
  const [adresId, setAdresId] = useState('')
  const [opslaan, setOpslaan] = useState(false)
  const [bezig, setBezig] = useState(false)
  const [fout, setFout] = useState('')

  const deelbaar = (docs.data ?? []).filter((d) => d.deelbaar)
  const gekozen = deelbaar.filter((d) => ids.includes(d.id))

  function toggle(id: string) {
    setIds((huidig) => (huidig.includes(id) ? huidig.filter((x) => x !== id) : [...huidig, id]))
  }

  async function bevestigen() {
    setFout('')
    setBezig(true)
    try {
      const reg = await crm.deelDocumenten({
        documentIds: ids,
        ontvangerNaam: naam,
        ontvangerEmail: email,
        opslaanInAdresboek: opslaan,
        doel: 'Delen van documenten',
        downloaden: true,
      })
      navigate('/bestanden/deelhistorie', { state: { nieuw: reg.id } })
    } catch (err) {
      setFout(err instanceof ApiFout ? err.message : t.meldingen.delenMislukt)
    } finally {
      setBezig(false)
    }
  }

  return (
    <div className="delen-wizard">
      <Link className="link-pijl" to="/bestanden">
        ← Terug naar bestanden
      </Link>
      <h1 className="pagina-titel pagina-titel--sm">Documenten delen</h1>
      <p className="pagina-lead">
        De ontvanger krijgt een neutrale e-mail met een link die 7 dagen geldig is. Zonder
        bevestiging wordt niets gedeeld.
      </p>

      <ol className="stap-nav" aria-label="Stappen">
        {STAPPEN.map((s) => (
          <li
            key={s.nr}
            className={`stap-nav__stap${stap === s.nr ? ' is-actief' : ''}${stap > s.nr ? ' is-klaar' : ''}`}
            aria-current={stap === s.nr ? 'step' : undefined}
          >
            <span className="stap-nav__nr">{stap > s.nr ? '✓' : s.nr}</span>
            {s.label}
          </li>
        ))}
      </ol>

      {stap === 1 ? (
        <StatusWeergave
          status={docs.status}
          foutTekst={docs.foutTekst}
          leegTekst="Er zijn nog geen documenten om te delen."
          onOpnieuw={() => void docs.herlaad()}
        >
          <section className="panel delen-kaart">
            <div className="delen-kaart__kop">
              <div>
                <h2 className="sectie-titel sectie-titel--panel">Selecteer documenten</h2>
                <p>Zet de schakelaar aan bij elk document dat je wilt delen.</p>
              </div>
              <span className="delen-kaart__telling">
                {ids.length === 1 ? '1 geselecteerd' : `${ids.length} geselecteerd`}
              </span>
            </div>

            <div className="delen-lijst">
              {deelbaar.map((doc) => {
                const aan = ids.includes(doc.id)
                return (
                  <button
                    key={doc.id}
                    type="button"
                    className={`delen-rij${aan ? ' is-aan' : ''}`}
                    role="switch"
                    aria-checked={aan}
                    onClick={() => toggle(doc.id)}
                  >
                    <span className="delen-rij__icoon" aria-hidden>
                      <Icon name="files" size={18} />
                    </span>
                    <span className="delen-rij__tekst">
                      <span className="delen-rij__titel">{doc.titel}</span>
                      <span className="delen-rij__meta">{documentMeta(doc)}</span>
                    </span>
                    <span className={`toggle-track${aan ? ' is-aan' : ''}`} aria-hidden>
                      <span className="toggle-knob" />
                    </span>
                  </button>
                )
              })}
            </div>

            {fout ? <p className="veld__fout">{vertaalBekendeMelding(fout, t)}</p> : null}

            <div className="delen-kaart__voet">
              <button
                type="button"
                className="btn btn--primair btn--pill"
                onClick={() => {
                  if (ids.length === 0) {
                    setFout(t.meldingen.delenDocument)
                    return
                  }
                  setFout('')
                  setStap(2)
                }}
              >
                Ontvanger kiezen
              </button>
            </div>
          </section>
        </StatusWeergave>
      ) : null}

      {stap === 2 ? (
        <section className="panel delen-kaart">
          <div className="delen-kaart__kop">
            <div>
              <h2 className="sectie-titel sectie-titel--panel">Ontvanger</h2>
              <p>Vul in wie de documenten mag openen.</p>
            </div>
          </div>

          {(adresboek.data ?? []).length > 0 ? (
            <div className="veld">
              <KeuzeLijst
                id="adr"
                label="Uit adresboek"
                value={adresId}
                onChange={(id) => {
                  setAdresId(id)
                  const c = adresboek.data?.find((x) => x.id === id)
                  if (c) {
                    setNaam(c.naam)
                    setEmail(c.email)
                  }
                }}
                options={[
                  { value: '', label: 'Kies…' },
                  ...(adresboek.data ?? []).map((c) => ({ value: c.id, label: c.naam })),
                ]}
              />
            </div>
          ) : null}

          <div className="veld-grid veld-grid--2">
            <div className="veld">
              <label htmlFor="dn">Naam</label>
              <input id="dn" value={naam} onChange={(e) => setNaam(e.target.value)} />
            </div>
            <div className="veld">
              <label htmlFor="de">E-mail</label>
              <input
                id="de"
                type="email"
                value={email}
                onChange={(e) => setEmail(e.target.value)}
              />
            </div>
          </div>

          <button
            type="button"
            className={`delen-rij delen-rij--compact${opslaan ? ' is-aan' : ''}`}
            role="switch"
            aria-checked={opslaan}
            onClick={() => setOpslaan((v) => !v)}
          >
            <span className="delen-rij__tekst">
              <span className="delen-rij__titel">Opslaan in adresboek</span>
              <span className="delen-rij__meta">Bewaar deze ontvanger voor een volgende keer.</span>
            </span>
            <span className={`toggle-track${opslaan ? ' is-aan' : ''}`} aria-hidden>
              <span className="toggle-knob" />
            </span>
          </button>

          {fout ? <p className="veld__fout">{vertaalBekendeMelding(fout, t)}</p> : null}

          <div className="delen-kaart__voet">
            <button type="button" className="btn btn--ghost btn--pill" onClick={() => setStap(1)}>
              Terug
            </button>
            <button
              type="button"
              className="btn btn--primair btn--pill"
              onClick={() => {
                if (!naam.trim() || !email.trim()) {
                  setFout(t.meldingen.delenOntvanger)
                  return
                }
                setFout('')
                setStap(3)
              }}
            >
              Controleren
            </button>
          </div>
        </section>
      ) : null}

      {stap === 3 ? (
        <section className="panel delen-kaart">
          <div className="delen-kaart__kop">
            <div>
              <h2 className="sectie-titel sectie-titel--panel">Bevestig delen</h2>
              <p>Controleer de gegevens voordat de link wordt verstuurd.</p>
            </div>
          </div>

          <dl className="delen-samenvatting">
            <div>
              <dt>Ontvanger</dt>
              <dd>
                {naam}
                <span>{email}</span>
              </dd>
            </div>
            <div>
              <dt>Geldigheid</dt>
              <dd>7 dagen</dd>
            </div>
          </dl>

          <ul className="delen-gekozen">
            {gekozen.map((doc) => (
              <li key={doc.id}>
                <span className="delen-rij__icoon" aria-hidden>
                  <Icon name="files" size={16} />
                </span>
                <span>
                  <strong>{doc.titel}</strong>
                  <span>{documentMeta(doc)}</span>
                </span>
              </li>
            ))}
          </ul>

          {fout ? <p className="veld__fout">{vertaalBekendeMelding(fout, t)}</p> : null}

          <div className="delen-kaart__voet">
            <button
              type="button"
              className="btn btn--ghost btn--pill"
              onClick={() => setStap(2)}
              disabled={bezig}
            >
              Terug
            </button>
            <button
              type="button"
              className="btn btn--primair btn--pill"
              onClick={() => void bevestigen()}
              disabled={bezig}
            >
              {bezig ? 'Bezig…' : 'Delen bevestigen'}
            </button>
          </div>
        </section>
      ) : null}
    </div>
  )
}
