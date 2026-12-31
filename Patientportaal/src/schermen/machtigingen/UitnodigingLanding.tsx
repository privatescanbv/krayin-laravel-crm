/**
 * Uitnodiging bekijken zonder dossiertoegang vóór acceptatie.
 * De ontvanger moet ingelogd zijn met het uitgenodigde e-mailadres.
 */

import { Link, useSearchParams } from 'react-router-dom'
import { useEffect, useState } from 'react'
import { krijgCrm } from '@/api'
import { ApiFout } from '@/api/httpClient'
import { useToast } from '@/ontwerp/Toast'
import { useTaal } from '@/i18n/taalContext'
import { useAuth } from '@/auth/useAuth'

let uitnodigingToken: string | null = null

export function UitnodigingLanding() {
  const { t } = useTaal()
  const { ingelogd } = useAuth()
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
  const [weergave, setWeergave] = useState<{ naam: string; doel: string; rechten: string[]; canAct: boolean } | null>(
    null,
  )

  useEffect(() => {
    if (!params.get('token')) return
    const schoon = new URL(window.location.href)
    schoon.searchParams.delete('token')
    window.history.replaceState(null, '', `${schoon.pathname}${schoon.search}`)
  }, [params])

  useEffect(() => {
    if (!token || !ingelogd) return
    void crm
      .haalUitnodiging(token)
      .then(setWeergave)
      .catch(() => setStatus('ongeldig'))
  }, [crm, ingelogd, token])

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

  if (!ingelogd) {
    return (
      <div className="status-scherm">
        <div className="panel u-max-w-md">
          <h1 className="pagina-titel">Log in om de uitnodiging te openen</h1>
          <p>Gebruik het e-mailadres waarop de uitnodiging is ontvangen.</p>
          <Link className="btn btn--primair" to="/auth/inloggen" state={{ van: '/machtiging/uitnodiging' }}>
            Naar inloggen
          </Link>
        </div>
      </div>
    )
  }

  if (status === 'ongeldig') {
    return (
      <div className="status-scherm">
        <div className="panel u-max-w-md">
          <h1 className="pagina-titel">Uitnodiging niet beschikbaar</h1>
          <p>Deze uitnodiging is verlopen, ingetrokken of al verwerkt. Er is geen dossiertoegang.</p>
          <Link className="btn btn--primair" to="/">
            Naar het portaal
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
              ? 'Na het kiezen van het dossier kun je meekijken.'
              : 'Er is geen dossiertoegang verleend.'}
          </p>
          <Link className="btn btn--primair" to="/auth/dossier-kiezen">
            Verder
          </Link>
        </div>
      </div>
    )
  }

  return (
    <div className="status-scherm">
      <div className="panel u-max-w-lg">
        <h1 className="pagina-titel">Machtigingsuitnodiging</h1>
        <p>Vóór acceptatie heeft u geen dossiertoegang.</p>
        <p>
          <strong>Patiënt:</strong> {weergave?.naam || '…'}
        </p>
        <p>
          <strong>Doel:</strong> {weergave?.doel || '…'}
        </p>
        <p>
          <strong>Rechten:</strong> {(weergave?.rechten ?? []).join(', ') || '…'}
        </p>
        <p>{weergave?.canAct ? 'U mag ook handelen.' : 'U mag alleen meekijken.'}</p>
        <div className="app-header__acties u-flex-start">
          <button type="button" className="btn btn--primair" disabled={bezig || !weergave} onClick={() => void accepteer()}>
            Accepteren
          </button>
          <button type="button" className="btn btn--ghost" disabled={bezig || !weergave} onClick={() => void wijsAf()}>
            Afwijzen
          </button>
        </div>
      </div>
    </div>
  )
}
