import { Link, Navigate, useParams } from 'react-router-dom'
import { krijgCrm } from '@/api'
import { useCrmQuery } from '@/app/useCrmQuery'
import { Icon } from '@/ontwerp/Icon'
import { StatusWeergave } from '@/ontwerp/StatusWeergave'
import { BetalingPagina } from './BetalingPagina'

const TAKEN: Record<string, { titel: string; tekst: string }> = {
  overeenkomst: {
    titel: 'Behandelingsovereenkomst ondertekenen',
    tekst: 'Ondertekenen is nog niet gekoppeld aan het CRM.',
  },
  anesthesie: {
    titel: 'Anesthesieformulier invullen',
    tekst: 'Dit formulier is nog niet gekoppeld aan het CRM.',
  },
}

export function ZorgTaakPagina() {
  const { id = '', taakId = '' } = useParams()
  const crm = krijgCrm()
  const { status, foutTekst } = useCrmQuery(() => crm.haalTraject(id), [id])
  if (taakId === 'overeenkomst') {
    return <Navigate to={`/zorg/${id}/overeenkomst`} replace />
  }
  if (taakId === 'betaling') {
    return <BetalingPagina />
  }
  if (status !== 'klaar') {
    return <StatusWeergave status={status} foutTekst={foutTekst} />
  }
  const taak = TAKEN[taakId]

  return (
    <div className="pagina-kolom pagina-kolom--smal">
      <p style={{ marginBottom: 16 }}>
        <Link className="terug-link" to={`/zorg/${id}`}>
          <Icon name="chevron-left" size={15} />
          Terug naar zorgtraject
        </Link>
      </p>
      <h1 className="pagina-titel pagina-titel--sm">{taak?.titel ?? 'Taak'}</h1>
      <p className="pagina-lead">
        <span className="placeholder-merk">placeholder</span>{' '}
        {taak?.tekst ?? 'Deze taak is nog niet beschikbaar.'}
      </p>
    </div>
  )
}
