import { Link, useLocation } from 'react-router-dom'
import { krijgCrm } from '@/api'
import { useCrmQuery } from '@/app/useCrmQuery'
import { StatusWeergave } from '@/ontwerp/StatusWeergave'
import { formatDatumTijd } from '@/app/datums'

export function DeelHistoriePagina() {
  const crm = krijgCrm()
  const locatie = useLocation()
  const nieuw = (locatie.state as { nieuw?: string } | null)?.nieuw
  const { data, status, herlaad, foutTekst } = useCrmQuery(() => crm.haalDeelHistorie(), [])

  return (
    <div>
      <p>
        <Link to="/bestanden">Terug naar bestanden</Link>
      </p>
      <h1 className="pagina-titel pagina-titel--sm">Deelhistorie</h1>
      {nieuw ? (
        <div className="panel panel--wash" role="status">
          Documenten gedeeld. De link is 7 dagen geldig.
        </div>
      ) : null}
      <StatusWeergave status={status} foutTekst={foutTekst} leegTekst="Nog geen deelacties.">
        <ul className="lijst-kaarten">
          {(data ?? []).map((d) => (
            <li key={d.id} className="panel">
              <p>
                <strong>
                  {d.ontvangerNaam} · {d.ontvangerEmail}
                </strong>
              </p>
              <p>
                <span className="badge">{d.status}</span>
              </p>
              <p className="pagina-lead">
                Gedeeld {formatDatumTijd(d.gedeeldOp)} · geldig tot {formatDatumTijd(d.geldigTot)}
              </p>
              {d.status !== 'ingetrokken' && d.status !== 'verlopen' ? (
                <button
                  type="button"
                  className="btn btn--gevaar"
                  onClick={() => void crm.trekDeellinkIn(d.id).then(() => herlaad())}
                >
                  Link intrekken
                </button>
              ) : null}
            </li>
          ))}
        </ul>
      </StatusWeergave>
    </div>
  )
}
