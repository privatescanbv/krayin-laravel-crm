import { useEffect, useRef } from 'react'
import { useNavigate } from 'react-router-dom'
import { useAuth } from './useAuth'
import { useTaal } from '@/i18n/taalContext'

export function SessieVerlopenModal() {
  const { sessieVerlopen, naarInloggen } = useAuth()
  const { t } = useTaal()
  const navigate = useNavigate()
  const knopRef = useRef<HTMLButtonElement>(null)

  useEffect(() => {
    if (sessieVerlopen) knopRef.current?.focus()
  }, [sessieVerlopen])

  if (!sessieVerlopen) return null

  return (
    <div className="bevestig-overlay sessie-verlopen-overlay" role="presentation">
      <div
        className="bevestig-dialog"
        role="alertdialog"
        aria-modal="true"
        aria-labelledby="sessie-verlopen-titel"
        aria-describedby="sessie-verlopen-tekst"
      >
        <h2 id="sessie-verlopen-titel">{t.meldingen.sessieVerlopen}</h2>
        <p id="sessie-verlopen-tekst">{t.meldingen.sessieVerlopenLead}</p>
        <div className="bevestig-dialog__acties">
          <button
            ref={knopRef}
            type="button"
            className="btn btn--primair btn--pill"
            onClick={() => {
              naarInloggen()
              navigate('/auth/inloggen', { replace: true })
            }}
          >
            {t.meldingen.naarInloggen}
          </button>
        </div>
      </div>
    </div>
  )
}
