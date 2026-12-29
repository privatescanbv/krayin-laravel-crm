/**
 * S-14E / S-14F: uitnodiging bekijken zonder dossiertoegang vóór acceptatie.
 */

import { Link, useSearchParams } from 'react-router-dom'
import { useEffect, useState } from 'react'
import { krijgCrm } from '@/api'
import { ApiFout } from '@/api/httpClient'
import { useToast } from '@/ontwerp/Toast'
import { useTaal } from '@/i18n/taalContext'

let uitnodigingToken: string | null = null

export function UitnodigingLanding() {
  const { t } = useTaal()
  const [params] = useSearchParams()
  const uitQuery = params.get('token')?.trim() || ''
  if (uitQuery) uitnodigingToken = uitQuery
  const token = uitnodigingToken
  const crm = krijgCrm()
  const toast = useToast()
  const [status, setStatus] = useState<'open' | 'geaccepteerd' | 'afgewezen' | 'ongeldig'>(
    token ? 'open' : 'ongeldig',
  )
  const [bezig, setBezig] = useState(false)

  useEffect(() => {
    if (!params.get('token')) return
    const schoon = new URL(window.location.href)
    schoon.searchParams.delete('token')
    window.history.replaceState(null, '', `${schoon.pathname}${schoon.search}`)
  }, [params])

  async function accepteer() {
    if (!token || bezig) return
    setBezig(true)
    try {
      await crm.accepteerMachtigingUitnodiging(token)
      setStatus('geaccepteerd')
      toast.succes(t.meldingen.uitnodigingOk)
    } catch (err) {
      setStatus('ongeldig')
      toast.fout(err instanceof ApiFout ? err.message : t.meldingen.uitnodigingMislukt)
    } finally {
      setBezig(false)
    }
  }

  async function wijsAf() {
    if (!token || bezig) return
    setBezig(true)
    try {
      await crm.wijsMachtigingUitnodigingAf(token)
      setStatus('afgewezen')
      toast.succes(t.meldingen.uitnodigingNee)
    } catch (err) {
      setStatus('ongeldig')
      toast.fout(err instanceof ApiFout ? err.message : t.meldingen.uitnodigingMislukt)
    } finally {
      setBezig(false)
    }
  }

  if (status === 'ongeldig') {
    return (
      <div className="status-scherm">
        <div className="panel u-max-w-md">
          <h1 className="pagina-titel">Uitnodiging niet beschikbaar</h1>
          <p>
            Deze uitnodiging is verlopen, ingetrokken of al verwerkt. Er is geen dossiertoegang.
          </p>
          <Link className="btn btn--primair" to="/auth/inloggen">
            Naar inloggen
          </Link>
        </div>
      </div>
    )
  }

  if (status !== 'open') {
    return (
      <div className="status-scherm">
        <div className="panel u-max-w-md">
          <h1 className="pagina-titel">
            {status === 'geaccepteerd' ? 'Uitnodiging geaccepteerd' : 'Uitnodiging afgewezen'}
          </h1>
          <p>
            {status === 'geaccepteerd'
              ? 'Na inloggen opent het juiste dossier of de dossierkeuze.'
              : 'Er is geen dossiertoegang verleend.'}
          </p>
          <Link className="btn btn--primair" to="/auth/inloggen">
            Naar inloggen
          </Link>
        </div>
      </div>
    )
  }

  return (
    <div className="status-scherm">
      <div className="panel u-max-w-lg">
        <h1 className="pagina-titel">Machtigingsuitnodiging</h1>
        <p>
          U bent uitgenodigd om namens een patiënt bepaalde handelingen te doen. Vóór acceptatie
          heeft u geen dossiertoegang.
        </p>
        <p>
          <strong>Doel:</strong> Begeleiding bij afspraken
        </p>
        <p>
          <strong>Rechten:</strong> Afspraken bekijken, documenten bekijken
        </p>
        <div className="app-header__acties u-flex-start">
          <button
            type="button"
            className="btn btn--primair"
            disabled={bezig}
            onClick={() => void accepteer()}
          >
            Accepteren
          </button>
          <button
            type="button"
            className="btn btn--ghost"
            disabled={bezig}
            onClick={() => void wijsAf()}
          >
            Afwijzen
          </button>
        </div>
      </div>
    </div>
  )
}
