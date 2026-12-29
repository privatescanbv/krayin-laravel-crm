import { useEffect, useId, useState, type FormEvent } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { krijgCrm } from '@/api'
import { ApiFout } from '@/api/httpClient'
import { valideerWachtwoord } from '@/app/validatie'
import { haalWachtwoordPolicy, valideerTegenPolicy, type WachtwoordPolicy } from '@/auth/wachtwoordPolicy'
import { WachtwoordSterkteMeter } from '@/ontwerp/WachtwoordSterkteMeter'
import { Icon } from '@/ontwerp/Icon'
import { useToast } from '@/ontwerp/Toast'
import { useTaal } from '@/i18n/taalContext'
import { vertaalBekendeMelding } from '@/i18n/vertaalMelding'

/**
 * S-14G Account activeren.
 * De geldigheid van de activatielink (max 24 uur) controleert de API.
 * Token/email/uid blijven in geheugen; de querystring wordt daarna gewist.
 */

type VeldFouten = { wachtwoord?: string; bevestig?: string }

type ActiverenMeta = {
  token: string
  email: string
  keycloakUserId: string
}

let activerenGeheugen: ActiverenMeta | null = null

function leesActiverenMeta(params: URLSearchParams): ActiverenMeta | null {
  const uitQuery = {
    token: params.get('token')?.trim() || '',
    email: params.get('email')?.trim() || '',
    keycloakUserId: (params.get('uid') ?? params.get('user') ?? '').trim(),
  }
  if (uitQuery.token) {
    activerenGeheugen = uitQuery
    return uitQuery
  }
  return activerenGeheugen
}

function wisActiverenMeta() {
  activerenGeheugen = null
}

