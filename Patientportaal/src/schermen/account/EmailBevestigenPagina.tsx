import { useEffect, useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { krijgCrm } from '@/api'
import { ApiFout } from '@/api/httpClient'
import { useAuth } from '@/auth/useAuth'

let bevestigToken = ''

export function EmailBevestigenPagina() {
  const [params] = useSearchParams()
  const uitQuery = params.get('token')?.trim() || ''
  if (uitQuery) bevestigToken = uitQuery
  const { logout } = useAuth()
  const [status, setStatus] = useState<'bezig' | 'klaar' | 'fout'>('bezig')
  const [melding, setMelding] = useState('')

  useEffect(() => {
    if (!params.get('token')) return
    const schoon = new URL(window.location.href)
    schoon.searchParams.delete('token')
    window.history.replaceState(null, '', schoon.pathname)
  }, [params])

  useEffect(() => {
    if (!bevestigToken) {
      setStatus('fout')
      setMelding('De bevestigingslink is onvolledig.')
      return
    }
    void krijgCrm()
      .bevestigEmailWijziging(bevestigToken)
      .then(async () => {
        setStatus('klaar')
        await logout()
      })
      .catch((err: unknown) => {
        setStatus('fout')
        setMelding(err instanceof ApiFout ? err.message : 'Bevestigen is niet gelukt.')
      })
  }, [logout])

  return (
    <div className="status-scherm">
      <div className="panel u-max-w-md">
        <h1 className="pagina-titel">E-mailadres bevestigen</h1>
        {status === 'bezig' ? <p>Bezig met bevestigen.</p> : null}
        {status === 'klaar' ? <p>Het loginadres is gewijzigd. Log opnieuw in met het nieuwe adres.</p> : null}
        {status === 'fout' ? <p className="veld__fout">{melding}</p> : null}
      </div>
    </div>
  )
}
