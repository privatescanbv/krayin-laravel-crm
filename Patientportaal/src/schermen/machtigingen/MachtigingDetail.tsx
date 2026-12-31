import { useState } from 'react'
import { Link, useLocation, useParams } from 'react-router-dom'
import { krijgCrm } from '@/api'
import { useCrmQuery } from '@/app/useCrmQuery'
import { StatusWeergave } from '@/ontwerp/StatusWeergave'
import { ApiFout } from '@/api/httpClient'
import { GEEN_TOEGANG_MELDING } from '@/beveiliging/fouten'
import { useToast } from '@/ontwerp/Toast'
import { useTaal } from '@/i18n/taalContext'
import { formatDatumTijd } from '@/app/datums'

export function MachtigingDetail() {
  const { t } = useTaal()
  const { id = '' } = useParams()
  const locatie = useLocation()
  const toast = useToast()
  const verzonden = Boolean((locatie.state as { verzonden?: boolean } | null)?.verzonden)
  const crm = krijgCrm()
  const [bevestig, setBevestig] = useState(false)
  const { data, status, herlaad, foutTekst } = useCrmQuery(async () => {
    const allen = await crm.haalMachtigingen()
    const item = allen.find((m) => m.id === id)
    if (!item) throw new ApiFout(404, 'geen-toegang', GEEN_TOEGANG_MELDING)
    return item
  }, [id])

  if (status !== 'klaar' || !data) {
    return <StatusWeergave status={status} foutTekst={foutTekst} />
  }

  async function trekIn() {
    await crm.trekMachtigingIn(data!.id)
    toast.succes(t.meldingen.machtigingIngetrokken)
    setBevestig(false)
    void herlaad()
  }

  return (
    <div>
      <p style={{ marginBottom: 12 }}>
        <Link className="link-pijl" to="/machtigingen">
          ← Machtigingen
        </Link>
      </p>
      {verzonden ? (
        <div className="inzage-banner" role="status" style={{ marginTop: 0 }}>
          Uitnodiging verzonden. Status: in afwachting.
        </div>
      ) : null}
      <div className="u-gap-acties" style={{ alignItems: 'center', marginBottom: 8 }}>
        <h1 className="pagina-titel pagina-titel--sm" style={{ margin: 0 }}>
          {data.naam}
        </h1>
        <span className="rij-lijst__chip">{data.status}</span>
      </div>
      <p className="pagina-lead">{data.email}</p>

      <section className="form-kaart">
        <h2 style={{ margin: 0, fontSize: 19 }}>Details</h2>
        <div className="kv" data-m="kv">
          <span className="kv__label">Doel</span>
          <span className="kv__waarde">{data.doel}</span>
        </div>
        <div className="kv" data-m="kv">
          <span className="kv__label">Sinds</span>
          <span className="kv__waarde">{data.sinds ? formatDatumTijd(data.sinds) : '—'}</span>
        </div>
        <p className="veld-label-upper" style={{ marginTop: 8 }}>
          Rechten
        </p>
        <div style={{ display: 'grid', gap: 8 }}>
          {data.rechten.map((r) => (
            <div
              key={r}
              style={{
                background: '#F3F3F0',
                border: '1px solid #E2E2DD',
                borderRadius: 12,
                padding: '15px 16px',
                fontSize: 14.5,
              }}
            >
              {r}
            </div>
          ))}
        </div>

        {data.status === 'actief' && data.rechten.includes('dossier') ? (
          <button
            type="button"
            className="btn btn--ghost btn--pill btn--sm"
            onClick={() => {
              const volgende = data.rechten.includes('financial')
                ? data.rechten.filter((recht) => recht !== 'financial')
                : [...data.rechten, 'financial']
              void crm.werkMachtigingBij(data.id, volgende).then(() => herlaad())
            }}
          >
            {data.rechten.includes('financial') ? 'Financiële inzage uitzetten' : 'Financiële inzage toestaan'}
          </button>
        ) : null}

        {bevestig ? (
          <div style={{ marginTop: 8 }}>
            <p className="pagina-lead">Weet je zeker dat je deze machtiging wilt intrekken?</p>
            <div className="u-gap-acties">
              <button type="button" className="btn btn--primair btn--pill btn--sm" onClick={() => void trekIn()}>
                Intrekken
              </button>
              <button type="button" className="btn btn--ghost btn--pill btn--sm" onClick={() => setBevestig(false)}>
                Annuleren
              </button>
            </div>
          </div>
        ) : data.status === 'actief' ? (
          <button
            type="button"
            className="btn btn--ghost btn--pill btn--sm"
            style={{ color: '#B9592A' }}
            onClick={() => setBevestig(true)}
          >
            Machtiging intrekken
          </button>
        ) : null}
      </section>

      <section className="panel u-mt-1">
        <h2 className="sectie-titel sectie-titel--panel">Historie</h2>
        <p className="pagina-lead" style={{ margin: 0 }}>
          Uitnodiging, acceptatie, wijzigingen en intrekking worden server-side vastgelegd.
        </p>
      </section>
    </div>
  )
}
