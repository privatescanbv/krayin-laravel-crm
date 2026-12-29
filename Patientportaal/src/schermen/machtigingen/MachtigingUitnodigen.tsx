import { useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { krijgCrm } from '@/api'
import { ApiFout } from '@/api/httpClient'
import { useTaal } from '@/i18n/taalContext'
import { vertaalBekendeMelding } from '@/i18n/vertaalMelding'

const RECHTEN = [
  { id: 'persoonlijk-bekijken', label: 'Persoonlijke gegevens bekijken' },
  { id: 'persoonlijk-wijzigen', label: 'Persoonlijke gegevens wijzigen' },
  { id: 'afspraken-bekijken', label: 'Afspraken bekijken' },
  { id: 'documenten-bekijken', label: 'Documenten bekijken/downloaden' },
  { id: 'documenten-delen', label: 'Documenten delen' },
  { id: 'formulieren', label: 'Formulieren bekijken/invullen' },
  { id: 'berichten-bekijken', label: 'Berichten bekijken/versturen' },
  { id: 'notificaties', label: 'Notificaties ontvangen' },
]

export function MachtigingUitnodigen() {
  const { t } = useTaal()
  const crm = krijgCrm()
  const navigate = useNavigate()
  const [stap, setStap] = useState<1 | 2 | 3>(1)
  const [naam, setNaam] = useState('')
  const [email, setEmail] = useState('')
  const [doel, setDoel] = useState('')
  const [bericht, setBericht] = useState('')
  const [rechten, setRechten] = useState<string[]>([])
  const [fout, setFout] = useState('')

  function toggleRecht(id: string) {
    setRechten((r) => (r.includes(id) ? r.filter((x) => x !== id) : [...r, id]))
  }

  async function verzenden() {
    setFout('')
    try {
      const m = await crm.nodigMachtigingUit({ naam, email, doel, bericht, rechten })
      navigate(`/machtigingen/${m.id}`, { state: { verzonden: true } })
    } catch (err) {
      setFout(err instanceof ApiFout ? err.message : t.meldingen.verzendenMislukt)
    }
  }

  return (
    <div>
      <p>
        <Link to="/machtigingen">Terug</Link>
      </p>
      <h1 className="pagina-titel pagina-titel--sm">Persoon machtigen</h1>

      {stap === 1 ? (
        <div className="panel">
          <div className="veld">
            <label htmlFor="m-naam">Naam *</label>
            <input id="m-naam" value={naam} onChange={(e) => setNaam(e.target.value)} required />
          </div>
          <div className="veld">
            <label htmlFor="m-email">E-mail *</label>
            <input
              id="m-email"
              type="email"
              value={email}
              onChange={(e) => setEmail(e.target.value)}
              required
            />
          </div>
          <div className="veld">
            <label htmlFor="m-doel">Doel / reden *</label>
            <input id="m-doel" value={doel} onChange={(e) => setDoel(e.target.value)} required />
          </div>
          <div className="veld">
            <label htmlFor="m-bericht">Persoonlijk bericht (optioneel)</label>
            <textarea id="m-bericht" value={bericht} onChange={(e) => setBericht(e.target.value)} />
          </div>
          <button
            type="button"
            className="btn btn--primair"
            onClick={() => {
              if (!naam || !email || !doel) {
                setFout(t.meldingen.machtigingVelden)
                return
              }
              setFout('')
              setStap(2)
            }}
          >
            Naar rechten
          </button>
        </div>
      ) : null}

      {stap === 2 ? (
        <div className="form-kaart">
          <h2 style={{ margin: 0, fontSize: 22 }}>Rechten kiezen</h2>
          <p className="pagina-lead" style={{ margin: 0 }}>
            Geen recht wordt stilzwijgend uit een ander recht afgeleid.
          </p>
          <div style={{ display: 'grid', gap: 8 }}>
            {RECHTEN.map((r) => (
              <label
                key={r.id}
                style={{
                  display: 'flex',
                  alignItems: 'center',
                  gap: 12,
                  background: '#F3F3F0',
                  border: '1px solid #E2E2DD',
                  borderRadius: 12,
                  padding: '15px 16px',
                  fontSize: 14.5,
                  cursor: 'pointer',
                }}
              >
                <input
                  type="checkbox"
                  checked={rechten.includes(r.id)}
                  onChange={() => toggleRecht(r.id)}
                  style={{ accentColor: '#22376C', width: 18, height: 18 }}
                />
                {r.label}
              </label>
            ))}
          </div>
          <div className="u-gap-acties">
            <button type="button" className="btn btn--ghost btn--pill btn--sm" onClick={() => setStap(1)}>
              Terug
            </button>
            <button
              type="button"
              className="btn btn--primair btn--pill btn--sm"
              onClick={() => {
                if (rechten.length === 0) {
                  setFout(t.meldingen.machtigingRecht)
                  return
                }
                setFout('')
                setStap(3)
              }}
            >
              Controleren
            </button>
          </div>
        </div>
      ) : null}

      {stap === 3 ? (
        <div className="panel">
          <h2>Controleer en verstuur</h2>
          <p>
            <strong>{naam}</strong> · {email}
          </p>
          <p>Doel: {doel}</p>
          <p>Rechten: {rechten.join(', ')}</p>
          {fout ? <p className="veld__fout">{vertaalBekendeMelding(fout, t)}</p> : null}
          <button type="button" className="btn btn--ghost" onClick={() => setStap(2)}>
            Terug
          </button>
          <button type="button" className="btn btn--primair" onClick={() => void verzenden()}>
            Uitnodiging versturen
          </button>
        </div>
      ) : null}

      {fout && stap < 3 ? <p className="veld__fout">{vertaalBekendeMelding(fout, t)}</p> : null}
    </div>
  )
}
