import { Link, useParams } from 'react-router-dom'
import { krijgCrm } from '@/api'
import { useCrmQuery } from '@/app/useCrmQuery'
import { StatusWeergave } from '@/ontwerp/StatusWeergave'

const STATUS: Record<string, string> = {
  unread: 'Ongelezen',
  read: 'Gelezen',
  updated: 'Bijgewerkt',
}

export function InfokaartenPagina() {
  const { id = '' } = useParams()
  const crm = krijgCrm()
  const { data, status, foutTekst } = useCrmQuery(() => crm.haalInfokaarten(id), [id])

  return (
    <div>
      <p>
        <Link className="link-pijl" to={`/zorg/${id}`}>
          ← Terug naar traject
        </Link>
      </p>
      <h1 className="pagina-titel pagina-titel--sm">Infokaarten</h1>
      <StatusWeergave status={status} foutTekst={foutTekst} leegTekst="Er zijn nog geen infokaarten.">
        <ul className="lijst-kaarten">
          {(data ?? []).map((kaart) => (
            <li key={kaart.id}>
              <Link to={`/zorg/${id}/infokaarten/${kaart.id}`}>
                <strong>{kaart.naam}</strong>
                <span className="rij-lijst__meta"> {STATUS[kaart.status] ?? kaart.status}</span>
              </Link>
            </li>
          ))}
        </ul>
      </StatusWeergave>
    </div>
  )
}