export function ActiverenPagina() {
  const { t } = useTaal()
  const [params] = useSearchParams()
  const navigate = useNavigate()
  const toast = useToast()
  const crm = krijgCrm()
  const pwFoutId = useId()
  const pw2FoutId = useId()

  const [meta] = useState(() => leesActiverenMeta(params))
  const token = meta?.token ?? ''
  const email = meta?.email ?? ''
  const keycloakUserId = meta?.keycloakUserId ?? ''

  const [wachtwoord, setWachtwoord] = useState('')
  const [bevestig, setBevestig] = useState('')
  const [veldFouten, setVeldFouten] = useState<VeldFouten>({})
  const [aangeraakt, setAangeraakt] = useState<Record<string, boolean>>({})
  const [bezig, setBezig] = useState(false)
  const [formFout, setFormFout] = useState('')
  const [policy, setPolicy] = useState<WachtwoordPolicy>({ beschikbaar: false, regels: [] })

  useEffect(() => {
    void haalWachtwoordPolicy().then(setPolicy)
  }, [])

  // Querystring opschonen na overname in geheugen.
  useEffect(() => {
    if (!params.get('token')) return
    navigate('/auth/activeren', { replace: true })
  }, [params, navigate])

  if (!token) {
    return (
      <div className="auth-scherm">
        <div className="auth-kaart">
          <h1 className="pagina-titel">Activatielink ongeldig</h1>
          <p>Deze link is ongeldig of verlopen. Vraag een nieuwe activatielink aan.</p>
          <div className="auth-kaart__acties">
            <Link className="btn btn--primair" to="/auth/inloggen">
              Naar inloggen
            </Link>
          </div>
        </div>
      </div>
    )
  }

  function markeer(veld: keyof VeldFouten) {
    setAangeraakt((v) => ({ ...v, [veld]: true }))
  }

  function controleer(waarden?: Partial<{ wachtwoord: string; bevestig: string }>): VeldFouten {
    const w = waarden?.wachtwoord ?? wachtwoord
    const b = waarden?.bevestig ?? bevestig
    const pwFout =
      valideerTegenPolicy(w, policy, { email }) ?? (w ? undefined : valideerWachtwoord(w))
    let bevestigFout = valideerWachtwoord(b)
    if (!bevestigFout && w !== b) {
      bevestigFout = t.meldingen.wachtwoordenOngelijk
    }
    return { wachtwoord: pwFout, bevestig: bevestigFout }
  }

  function toonVeldFout(veld: keyof VeldFouten, fouten: VeldFouten = veldFouten) {
    return Boolean(aangeraakt[veld] && fouten[veld])
  }

  async function indienen(e: FormEvent) {
    e.preventDefault()
    setFormFout('')
    setAangeraakt({ wachtwoord: true, bevestig: true })
    const fouten = controleer()
    setVeldFouten(fouten)
    if (fouten.wachtwoord || fouten.bevestig) return

    setBezig(true)
    try {
      await crm.activeerAccount(
        token,
        wachtwoord,
        email && keycloakUserId ? { email, keycloakUserId } : undefined,
      )
      wisActiverenMeta()
      toast.succes(t.meldingen.activerenSucces)
      navigate('/auth/voorwaarden')
    } catch (err) {
      const tekst =
        err instanceof ApiFout ? err.message : t.meldingen.activerenMislukt
      setFormFout(tekst)
      toast.fout(tekst)
    } finally {
      setBezig(false)
    }
  }

  return (
    <div className="auth-scherm">
      <form className="auth-kaart" onSubmit={(e) => void indienen(e)} noValidate>
        <h1 className="pagina-titel">Account activeren</h1>
        <p className="pagina-lead">Stel een wachtwoord in om uw account te activeren.</p>

        <div className={`veld${toonVeldFout('wachtwoord') ? ' is-ongeldig' : ''}`}>
          <label htmlFor="pw">Wachtwoord</label>
          <input
            id="pw"
            type="password"
            autoComplete="new-password"
            value={wachtwoord}
            aria-invalid={toonVeldFout('wachtwoord')}
            aria-describedby={toonVeldFout('wachtwoord') ? pwFoutId : undefined}
            onChange={(e) => {
              const waarde = e.target.value
              setWachtwoord(waarde)
              if (aangeraakt.wachtwoord || aangeraakt.bevestig) {
                setVeldFouten(controleer({ wachtwoord: waarde }))
              }
            }}
            onBlur={() => {
              markeer('wachtwoord')
              setVeldFouten(controleer())
            }}
            required
          />
          <WachtwoordSterkteMeter wachtwoord={wachtwoord} id="pw-sterkte" />
          {policy.beschikbaar && policy.regels.length > 0 ? (
            <ul className="ww-eisen">
              {policy.regels.map((regel) => (
                <li key={regel}>{regel}</li>
              ))}
            </ul>
          ) : null}
          {toonVeldFout('wachtwoord') ? (
            <p id={pwFoutId} className="veld__fout">
              {veldFouten.wachtwoord ? vertaalBekendeMelding(veldFouten.wachtwoord, t) : null}
            </p>
          ) : null}
        </div>

        <div className={`veld${toonVeldFout('bevestig') ? ' is-ongeldig' : ''}`}>
          <label htmlFor="pw2">Bevestig wachtwoord</label>
          <div className="auth-form__wachtwoord">
            <input
              id="pw2"
              type="password"
              autoComplete="new-password"
              value={bevestig}
              aria-invalid={toonVeldFout('bevestig')}
              aria-describedby={toonVeldFout('bevestig') ? pw2FoutId : undefined}
              onChange={(e) => {
                const waarde = e.target.value
                setBevestig(waarde)
                if (aangeraakt.bevestig) {
                  setVeldFouten(controleer({ bevestig: waarde }))
                }
              }}
              onBlur={() => {
                markeer('bevestig')
                setVeldFouten(controleer())
              }}
              required
            />
            <span className="auth-form__oog" aria-hidden>
              <Icon name="eye" size={16} />
            </span>
          </div>
          {toonVeldFout('bevestig') ? (
            <p id={pw2FoutId} className="veld__fout">
              {veldFouten.bevestig ? vertaalBekendeMelding(veldFouten.bevestig, t) : null}
            </p>
          ) : null}
        </div>

        {formFout ? <p className="veld__fout">{vertaalBekendeMelding(formFout, t)}</p> : null}

        <button type="submit" className="btn btn--primair auth-form__submit" disabled={bezig}>
          {bezig ? 'Bezig…' : 'Account activeren'}
        </button>
      </form>
    </div>
  )
}
