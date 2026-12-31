import { useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { krijgCrm } from '@/api'
import { ApiFout } from '@/api/httpClient'
import { useCrmQuery } from '@/app/useCrmQuery'
import { useTaal } from '@/i18n/taalContext'
import { vertaalBekendeMelding } from '@/i18n/vertaalMelding'
import { KeuzeLijst } from '@/ontwerp/KeuzeLijst'

const RECHTEN = [
  { id: 'dossier', label: 'Dossier: data, status, afspraken en formulieren' },
  { id: 'documents', label: 'Documenten bekijken en downloaden' },
  { id: 'messages', label: 'Berichten bekijken' },
  { id: 'financial', label: 'Financiële gegevens, alleen samen met het dossier' },
]

export function MachtigingUitnodigen() {
  const { t } = useTaal()
  const crm = krijgCrm()
  const navigate = useNavigate()
  const sales = useCrmQuery(() => crm.haalSales(), [])
  const [stap, setStap] = useState<1 | 2 | 3>(1)
  const [naam, setNaam] = useState('')
  const [email, setEmail] = useState('')
  const [doel, setDoel] = useState('')
  const [saleId, setSaleId] = useState('')
  const [rechten, setRechten] = useState<string[]>(['dossier'])
  const [canAct, setCanAct] = useState(false)
  const [fout, setFout] = useState('')

  function toggleRecht(id: string) {
    setRechten((huidig) => {
      const volgende = huidig.includes(id) ? huidig.filter((x) => x !== id) : [...huidig, id]
      if (id === 'dossier' && !volgende.includes('dossier')) return volgende.filter((x) => x !== 'financial')
      if (id === 'financial' && volgende.includes('financial') && !volgende.includes('dossier')) {
        return [...volgende, 'dossier']
      }
      return volgende
    })
  }

  async function verzenden() {
    setFout('')
    try {
      const m = await crm.nodigMachtigingUit({ naam, email, doel, rechten, saleId, canAct })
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
            <input id="m-email" type="email" value={email} onChange={(e) => setEmail(e.target.value)} required />
          </div>
          <div className="veld">
            <label htmlFor="m-doel">Doel / reden *</label>
            <input id="m-doel" value={doel} onChange={(e) => setDoel(e.target.value)} required />
          </div>
          <KeuzeLijst
            id="m-sale"
            label="Dossier *"
            value={saleId}
            onChange={setSaleId}
            options={[
              { value: '', label: 'Kies een dossier' },
              ...(sales.data ?? []).map((sale) => ({ value: sale.id, label: sale.behandeling || sale.label })),
            ]}
          />
          <button
            type="button"
            className="btn btn--primair"
            onClick={() => {
              if (!naam || !email || !doel || !saleId) {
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
          <div style={{ display: 'grid', gap: 8 }}>
            {RECHTEN.map((r) => (
              <label key={r.id} style={{ display: 'flex', alignItems: 'center', gap: 12, padding: '12px 0' }}>
                <input type="checkbox" checked={rechten.includes(r.id)} onChange={() => toggleRecht(r.id)} />
                {r.label}
              </label>
            ))}
            <label style={{ display: 'flex', alignItems: 'center', gap: 12 }}>
              <input type="checkbox" checked={canAct} onChange={() => setCanAct((v) => !v)} />
              Mag ook documenten uploaden en berichten sturen
            </label>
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
          <p>{canAct ? 'Mag handelen' : 'Alleen lezen'}</p>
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
