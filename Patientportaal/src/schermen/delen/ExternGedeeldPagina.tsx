/**
 * X-SHR-01 / X-SHR-02: externe pagina zonder account.
 * Toont geen documentnamen of types voordat de ontvanger extra is gecontroleerd.
 */

import { useEffect } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { krijgCrm } from '@/api'
import { useCrmQuery } from '@/app/useCrmQuery'
import { StatusWeergave } from '@/ontwerp/StatusWeergave'

let gedeeldTokenGeheugen = ''

export function ExternGedeeldPagina() {
  const { token = '' } = useParams()
  const navigate = useNavigate()
  const crm = krijgCrm()
  if (token) gedeeldTokenGeheugen = token
  const actiefToken = gedeeldTokenGeheugen
  const { data, status, foutTekst } = useCrmQuery(
    () => crm.haalGedeeldeDocumentenExtern(actiefToken),
    [actiefToken],
  )
  useEffect(() => {
    document.title = 'Gedeelde documenten'
    if (!token) return
    navigate('/gedeeld', { replace: true })
  }, [token, navigate])

  if (!actiefToken || status === 'geen-toegang' || status === 'fout') {
    return (
      <div className="status-scherm">
        <div className="panel u-max-w-md">
          <h1 className="pagina-titel">Niet beschikbaar</h1>
          <p>
            Deze link is niet beschikbaar. De documenten kunnen niet worden getoond. Neem
            contact op met de afzender voor een nieuwe link.
          </p>
        </div>
      </div>
    )
  }

  return (
    <div className="status-scherm">
      <div className="panel u-max-w-xl">
        <h1 className="pagina-titel">Gedeelde documenten</h1>
        <p className="pagina-lead">
          Documentnamen en bestanden blijven verborgen tot de ontvanger extra is gecontroleerd.
        </p>
        <StatusWeergave status={status} foutTekst={foutTekst}>
          <p>{(data ?? []).length} gedeelde documenten staan klaar.</p>
        </StatusWeergave>
      </div>
    </div>
  )
}
