import { useState } from 'react'
import { Link } from 'react-router-dom'
import { krijgCrm } from '@/api'
import { useCrmQuery } from '@/app/useCrmQuery'
import { StatusWeergave } from '@/ontwerp/StatusWeergave'
import { useToast } from '@/ontwerp/Toast'
import { useTaal } from '@/i18n/taalContext'

export function MachtigingenPagina() {
  const { t } = useTaal()
  const crm = krijgCrm()
  const toast = useToast()
  const { data, status, herlaad, foutTekst } = useCrmQuery(() => crm.haalMachtigingen(), [])
  const [bevestigId, setBevestigId] = useState<string | null>(null)

  async function trekIn(id: string) {
    await crm.trekMachtigingIn(id)
    toast.succes(t.meldingen.machtigingIngetrokken)
    setBevestigId(null)
    void herlaad()
  }

  return (
    <div>
      <p style={{ marginBottom: 12 }}>
        <Link className="link-pijl" to="/account">
          ← Mijn account
        </Link>
      </p>
      <div className="sectie-kop sectie-kop--spread" style={{ alignItems: 'flex-start' }}>
        <div>
          <h1 className="pagina-titel pagina-titel--sm">Machtigingen</h1>
          <p className="pagina-lead" style={{ marginBottom: 0 }}>
            Beheer wie namens jou het portaal mag gebruiken.
          </p>
        </div>
        <Link className="btn btn--primair btn--pill btn--sm" to="/machtigingen/uitnodigen">
          Persoon machtigen
        </Link>
      </div>

      <div className="inzage-banner">
        Een gemachtigde ziet alleen wat jij toestaat. Intrekken kan altijd; toegang vervalt
        direct.
      </div>

      {bevestigId ? (
        <div className="form-kaart" style={{ maxWidth: 640, marginTop: 16 }}>
          <h2 style={{ margin: 0, fontSize: 22 }}>Machtiging intrekken?</h2>
          <p className="pagina-lead" style={{ margin: 0 }}>
            Toegang vervalt direct. Je kunt later opnieuw iemand machtigen.
          </p>
          <div className="u-gap-acties">
            <button
              type="button"
              className="btn btn--primair btn--pill btn--sm"
              onClick={() => void trekIn(bevestigId)}
            >
              Intrekken
            </button>
            <button
              type="button"
              className="btn btn--ghost btn--pill btn--sm"
              onClick={() => setBevestigId(null)}
            >
              Annuleren
            </button>
          </div>
        </div>
      ) : null}

      <StatusWeergave status={status} foutTekst={foutTekst} leegTekst="Geen machtigingen.">
        <div className="tabel-wrap u-mt-15">
          <div className="tabel-kop" style={{ gridTemplateColumns: '1.4fr 1.2fr 1fr 1.5fr 140px' }}>
            <span>Naam</span>
            <span>E-mail</span>
            <span>Status</span>
            <span>Rechten</span>
            <span>Actie</span>
          </div>
          {(data ?? []).map((m) => (
            <div
              key={m.id}
              className="tabel-rij"
              style={{ gridTemplateColumns: '1.4fr 1.2fr 1fr 1.5fr 140px' }}
            >
              <span>
                <strong>{m.naam}</strong>
                <div className="rij-lijst__meta">{m.doel}</div>
              </span>
              <span className="rij-lijst__meta">{m.email}</span>
              <span>
                <span className="rij-lijst__chip">{m.status}</span>
              </span>
              <span className="rij-lijst__meta">{m.rechten.join(', ')}</span>
              <span className="u-gap-acties">
                <Link to={`/machtigingen/${m.id}`} style={{ color: '#E9824E', fontWeight: 500 }}>
                  Beheren
                </Link>
                {m.status === 'actief' ? (
                  <button
                    type="button"
                    className="btn--link"
                    style={{ color: '#B9592A' }}
                    onClick={() => setBevestigId(m.id)}
                  >
                    Intrekken
                  </button>
                ) : null}
                {m.status === 'in-afwachting' ? (
                  <>
                    <button
                      type="button"
                      className="btn--link"
                      onClick={() => void crm.verstuurUitnodigingOpnieuw(m.id).then(() => herlaad())}
                    >
                      Opnieuw
                    </button>
                    <button
                      type="button"
                      className="btn--link"
                      onClick={() => void crm.annuleerUitnodiging(m.id).then(() => herlaad())}
                    >
                      Annuleren
                    </button>
                  </>
                ) : null}
              </span>
            </div>
          ))}
        </div>
      </StatusWeergave>
    </div>
  )
}
