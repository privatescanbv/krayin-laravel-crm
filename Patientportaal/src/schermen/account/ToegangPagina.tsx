import { useState } from 'react'
import { Link } from 'react-router-dom'
import { krijgCrm } from '@/api'
import { useCrmQuery } from '@/app/useCrmQuery'
import { StatusWeergave } from '@/ontwerp/StatusWeergave'
import { formatDatumTijd } from '@/app/datums'

export function ToegangPagina() {
  const crm = krijgCrm()
  const toegang = useCrmQuery(() => crm.haalToegang(), [])
  const [saleId, setSaleId] = useState('')
  const [van, setVan] = useState('')
  const [tot, setTot] = useState('')
  const [actor, setActor] = useState('')
  const [actie, setActie] = useState('')
  const [uitkomst, setUitkomst] = useState('')
  const [before, setBefore] = useState('')
  const historie = useCrmQuery(
    () => crm.haalToegangHistorie({ saleId, van, tot, actor, actie, uitkomst, before }),
    [saleId, van, tot, actor, actie, uitkomst, before],
  )

  return (
    <div>
      <p>
        <Link className="link-pijl" to="/account">
          ← Mijn account
        </Link>
      </p>
      <h1 className="pagina-titel pagina-titel--sm">Toegang en historie</h1>
      <StatusWeergave status={toegang.status} foutTekst={toegang.foutTekst} leegTekst="Geen dossiers.">
        <ul className="lijst-kaarten">
          {(toegang.data ?? []).map((rij) => (
            <li key={rij.saleId} className="panel">
              <strong>{rij.saleLabel || 'Dossier'}</strong>
              {rij.gemachtigden.length === 0 ? <p>Geen actieve gemachtigden.</p> : null}
              {rij.gemachtigden.map((g) => (
                <p key={g.mandateId}>
                  {g.naam}: {g.rechten.join(', ')}
                  {g.canAct ? ' · mag handelen' : ' · alleen lezen'}
                </p>
              ))}
            </li>
          ))}
        </ul>
      </StatusWeergave>

      <section className="panel u-mt-1">
        <h2 className="sectie-titel">Historie</h2>
        <div className="veld-grid veld-grid--2">
          <div className="veld">
            <label htmlFor="hist-sale">Dossier</label>
            <input id="hist-sale" value={saleId} onChange={(e) => setSaleId(e.target.value)} />
          </div>
          <div className="veld">
            <label htmlFor="hist-van">Van</label>
            <input id="hist-van" type="date" value={van} onChange={(e) => setVan(e.target.value)} />
          </div>
          <div className="veld">
            <label htmlFor="hist-tot">Tot</label>
            <input id="hist-tot" type="date" value={tot} onChange={(e) => setTot(e.target.value)} />
          </div>
          <div className="veld">
            <label htmlFor="hist-actor">Actor</label>
            <select id="hist-actor" value={actor} onChange={(e) => setActor(e.target.value)}>
              <option value="">Alle</option>
              <option value="patient">Patiënt</option>
              <option value="delegate">Gemachtigde</option>
              <option value="staff">Medewerker</option>
              <option value="share_recipient">Ontvanger</option>
            </select>
          </div>
          <div className="veld">
            <label htmlFor="hist-actie">Actie</label>
            <input id="hist-actie" value={actie} onChange={(e) => setActie(e.target.value)} placeholder="bijv. viewed" />
          </div>
          <div className="veld">
            <label htmlFor="hist-uitkomst">Uitkomst</label>
            <input id="hist-uitkomst" value={uitkomst} onChange={(e) => setUitkomst(e.target.value)} />
          </div>
        </div>
        <StatusWeergave status={historie.status} foutTekst={historie.foutTekst} leegTekst="Geen gebeurtenissen.">
          <ul className="lijst-kaarten">
            {(historie.data?.items ?? []).map((item) => (
              <li key={item.id}>
                {formatDatumTijd(item.wanneer)} · {item.actor} · {item.actie} · {item.uitkomst}
                {item.dossier ? ` · ${item.dossier}` : ''}
              </li>
            ))}
          </ul>
          {historie.data?.volgende ? (
            <button type="button" className="btn btn--ghost btn--pill btn--sm" onClick={() => setBefore(historie.data?.volgende ?? '')}>
              Meer laden
            </button>
          ) : null}
        </StatusWeergave>
      </section>
    </div>
  )
}
