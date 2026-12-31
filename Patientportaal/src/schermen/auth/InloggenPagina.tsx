import { useEffect, useId, useState, type FormEvent } from 'react'
import { useLocation, useNavigate } from 'react-router-dom'
import { useAuth } from '@/auth/useAuth'
import { isInternePad } from '@/beveiliging/origins'
import { leesAuthMode } from '@/beveiliging/omgeving'
import { valideerEmail, valideerWachtwoord } from '@/app/validatie'
import { Icon } from '@/ontwerp/Icon'
import { TaalKiezer } from '@/ontwerp/TaalKiezer'
import { useToast } from '@/ontwerp/Toast'
import { useTaal } from '@/i18n/taalContext'
import { WachtwoordVergetenModal } from './WachtwoordVergetenModal'
import { AuthFout, type AuthFoutCode } from '@/auth/authFout'
import { vertaalBekendeMelding } from '@/i18n/vertaalMelding'

type VeldFouten = { email?: string; wachtwoord?: string }

export function InloggenPagina() {
  const { login, ingelogd, gereed } = useAuth()
  const { t } = useTaal()
  const toast = useToast()
  const navigate = useNavigate()
  const locatie = useLocation()
  const van = (locatie.state as { van?: string } | null)?.van
  const redirectPad = isInternePad(van ?? '/') ? (van ?? '/') : '/'
  const mock = leesAuthMode() === 'mock'

  const emailFoutId = useId()
  const wachtwoordFoutId = useId()

  const [email, setEmail] = useState('')
  const [wachtwoord, setWachtwoord] = useState('')
  const [toonWachtwoord, setToonWachtwoord] = useState(false)
  const [bezig, setBezig] = useState(false)
  const [veldFouten, setVeldFouten] = useState<VeldFouten>({})
  const [formFout, setFormFout] = useState<AuthFoutCode | ''>('')
  const [vergetenOpen, setVergetenOpen] = useState(false)
  const [aangeraakt, setAangeraakt] = useState<Record<string, boolean>>({})

  useEffect(() => {
    if (gereed && ingelogd) {
      navigate(redirectPad, { replace: true })
    }
  }, [gereed, ingelogd, navigate, redirectPad])

  function markeer(veld: keyof VeldFouten) {
    setAangeraakt((v) => ({ ...v, [veld]: true }))
  }

  function controleer(velden?: Partial<{ email: string; wachtwoord: string }>): VeldFouten {
    const e = velden?.email ?? email
    const w = velden?.wachtwoord ?? wachtwoord
    return {
      email: valideerEmail(e),
      wachtwoord: valideerWachtwoord(w),
    }
  }

  function toonVeldFout(veld: keyof VeldFouten, fouten: VeldFouten = veldFouten) {
    return Boolean(aangeraakt[veld] && fouten[veld])
  }

  async function startKeycloak() {
    setFormFout('')
    setBezig(true)
    try {
      await login(redirectPad)
    } catch (err) {
      const code: AuthFoutCode = err instanceof AuthFout ? err.code : 'opnieuw'
      setFormFout(code)
      toast.fout(t.auth[code])
      setBezig(false)
    }
  }

  async function indienen(e: FormEvent) {
    e.preventDefault()
    setFormFout('')
    setAangeraakt({ email: true, wachtwoord: true })
    const fouten = controleer()
    setVeldFouten(fouten)
    if (fouten.email || fouten.wachtwoord) {
      return
    }

    setBezig(true)
    try {
      await login(redirectPad, { email: email.trim(), wachtwoord })
      toast.succes(t.login.succes)
      navigate(redirectPad, { replace: true })
    } catch (err) {
      const code: AuthFoutCode = err instanceof AuthFout ? err.code : 'opnieuw'
      setFormFout(code)
      toast.fout(t.auth[code])
    } finally {
      setBezig(false)
    }
  }

  return (
    <div className="auth-scherm">
      <TaalKiezer />
      <div className="auth-kaart auth-kaart--login">
        <div className="auth-kaart__logos">
          <img src="/merken/privatescan-logo.png" alt="Privatescan" />
          <span aria-hidden />
          <img src="/merken/herniapoli-logo.svg" alt="Herniapoli" />
        </div>

        <h1>{t.login.titel}</h1>
        <p className="auth-kaart__sub">{mock ? t.login.sub : t.login.pkceSub}</p>
        {mock ? (
          <form className="auth-form" onSubmit={(e) => void indienen(e)} noValidate>
            <div className={`veld${toonVeldFout('email') ? ' is-ongeldig' : ''}`}>
              <label htmlFor="login-email">{t.login.email}</label>
              <input
                id="login-email"
                type="email"
                autoComplete="username"
                inputMode="email"
                value={email}
                onChange={(e) => {
                  setEmail(e.target.value)
                  setVeldFouten((f) => ({ ...f, email: undefined }))
                }}
                onBlur={() => {
                  markeer('email')
                  setVeldFouten((f) => ({ ...f, email: valideerEmail(email) }))
                }}
                aria-invalid={toonVeldFout('email')}
                aria-describedby={toonVeldFout('email') ? emailFoutId : undefined}
                required
              />
              {toonVeldFout('email') ? (
                <p id={emailFoutId} className="veld__fout" role="alert">
                  <span className="veld__fout-icoon" aria-hidden>
                    <Icon name="alert" size={14} />
                  </span>
                  {veldFouten.email ? vertaalBekendeMelding(veldFouten.email, t) : null}
                </p>
              ) : null}
            </div>

            <div className={`veld${toonVeldFout('wachtwoord') ? ' is-ongeldig' : ''}`}>
              <label htmlFor="login-wachtwoord">{t.login.wachtwoord}</label>
              <div className="auth-form__wachtwoord">
                <input
                  id="login-wachtwoord"
                  type={toonWachtwoord ? 'text' : 'password'}
                  autoComplete="current-password"
                  value={wachtwoord}
                  onChange={(e) => {
                    setWachtwoord(e.target.value)
                    setVeldFouten((f) => ({ ...f, wachtwoord: undefined }))
                  }}
                  onBlur={() => {
                    markeer('wachtwoord')
                    setVeldFouten((f) => ({ ...f, wachtwoord: valideerWachtwoord(wachtwoord) }))
                  }}
                  aria-invalid={toonVeldFout('wachtwoord')}
                  aria-describedby={toonVeldFout('wachtwoord') ? wachtwoordFoutId : undefined}
                  required
                />
                <button
                  type="button"
                  className="auth-form__oog"
                  aria-label={toonWachtwoord ? t.login.wachtwoordVerbergen : t.login.wachtwoordTonen}
                  onClick={() => setToonWachtwoord((v) => !v)}
                >
                  <Icon name={toonWachtwoord ? 'eye-off' : 'eye'} size={18} />
                </button>
              </div>
              {toonVeldFout('wachtwoord') ? (
                <p id={wachtwoordFoutId} className="veld__fout" role="alert">
                  <span className="veld__fout-icoon" aria-hidden>
                    <Icon name="alert" size={14} />
                  </span>
                  {veldFouten.wachtwoord ? vertaalBekendeMelding(veldFouten.wachtwoord, t) : null}
                </p>
              ) : null}
            </div>

            <div className="auth-form__rij">
              <span />
              <button
                type="button"
                className="auth-form__vergeten"
                onClick={() => setVergetenOpen(true)}
              >
                {t.login.vergeten}
              </button>
            </div>

            {formFout ? (
              <div className="form-fout" role="alert">
                <span className="form-fout__icoon" aria-hidden>
                  <Icon name="alert" size={18} />
                </span>
                <span>{t.auth[formFout]}</span>
              </div>
            ) : null}

            <button
              type="submit"
              className="btn btn--primair btn--pill auth-form__submit"
              disabled={bezig}
            >
              {bezig ? t.login.bezig : t.login.submit}
            </button>
          </form>
        ) : (
          <div className="auth-form">
            {formFout ? (
              <div className="form-fout" role="alert">
                <span className="form-fout__icoon" aria-hidden>
                  <Icon name="alert" size={18} />
                </span>
                <span>{t.auth[formFout]}</span>
              </div>
            ) : null}
            <button
              type="button"
              className="btn btn--primair btn--pill auth-form__submit"
              disabled={bezig || !gereed}
              onClick={() => void startKeycloak()}
            >
              {bezig ? t.login.bezig : t.login.submit}
            </button>
            <button
              type="button"
              className="auth-form__vergeten"
              onClick={() => setVergetenOpen(true)}
            >
              {t.login.vergeten}
            </button>
          </div>
        )}
      </div>

      <WachtwoordVergetenModal
        open={vergetenOpen}
        startEmail={email}
        onSluit={() => setVergetenOpen(false)}
      />
    </div>
  )
}
