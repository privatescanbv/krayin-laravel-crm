import { useNavigate } from 'react-router-dom'
import { krijgCrm } from '@/api'
import { useCrmQuery } from '@/app/useCrmQuery'
import { StatusWeergave } from '@/ontwerp/StatusWeergave'
import { useEffect } from 'react'

export function DossierKiezenPagina() {
  const crm = krijgCrm()
  const navigate = useNavigate()
  const { data, status, foutTekst } = useCrmQuery(() => crm.haalPatientContexten(), [])

  useEffect(() => {
    if (data && data.length === 1) {
      navigate('/', { replace: true })
    }
  }, [data, navigate])

  return (
    <div className="auth-scherm">
      <div className="auth-kaart">
        <h1 className="pagina-titel">Kies een dossier</h1>
        <StatusWeergave status={status} foutTekst={foutTekst}>
          <ul className="lijst-kaarten">
            {(data ?? []).map((c) => (
              <li key={c.patientId}>
                <button
                  type="button"
                  className="btn btn--primair"
                  onClick={() => navigate('/')}
                >
                  {c.weergaveNaam} ({c.relatie})
                </button>
              </li>
            ))}
          </ul>
        </StatusWeergave>
      </div>
    </div>
  )
}
