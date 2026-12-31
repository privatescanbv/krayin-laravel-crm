import { useNavigate } from 'react-router-dom'
import { krijgCrm } from '@/api'
import { useCrmQuery } from '@/app/useCrmQuery'
import { StatusWeergave } from '@/ontwerp/StatusWeergave'
import { useEffect } from 'react'
import { zetDossierKeuze } from '@/api/dossierKeuze'
import { wisCrmClientCaches } from '@/api/crmClient'
import type { PatientContext } from '@/api/types'

function kies(context: PatientContext): void {
  if (context.relatie === 'gemachtigde' && context.mandateId && context.saleId) {
    zetDossierKeuze({
      soort: 'gemachtigde',
      mandateId: context.mandateId,
      saleId: context.saleId,
      canAct: context.canAct === true,
      scopes: context.scopes ?? [],
      naam: context.weergaveNaam,
    })
  } else {
    zetDossierKeuze({ soort: 'zelf' })
  }
  wisCrmClientCaches()
}

export function DossierKiezenPagina() {
  const crm = krijgCrm()
  const navigate = useNavigate()
  const { data, status, foutTekst } = useCrmQuery(() => crm.haalPatientContexten(), [])

  useEffect(() => {
    if (data && data.length === 1 && data[0]) {
      kies(data[0])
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
              <li key={`${c.relatie}-${c.patientId}`}>
                <button
                  type="button"
                  className="btn btn--primair"
                  onClick={() => {
                    kies(c)
                    navigate('/')
                  }}
                >
                  {c.weergaveNaam} ({c.relatie === 'gemachtigde' ? 'gemachtigde' : 'eigen dossier'})
                </button>
              </li>
            ))}
          </ul>
        </StatusWeergave>
      </div>
    </div>
  )
}
