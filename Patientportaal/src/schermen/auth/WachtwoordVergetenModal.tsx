/**
 * Modal: wachtwoord vergeten.
 * Toont altijd dezelfde bevestiging (geen e-mail-enumeratie).
 */

import { useEffect, useId, useRef, useState, type FormEvent } from 'react'
import { krijgCrm } from '@/api'
import { Icon } from '@/ontwerp/Icon'
import { useToast } from '@/ontwerp/Toast'
import { valideerEmail } from '@/app/validatie'
import { useTaal } from '@/i18n/taalContext'
import { vertaalBekendeMelding } from '@/i18n/vertaalMelding'

interface Props {
  open: boolean
  startEmail?: string
  onSluit: () => void
}

export function WachtwoordVergetenModal({ open, startEmail = '', onSluit }: Props) {
  const { t } = useTaal()
  const toast = useToast()
  const titelId = useId()
  const tekstId = useId()
  const emailFoutId = useId()
  const emailRef = useRef<HTMLInputElement>(null)
  const [email, setEmail] = useState(startEmail)
  const [bezig, setBezig] = useState(false)
  const [verzonden, setVerzonden] = useState(false)
  const [emailFout, setEmailFout] = useState<string | undefined>()
  const [formFout, setFormFout] = useState('')
  const [aangeraakt, setAangeraakt] = useState(false)

  useEffect(() => {
    if (!open) return
    setEmail(startEmail)
    setVerzonden(false)
    setEmailFout(undefined)
    setFormFout('')
    setBezig(false)
    setAangeraakt(false)
    const timer = window.setTimeout(() => emailRef.current?.focus(), 50)

    function opToets(e: KeyboardEvent) {
      if (e.key === 'Escape' && !bezig) onSluit()
    }
    document.addEventListener('keydown', opToets)
    const vorige = document.body.style.overflow
    document.body.style.overflow = 'hidden'
    return () => {
      window.clearTimeout(timer)
      document.removeEventListener('keydown', opToets)
      document.body.style.overflow = vorige
    }
  }, [open, startEmail, bezig, onSluit])

  if (!open) return null

  const toonEmailFout = Boolean(aangeraakt && emailFout)

  async function indienen(e: FormEvent) {
    e.preventDefault()
    setFormFout('')
    setAangeraakt(true)
    const fout = valideerEmail(email)
    setEmailFout(fout)
    if (fout) return

    setBezig(true)
    try {
      await krijgCrm().wachtwoordVergeten(email.trim())
    } catch {
      /* Zelfde bevestiging bij succes en fout, zodat accounts niet te onderscheiden zijn. */
    } finally {
      setVerzonden(true)
      toast.succes(t.vergeten.succes)
      setBezig(false)
    }
  }

  return (
    <div
      className="bevestig-overlay"
      role="presentation"
      onClick={() => {
        if (!bezig) onSluit()
      }}
    >
      <div
        className="bevestig-dialog"
        role="dialog"
        aria-modal="true"
        aria-labelledby={titelId}
        aria-describedby={tekstId}
        onClick={(e) => e.stopPropagation()}
      >
        <div className="bevestig-dialog__kop">
          <span className="bevestig-dialog__icoon" aria-hidden>
            <Icon name="mail" size={19} />
          </span>
          <button
            type="button"
            className="btn btn--ghost u-btn-compact"
            aria-label={t.gemeenschappelijk.sluiten}
            disabled={bezig}
            onClick={onSluit}
          >
            <Icon name="x" size={17} />
          </button>
        </div>

        <h2 id={titelId}>{t.vergeten.titel}</h2>

        {verzonden ? (
          <>
            <p id={tekstId}>
              {t.vergeten.verzonden}
            </p>
            <div className="bevestig-dialog__acties">
              <button type="button" className="btn btn--primair btn--pill" onClick={onSluit}>
                {t.vergeten.terug}
              </button>
            </div>
          </>
        ) : (
          <form onSubmit={(e) => void indienen(e)} noValidate>
            <p id={tekstId}>
              {t.vergeten.uitleg}
            </p>
            <div className={`veld u-mt-15${toonEmailFout ? ' is-ongeldig' : ''}`}>
              <label htmlFor="forgot-email">{t.vergeten.email}</label>
              <input
                ref={emailRef}
                id="forgot-email"
                type="email"
                autoComplete="email"
                inputMode="email"
                placeholder="naam@voorbeeld.nl"
                value={email}
                aria-invalid={toonEmailFout}
                aria-describedby={toonEmailFout ? emailFoutId : undefined}
                onChange={(e) => {
                  const waarde = e.target.value
                  setEmail(waarde)
                  setFormFout('')
                  if (aangeraakt) setEmailFout(valideerEmail(waarde))
                }}
                onBlur={() => {
                  setAangeraakt(true)
                  setEmailFout(valideerEmail(email))
                }}
                required
              />
              {toonEmailFout ? (
                <p id={emailFoutId} className="veld__fout" role="alert">
                  <span className="veld__fout-icoon" aria-hidden>
                    <Icon name="alert" size={14} />
                  </span>
                  {emailFout ? vertaalBekendeMelding(emailFout, t) : null}
                </p>
              ) : null}
            </div>
            {formFout ? (
              <div className="form-fout" role="alert">
                <span className="form-fout__icoon" aria-hidden>
                  <Icon name="alert" size={18} />
                </span>
                <span>{vertaalBekendeMelding(formFout, t)}</span>
              </div>
            ) : null}
            <div className="bevestig-dialog__acties">
              <button
                type="button"
                className="btn btn--ghost btn--pill"
                disabled={bezig}
                onClick={onSluit}
              >
                {t.gemeenschappelijk.annuleren}
              </button>
              <button type="submit" className="btn btn--primair btn--pill" disabled={bezig}>
                {bezig ? t.gemeenschappelijk.laden : t.vergeten.verstuur}
              </button>
            </div>
          </form>
        )}
      </div>
    </div>
  )
}
