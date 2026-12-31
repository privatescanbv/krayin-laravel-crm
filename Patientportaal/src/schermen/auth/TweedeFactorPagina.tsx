import { useEffect, useRef, useState, type FormEvent, type KeyboardEvent } from 'react'
import { Navigate } from 'react-router-dom'
import { useAuth } from '@/auth/useAuth'
import { leesTweeFactorAdres } from '@/auth/tweeFactor'
import { Icon } from '@/ontwerp/Icon'
import { TaalKiezer } from '@/ontwerp/TaalKiezer'
import { useToast } from '@/ontwerp/Toast'
import { useTaal } from '@/i18n/taalContext'

const CODE_LENGTE = 6
const OPNIEUW_WACHT_SEC = 30

function maskeerEmail(email: string): string {
  const schoon = email.trim()
  const at = schoon.indexOf('@')
  if (at < 1 || at === schoon.length - 1) return ''
  return `${schoon[0]}***${schoon.slice(at)}`
}

export function TweedeFactorPagina() {
  const { t } = useTaal()
  const toast = useToast()
  const { gereed, ingelogd, gebruiker, tweedeFactor, verifieerTweedeFactor, verzendTweedeFactorCode, logout } =
    useAuth()
  const [cijfers, setCijfers] = useState<string[]>(() => Array.from({ length: CODE_LENGTE }, () => ''))
  const [fout, setFout] = useState('')
  const [veldFout, setVeldFout] = useState('')
  const [verzendFout, setVerzendFout] = useState(false)
  const [verstuurd, setVerstuurd] = useState(false)
  const [wachtMelding, setWachtMelding] = useState('')
  const [bezig, setBezig] = useState(false)
  const [opnieuwBezig, setOpnieuwBezig] = useState(false)
  const [opnieuwOver, setOpnieuwOver] = useState(0)
  const [adres, setAdres] = useState('')
  const verzondenRef = useRef(false)
  const veldenRef = useRef<Array<HTMLInputElement | null>>([])

  const code = cijfers.join('')

  useEffect(() => {
    if (!ingelogd || tweedeFactor !== 'wachtend' || verzondenRef.current) return
    verzondenRef.current = true
    void leesTweeFactorAdres().then(setAdres)
    void verzendTweedeFactorCode().then((ok) => {
      setVerzendFout(!ok)
      if (ok) {
        setVerstuurd(true)
        setOpnieuwOver(OPNIEUW_WACHT_SEC)
      }
    })
  }, [ingelogd, tweedeFactor, verzendTweedeFactorCode])

  useEffect(() => {
    if (opnieuwOver <= 0) return
    const timer = window.setTimeout(() => setOpnieuwOver((n) => Math.max(0, n - 1)), 1000)
    return () => window.clearTimeout(timer)
  }, [opnieuwOver])

  useEffect(() => {
    if (!ingelogd || tweedeFactor !== 'wachtend') return
    veldenRef.current[0]?.focus()
  }, [ingelogd, tweedeFactor])

  if (gereed && !ingelogd) {
    return <Navigate to="/auth/inloggen" replace />
  }

  if (tweedeFactor === 'geverifieerd' || tweedeFactor === 'niet-nodig') {
    return <Navigate to="/" replace />
  }

  function zetCijfers(vanaf: number, ruw: string) {
    const schoon = ruw.replace(/\D/g, '')
    setVeldFout('')
    setFout('')
    setCijfers((huidig) => {
      const volgende = [...huidig]
      if (!schoon) {
        volgende[vanaf] = ''
        return volgende
      }
      for (let i = 0; i < schoon.length && vanaf + i < CODE_LENGTE; i += 1) {
        volgende[vanaf + i] = schoon[i] ?? ''
      }
      return volgende
    })
    if (!schoon) return
    const volgendeIndex = Math.min(vanaf + schoon.length, CODE_LENGTE - 1)
    veldenRef.current[volgendeIndex]?.focus()
    veldenRef.current[volgendeIndex]?.select()
  }

  function opToets(index: number, e: KeyboardEvent<HTMLInputElement>) {
    if (e.key === 'Backspace' && !cijfers[index] && index > 0) {
      e.preventDefault()
      setCijfers((huidig) => {
        const volgende = [...huidig]
        volgende[index - 1] = ''
        return volgende
      })
      veldenRef.current[index - 1]?.focus()
    }
    if (e.key === 'ArrowLeft' && index > 0) {
      e.preventDefault()
      veldenRef.current[index - 1]?.focus()
    }
    if (e.key === 'ArrowRight' && index < CODE_LENGTE - 1) {
      e.preventDefault()
      veldenRef.current[index + 1]?.focus()
    }
  }

  async function indienen(e: FormEvent) {
    e.preventDefault()
    if (bezig) return
    setWachtMelding('')
    if (code.length !== CODE_LENGTE) {
      setVeldFout(t.tweeFactor.codeVerplicht)
      setFout('')
      const eersteLeeg = cijfers.findIndex((cijfer) => !cijfer)
      veldenRef.current[eersteLeeg < 0 ? 0 : eersteLeeg]?.focus()
      return
    }
    setVeldFout('')
    setFout('')
    setBezig(true)
    try {
      const ok = await verifieerTweedeFactor(code)
      if (!ok) setFout(t.meldingen.tweeFactorOnjuist)
    } finally {
      setBezig(false)
    }
  }

  async function opnieuw() {
    if (opnieuwBezig) return
    if (opnieuwOver > 0) {
      setWachtMelding(t.tweeFactor.wachtOpnieuw(opnieuwOver))
      return
    }
    setOpnieuwBezig(true)
    setVerzendFout(false)
    setVerstuurd(false)
    setWachtMelding('')
    try {
      const ok = await verzendTweedeFactorCode(true)
      setVerzendFout(!ok)
      if (ok) {
        setCijfers(Array.from({ length: CODE_LENGTE }, () => ''))
        setFout('')
        setVeldFout('')
        setVerstuurd(true)
        setOpnieuwOver(OPNIEUW_WACHT_SEC)
        toast.succes(t.tweeFactor.verstuurd)
        veldenRef.current[0]?.focus()
      } else {
        toast.fout(t.meldingen.tweeFactorVerzendMislukt)
      }
    } finally {
      setOpnieuwBezig(false)
    }
  }

  return (
    <div className="auth-scherm">
      <TaalKiezer />
      <div className="auth-kaart auth-kaart--login auth-kaart--2fa">
        <div className="auth-kaart__logos">
          <img src="/merken/privatescan-logo.png" alt="Privatescan" />
          <span aria-hidden />
          <img src="/merken/herniapoli-logo.svg" alt="Herniapoli" />
        </div>

        <h1>{t.tweeFactor.titel}</h1>
        <p className="auth-kaart__sub">{t.tweeFactor.lead}</p>
        {adres || maskeerEmail(gebruiker?.email ?? '') ? (
          <p className="auth-kaart__2fa-adres">
            {t.tweeFactor.naarAdres(adres || maskeerEmail(gebruiker?.email ?? ''))}
          </p>
        ) : null}

        <form className="auth-form" onSubmit={(e) => void indienen(e)}>
          <div className={`veld${veldFout || fout ? ' is-ongeldig' : ''}`}>
            <label htmlFor="otp-0">{t.tweeFactor.code}</label>
            <div className="otp-rij" role="group" aria-label={t.tweeFactor.code} aria-invalid={Boolean(veldFout || fout)}>
              {cijfers.map((cijfer, index) => (
                <input
                  key={index}
                  ref={(el) => {
                    veldenRef.current[index] = el
                  }}
                  id={index === 0 ? 'otp-0' : undefined}
                  className="otp-vak"
                  inputMode="numeric"
                  autoComplete={index === 0 ? 'one-time-code' : 'off'}
                  maxLength={CODE_LENGTE}
                  value={cijfer}
                  disabled={bezig}
                  aria-label={`${t.tweeFactor.code} ${index + 1}`}
                  onChange={(e) => zetCijfers(index, e.target.value)}
                  onKeyDown={(e) => opToets(index, e)}
                  onFocus={(e) => e.currentTarget.select()}
                  onPaste={(e) => {
                    e.preventDefault()
                    zetCijfers(0, e.clipboardData.getData('text'))
                  }}
                />
              ))}
            </div>
          </div>

          {veldFout ? (
            <p className="veld__fout" role="alert">
              <span className="veld__fout-icoon" aria-hidden>
                <Icon name="alert" size={14} />
              </span>
              {veldFout}
            </p>
          ) : null}
          {verzendFout ? (
            <div className="form-fout" role="alert">
              <span className="form-fout__icoon" aria-hidden>
                <Icon name="alert" size={18} />
              </span>
              <span>{t.meldingen.tweeFactorVerzendMislukt}</span>
            </div>
          ) : null}
          {verstuurd && !verzendFout ? (
            <p className="auth-kaart__2fa-ok" role="status">
              {t.tweeFactor.verstuurd}
            </p>
          ) : null}
          {wachtMelding && opnieuwOver > 0 ? (
            <p className="auth-kaart__2fa-ok" role="status">
              {t.tweeFactor.wachtOpnieuw(opnieuwOver)}
            </p>
          ) : null}
          {fout ? (
            <div className="form-fout" role="alert">
              <span className="form-fout__icoon" aria-hidden>
                <Icon name="alert" size={18} />
              </span>
              <span>{fout}</span>
            </div>
          ) : null}

          <button
            type="submit"
            className="btn btn--primair btn--pill auth-form__submit"
            disabled={bezig}
          >
            {bezig ? t.tweeFactor.bezig : t.tweeFactor.bevestigen}
          </button>
        </form>

        <div className="auth-kaart__2fa-acties">
          <button
            type="button"
            className="btn btn--link"
            disabled={opnieuwBezig}
            onClick={() => void opnieuw()}
          >
            {opnieuwBezig ? t.tweeFactor.versturen : t.tweeFactor.opnieuw}
          </button>
          <button type="button" className="btn btn--link" onClick={() => void logout()}>
            {t.tweeFactor.uitloggen}
          </button>
        </div>
      </div>
    </div>
  )
}
