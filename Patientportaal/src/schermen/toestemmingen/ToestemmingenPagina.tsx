import { useState } from 'react'
import { Link } from 'react-router-dom'
import { krijgCrm } from '@/api'
import { useCrmQuery } from '@/app/useCrmQuery'
import { StatusWeergave } from '@/ontwerp/StatusWeergave'
import { useToast } from '@/ontwerp/Toast'
import { useTaal } from '@/i18n/taalContext'
import { formatDatumTijd } from '@/app/datums'

export function ToestemmingenPagina() {
  const { t } = useTaal()
  const crm = krijgCrm()
  const toast = useToast()
  const { data, status, herlaad, foutTekst } = useCrmQuery(() => crm.haalToestemmingen(), [])
  const historie = useCrmQuery(() => crm.haalToestemmingHistorie(), [])
  const [bevestig, setBevestig] = useState<{ categorie: string; actief: boolean } | null>(null)

  async function uitvoeren() {
    if (!bevestig) return
    await crm.zetToestemming(bevestig.categorie, bevestig.actief)
    toast.succes(bevestig.actief ? t.meldingen.toestemmingGegeven : t.meldingen.toestemmingIngetrokken)
    setBevestig(null)
    void herlaad()
    void historie.herlaad()
  }

  return (
    <div>
      <p style={{ marginBottom: 12 }}>
        <Link className="link-pijl" to="/account">
          ← Mijn account
        </Link>
      </p>
      <h1 className="pagina-titel pagina-titel--sm">Toestemmingen gegevensdeling</h1>
      <p className="pagina-lead">
        Geef aan met welke categorieën van partijen gegevens gedeeld mogen worden. Dit is iets
        anders dan een machtiging.
      </p>

      <div className="inzage-banner" style={{ marginTop: 0, marginBottom: 16 }}>
        Wijzigingen worden vastgelegd in je historie. Intrekken kan altijd.
      </div>

      {bevestig ? (
        <div className="form-kaart" style={{ maxWidth: 640, marginBottom: 16 }}>
          <h2 style={{ margin: 0, fontSize: 22 }}>
            {bevestig.actief ? 'Toestemming geven?' : 'Toestemming intrekken?'}
          </h2>
          <p className="pagina-lead" style={{ margin: 0 }}>
            Categorie: <strong>{bevestig.categorie}</strong>
          </p>
          <div className="u-gap-acties">
            <button type="button" className="btn btn--primair btn--pill btn--sm" onClick={() => void uitvoeren()}>
              Bevestigen
            </button>
            <button
              type="button"
              className="btn btn--ghost btn--pill btn--sm"
              onClick={() => setBevestig(null)}
            >
              Annuleren
            </button>
          </div>
        </div>
      ) : null}

      <StatusWeergave status={status} foutTekst={foutTekst}>
        <div className="form-kaart" style={{ gap: 0, padding: 0, overflow: 'hidden' }}>
          {(data ?? []).map((t) => (
            <div
              key={t.categorie}
              className="act-rij"
              style={{ borderRadius: 0, borderBottom: '1px solid #E2E2DD' }}
              data-m="acc"
            >
              <span className="act-rij__tekst">
                <span className="act-rij__titel">{t.label}</span>
                {t.sinds ? (
                  <span className="rij-lijst__meta">Sinds {formatDatumTijd(t.sinds)}</span>
                ) : null}
              </span>
              <span
                className="rij-lijst__chip"
                style={
                  t.actief
                    ? { background: '#CEDBEE', color: '#22376C' }
                    : { background: '#F8D6C0', color: '#B9592A' }
                }
              >
                {t.actief ? 'Actief' : 'Niet actief'}
              </span>
              <button
                type="button"
                className={`btn btn--pill btn--sm ${t.actief ? 'btn--ghost' : 'btn--primair'}`}
                onClick={() => setBevestig({ categorie: t.categorie, actief: !t.actief })}
              >
                {t.actief ? 'Intrekken' : 'Geven'}
              </button>
            </div>
          ))}
        </div>
      </StatusWeergave>

      <section className="panel u-mt-125">
        <h2 className="sectie-titel sectie-titel--panel">Historie</h2>
        <ul className="lijst-kaarten">
          {(historie.data ?? []).map((h) => (
            <li key={h.id} className="rij-lijst__meta">
              {h.categorie}: {h.actie} op {formatDatumTijd(h.op)}
            </li>
          ))}
        </ul>
      </section>
    </div>
  )
}
