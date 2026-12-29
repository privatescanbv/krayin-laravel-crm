/**
 * Authenticatiecontext: Keycloak PKCE of veilige mock-stand.
 *
 * Mock werkt uitsluitend in development. Productie met mock toont
 * geen portaal (zie isVeiligeAuthConfiguratie).
 */

import {
  useCallback,
  useEffect,
  useMemo,
  useRef,
  useState,
  type ReactNode,
} from 'react'
import Keycloak from 'keycloak-js'
import {
  isVeiligeAuthConfiguratie,
  leesAuthMode,
  gebruiktDirecteKeycloak,
  leesKeycloakConfig,
  tweeFactorVereist,
} from '@/beveiliging/omgeving'
import { isInternePad, isToegestaneKeycloakUrl } from '@/beveiliging/origins'
import { logVeiligeFout } from '@/beveiliging/fouten'
import {
  accessTokenBijnaVerlopen,
  bewaarTokens,
  heeftGeldigeSessie,
  heeftRefreshCookieVlag,
  leesAccessToken,
  leesTokens,
  wisTokens,
} from './tokenOpslag'
import { wisServiceWorkerCaches, wisSessieGeheugenCaches } from './sessieOpschonen'
import { maakKeycloakZonderWebstorage, wisKeycloakWebstorage } from './geheugenAdapter'
import {
  herstelSessieUitCookie,
  registreerSessieVerlopenHandler,
  vernieuwTokens,
  zorgVoorGeldigAccessToken,
} from './tokenVernieuwen'
import { koppelViaSessie, loginViaSessie, wisRefreshCookie } from './sessieCookie'
import { loginViaKeycloak, logoutViaKeycloak } from './keycloakNative'
import { hadActieveSessie, markeerSessieActief, wisSessieVlag } from './sessieVlag'
import { registreerUnauthorizedHandler, zetCrmPoort } from '@/api/httpClient'
import { wisVoorwaardenCache } from './voorwaardenAkkoord'
import {
  leesTweeFactorStand,
  verifieerTweeFactorCode,
  verstuurTweeFactorCode,
} from './tweeFactor'
import { AuthFout } from './authFout'
import {
  AuthContext,
  type AuthContextWaarde,
  type AuthGebruiker,
  type TweedeFactorStatus,
} from './authTypes'

export type { AuthGebruiker, TweedeFactorStatus, AuthContextWaarde }

/** Alleen in mock-auth: vaste demo-OTP, nooit “elke 6 cijfers”. */
const MOCK_OTP = '246801'
const MOCK_OTP_MAX_POGINGEN = 5
const MOCK_2FA_SLEUTEL = 'pp.mock.2fa'

function mockTweeFactorOk(): boolean {
  try {
    return sessionStorage.getItem(MOCK_2FA_SLEUTEL) === '1'
  } catch {
    return false
  }
}

function zetMockTweeFactor(ok: boolean): void {
  try {
    if (ok) sessionStorage.setItem(MOCK_2FA_SLEUTEL, '1')
    else sessionStorage.removeItem(MOCK_2FA_SLEUTEL)
  } catch {
    /* private mode */
  }
}
const CHECK_SSO_TIMEOUT_MS = 4_000

const MOCK_GEBRUIKER: AuthGebruiker = {
  id: 'kc-demo-patient-1',
  weergaveNaam: 'Sanne de Vries',
  email: 'sanne.devries@voorbeeld.nl',
  initialen: 'SV',
  rollen: ['patient'],
}

function metTimeout<T>(belofte: Promise<T>, ms: number): Promise<T> {
  return new Promise<T>((resolve, reject) => {
    const timer = window.setTimeout(() => {
      reject(new Error('timeout'))
    }, ms)
    belofte.then(
      (waarde) => {
        window.clearTimeout(timer)
        resolve(waarde)
      },
      (fout) => {
        window.clearTimeout(timer)
        reject(fout)
      },
    )
  })
}

export function AuthProvider({ children }: { children: ReactNode }) {
  const [gereed, setGereed] = useState(false)
  const [ingelogd, setIngelogd] = useState(false)
  const [gebruiker, setGebruiker] = useState<AuthGebruiker | null>(null)
  const [tweedeFactor, setTweedeFactor] = useState<TweedeFactorStatus>('niet-nodig')
  const [isMedewerkerImpersonatie] = useState(false)
  const [keycloak, setKeycloak] = useState<Keycloak | null>(null)
  const [sessieVerlopen, setSessieVerlopen] = useState(false)
  const logoutRef = useRef<() => Promise<void>>(async () => undefined)

  const otpGeheugenRef = useRef<string | null>(null)
  const otpPogingenRef = useRef(0)

  const beeindigVerlopenSessie = useCallback(async () => {
    wisTokens()
    wisSessieGeheugenCaches()
    zetCrmPoort(false)
    await wisRefreshCookie()
    setGebruiker(null)
    setIngelogd(false)
    setTweedeFactor('niet-nodig')
    setSessieVerlopen(true)
    otpGeheugenRef.current = null
    otpPogingenRef.current = 0
    zetMockTweeFactor(false)
  }, [])

  const naarInloggen = useCallback(() => {
    wisSessieVlag()
    setSessieVerlopen(false)
  }, [])

  const zetIngelogdeGebruiker = useCallback(async (token: string, rollen?: string[]) => {
    const parsed = leesJwtClaims(token)
    const weergave = String(parsed.name ?? parsed.preferred_username ?? 'Patiënt')
    setGebruiker({
      id: String(parsed.sub ?? ''),
      weergaveNaam: weergave,
      email: String(parsed.email ?? ''),
      initialen: initials(weergave),
      rollen: rollen ?? (Array.isArray(parsed.realm_access?.roles) ? parsed.realm_access.roles : []),
    })
    setIngelogd(true)
    setSessieVerlopen(false)
    if (!tweeFactorVereist()) {
      setTweedeFactor('geverifieerd')
      return
    }
    // Patiëntinhoud pas na tweede factor. Cookie-herstel telt alleen met geldige 2FA-cookie.
    setTweedeFactor('wachtend')
    if (leesAuthMode() === 'keycloak' && (await leesTweeFactorStand())) {
      setTweedeFactor('geverifieerd')
    }
  }, [])

  useEffect(() => {
    zetCrmPoort(tweedeFactor === 'geverifieerd')
  }, [tweedeFactor])

  useEffect(() => {
    registreerSessieVerlopenHandler(() => {
      void beeindigVerlopenSessie()
    })
    registreerUnauthorizedHandler(() => {
      void beeindigVerlopenSessie()
    })
    return () => {
      registreerSessieVerlopenHandler(null)
      registreerUnauthorizedHandler(() => undefined)
    }
  }, [beeindigVerlopenSessie])

  useEffect(() => {
    if (!ingelogd || leesAuthMode() !== 'keycloak') return

    let gestopt = false
    let timer: number | undefined

    const plan = () => {
      if (gestopt) return
      const huidig = leesTokens()
      if (!huidig?.accessToken) return

      if (!huidig.refreshToken || !huidig.expiresAt) {
        if (!huidig.expiresAt) {
          // Zonder expiry: over 4 minuten proberen te vernieuwen of cookie-herstel.
          timer = window.setTimeout(() => {
            void vernieuwTokens().then((ok) => {
              if (gestopt) return
              if (ok) plan()
              else if (!heeftGeldigeSessie()) {
                void beeindigVerlopenSessie()
              } else {
                plan()
              }
            })
          }, 4 * 60_000)
          return
        }
        timer = window.setTimeout(() => {
          if (!gestopt && !heeftGeldigeSessie()) void beeindigVerlopenSessie()
        }, Math.max(1_000, huidig.expiresAt - Date.now()))
        return
      }

      const wacht = Math.max(5_000, huidig.expiresAt - Date.now() - 45_000)
      timer = window.setTimeout(() => {
        void vernieuwTokens().then((ok) => {
          if (gestopt) return
          if (ok) {
            plan()
            return
          }
          // Tijdelijke fout: opnieuw plannen zolang er nog een refresh-pad is.
          if (leesTokens()?.refreshToken || leesTokens()?.heeftRefreshCookie || heeftGeldigeSessie()) {
            timer = window.setTimeout(() => {
              void vernieuwTokens().then((opnieuw) => {
                if (gestopt) return
                if (opnieuw) {
                  plan()
                  return
                }
                if (!heeftGeldigeSessie()) {
                  void beeindigVerlopenSessie()
                } else {
                  plan()
                }
              })
            }, 15_000)
          } else {
            void beeindigVerlopenSessie()
          }
        })
      }, wacht)
    }

    const hervat = () => {
      if (document.visibilityState === 'hidden') return
      void zorgVoorGeldigAccessToken().then(() => {
        if (gestopt) return
        if (!heeftGeldigeSessie()) void beeindigVerlopenSessie()
        else plan()
      })
    }

    plan()
    document.addEventListener('visibilitychange', hervat)
    window.addEventListener('focus', hervat)
    return () => {
      gestopt = true
      if (timer) window.clearTimeout(timer)
      document.removeEventListener('visibilitychange', hervat)
      window.removeEventListener('focus', hervat)
    }
  }, [ingelogd, beeindigVerlopenSessie])

  useEffect(() => {
    let actief = true

    async function init() {
      if (!isVeiligeAuthConfiguratie()) {
        setGereed(true)
        return
      }

      const herstelUitGeheugen = async () => {
        if (!leesAccessToken()) return false
        if (
          accessTokenBijnaVerlopen() &&
          (leesTokens()?.refreshToken || heeftRefreshCookieVlag())
        ) {
          await vernieuwTokens()
        }
        const token = leesAccessToken()
        if (!token || !heeftGeldigeSessie()) return false
        await zetIngelogdeGebruiker(token)
        return true
      }

      const mode = leesAuthMode()
      if (mode === 'mock') {
        if (actief) {
          if (heeftGeldigeSessie()) {
            setGebruiker(MOCK_GEBRUIKER)
            setIngelogd(true)
            setTweedeFactor(!tweeFactorVereist() || mockTweeFactorOk() ? 'geverifieerd' : 'wachtend')
          } else if (hadActieveSessie()) {
            setSessieVerlopen(true)
          }
          setGereed(true)
        }
        return
      }

      if (await herstelUitGeheugen()) {
        if (actief) setGereed(true)
        return
      }

      // F5-herstel via httpOnly refresh-cookie (geen tokens in webstorage).
      // De native APK heeft geen portalcookie; tokens leven alleen in geheugen.
      if (!gebruiktDirecteKeycloak()) {
        try {
          const uitCookie = await herstelSessieUitCookie()
          if (uitCookie && leesAccessToken() && heeftGeldigeSessie()) {
            await zetIngelogdeGebruiker(leesAccessToken()!)
            markeerSessieActief()
            if (actief) setGereed(true)
            return
          }
        } catch {
          logVeiligeFout('auth', 'cookie-herstel')
        }
      }

      const hadSessie = hadActieveSessie()
      // Password-grant heeft geen Keycloak SSO-cookie. Zonder cookie-herstel
      // meteen de verloopmelding tonen i.p.v. eindeloos silent check-sso.
      if (hadSessie && actief) {
        setSessieVerlopen(true)
      }

      const config = leesKeycloakConfig()
      const kc = maakKeycloakZonderWebstorage(Keycloak, {
        url: config.url,
        realm: config.realm,
        clientId: config.clientId,
      })

      try {
        if (!hadSessie) {
          const authenticated = await metTimeout(
            kc.init({
              onLoad: 'check-sso',
              pkceMethod: 'S256',
              checkLoginIframe: false,
              silentCheckSsoRedirectUri: `${window.location.origin}/silent-check-sso.html`,
              silentCheckSsoFallback: false,
              messageReceiveTimeout: CHECK_SSO_TIMEOUT_MS,
              scope: 'openid',
              flow: 'standard',
            }),
            CHECK_SSO_TIMEOUT_MS + 1_500,
          )

          if (!actief) return
          setKeycloak(kc)

          if (authenticated && kc.token && kc.refreshToken) {
            const gekoppeld = await koppelViaSessie(kc.token, kc.refreshToken)
            bewaarTokens({
              accessToken: gekoppeld.accessToken,
              idToken: gekoppeld.idToken ?? kc.idToken,
              expiresAt:
                gekoppeld.expiresAt ??
                (kc.tokenParsed?.exp ? kc.tokenParsed.exp * 1000 : undefined),
              heeftRefreshCookie: true,
            })
            wisKeycloakWebstorage()
            await zetIngelogdeGebruiker(
              gekoppeld.accessToken,
              Array.isArray(kc.realmAccess?.roles) ? kc.realmAccess.roles : [],
            )
            markeerSessieActief()
          }
        } else {
          // Minimale init zonder check-sso (voorkomt hangende iframe).
          await metTimeout(
            kc.init({
              pkceMethod: 'S256',
              checkLoginIframe: false,
              scope: 'openid',
              flow: 'standard',
            }),
            CHECK_SSO_TIMEOUT_MS,
          ).catch(() => undefined)
          if (!actief) return
          setKeycloak(kc)
        }
      } catch {
        logVeiligeFout('auth', 'keycloak-init')
        try {
          setKeycloak(kc)
        } catch {
          /* stil */
        }
      } finally {
        if (actief) {
          if (!heeftGeldigeSessie() && hadActieveSessie()) setSessieVerlopen(true)
          setGereed(true)
        }
      }
    }

    void init()
    return () => {
      actief = false
    }
  }, [zetIngelogdeGebruiker])

  const login = useCallback(
    async (
      redirectPad = '/',
      credentials?: { email: string; wachtwoord: string },
    ) => {
      const pad = isInternePad(redirectPad) ? redirectPad : '/'
      if (leesAuthMode() === 'mock') {
        if (!credentials?.email.trim() || !credentials.wachtwoord) {
          throw new AuthFout('vulBeide')
        }
        bewaarTokens({
          accessToken: 'mock-access-token',
          expiresAt: Date.now() + 8 * 60 * 60 * 1000,
        })
        setGebruiker({
          ...MOCK_GEBRUIKER,
          email: credentials.email.trim(),
          weergaveNaam: credentials.email.trim().split('@')[0] || MOCK_GEBRUIKER.weergaveNaam,
          initialen: initials(
            credentials.email.trim().split('@')[0] || MOCK_GEBRUIKER.weergaveNaam,
          ),
        })
        setIngelogd(true)
        setTweedeFactor(tweeFactorVereist() ? 'wachtend' : 'geverifieerd')
        zetMockTweeFactor(!tweeFactorVereist())
        setSessieVerlopen(false)
        markeerSessieActief()
        return
      }

      // Gebundelde APK: Keycloak rechtstreeks. Web en portal-origin: portalserver, refresh blijft in de cookie.
      if (credentials?.email.trim() && credentials.wachtwoord) {
        let sessie
        try {
          sessie = gebruiktDirecteKeycloak()
            ? await loginViaKeycloak(credentials.email.trim(), credentials.wachtwoord)
            : await loginViaSessie(credentials.email.trim(), credentials.wachtwoord)
        } catch (fout) {
          const code = fout instanceof Error ? fout.message : 'verbinding'
          logVeiligeFout('auth', `login-${code}`)
          throw new AuthFout(code === 'onjuist' ? 'onjuist' : code === 'opnieuw' ? 'opnieuw' : 'verbinding')
        }
        const parsed = leesJwtClaims(sessie.accessToken)
        bewaarTokens({
          accessToken: sessie.accessToken,
          refreshToken:
            'refreshToken' in sessie && typeof sessie.refreshToken === 'string'
              ? sessie.refreshToken
              : undefined,
          idToken: sessie.idToken,
          expiresAt: sessie.expiresAt ?? (parsed.exp ? parsed.exp * 1000 : undefined),
          heeftRefreshCookie: !gebruiktDirecteKeycloak(),
        })
        wisKeycloakWebstorage()
        const weergave = String(
          parsed.name ?? parsed.preferred_username ?? credentials.email.trim(),
        )
        setGebruiker({
          id: String(parsed.sub ?? ''),
          weergaveNaam: weergave,
          email: String(parsed.email ?? credentials.email.trim()),
          initialen: initials(weergave),
          rollen: Array.isArray(parsed.realm_access?.roles) ? parsed.realm_access.roles : [],
        })
        setIngelogd(true)
        setTweedeFactor(tweeFactorVereist() ? 'wachtend' : 'geverifieerd')
        setSessieVerlopen(false)
        markeerSessieActief()
        return
      }

      // Zonder credentials: Keycloak hosted login (PKCE) als fallback.
      if (!keycloak || !isToegestaneKeycloakUrl(leesKeycloakConfig().url)) {
        throw new AuthFout('vulBeide')
      }
      await keycloak.login({
        redirectUri: `${window.location.origin}${pad}`,
        scope: 'openid',
      })
    },
    [keycloak],
  )

  const logout = useCallback(async () => {
    const refresh = leesTokens()?.refreshToken
    wisTokens()
    wisSessieGeheugenCaches()
    wisVoorwaardenCache()
    wisSessieVlag()
    zetCrmPoort(false)
    if (gebruiktDirecteKeycloak() && refresh) await logoutViaKeycloak(refresh)
    else await wisRefreshCookie()
    await wisServiceWorkerCaches()
    setGebruiker(null)
    setIngelogd(false)
    setTweedeFactor('niet-nodig')
    setSessieVerlopen(false)
    otpGeheugenRef.current = null
    otpPogingenRef.current = 0
    zetMockTweeFactor(false)
    window.history.replaceState(null, '', '/auth/uitgelogd')
  }, [])

  logoutRef.current = logout

  const verifieerTweedeFactor = useCallback(async (code: string) => {
    if (otpPogingenRef.current >= MOCK_OTP_MAX_POGINGEN) {
      logVeiligeFout('2fa', 'te-veel-pogingen')
      await logoutRef.current()
      return false
    }
    if (leesAuthMode() === 'mock') {
      if (code.trim() === MOCK_OTP) {
        otpPogingenRef.current = 0
        zetMockTweeFactor(true)
        setTweedeFactor('geverifieerd')
        return true
      }
      otpPogingenRef.current += 1
      if (otpPogingenRef.current >= MOCK_OTP_MAX_POGINGEN) await logoutRef.current()
      return false
    }
    const ok = await verifieerTweeFactorCode(code)
    if (ok) {
      otpPogingenRef.current = 0
      setTweedeFactor('geverifieerd')
      return true
    }
    otpPogingenRef.current += 1
    if (otpPogingenRef.current >= MOCK_OTP_MAX_POGINGEN) {
      logVeiligeFout('2fa', 'te-veel-pogingen')
      await logoutRef.current()
    }
    return false
  }, [])

  const verzendTweedeFactorCode = useCallback(async (opnieuw = false) => {
    otpPogingenRef.current = 0
    if (leesAuthMode() === 'mock') {
      logVeiligeFout('2fa', 'code-verzonden')
      return true
    }
    const ok = await verstuurTweeFactorCode(opnieuw)
    logVeiligeFout('2fa', ok ? 'code-verzonden' : 'code-niet-verzonden')
    return ok
  }, [])

  const waarde = useMemo<AuthContextWaarde>(
    () => ({
      gereed,
      ingelogd: ingelogd && heeftGeldigeSessie(),
      gebruiker,
      tweedeFactor,
      isMedewerkerImpersonatie,
      login,
      logout,
      sessieVerlopen,
      beeindigVerlopenSessie,
      naarInloggen,
      verifieerTweedeFactor,
      verzendTweedeFactorCode,
      accessToken: leesAccessToken,
    }),
    [
      gereed,
      ingelogd,
      gebruiker,
      tweedeFactor,
      isMedewerkerImpersonatie,
      login,
      logout,
      sessieVerlopen,
      beeindigVerlopenSessie,
      naarInloggen,
      verifieerTweedeFactor,
      verzendTweedeFactorCode,
    ],
  )

  return <AuthContext.Provider value={waarde}>{children}</AuthContext.Provider>
}

function initials(naam: string): string {
  const delen = naam.trim().split(/\s+/).filter(Boolean)
  if (delen.length === 0) return '?'
  if (delen.length === 1) return delen[0]!.slice(0, 2).toUpperCase()
  return `${delen[0]![0] ?? ''}${delen[delen.length - 1]![0] ?? ''}`.toUpperCase()
}

/** Alleen claims lezen — geen verificatie (die doet Keycloak bij uitgifte). */
function leesJwtClaims(token: string): {
  sub?: string
  name?: string
  email?: string
  preferred_username?: string
  exp?: number
  acr?: string | number
  amr?: string[] | string
  realm_access?: { roles?: string[] }
} {
  try {
    const deel = token.split('.')[1]
    if (!deel) return {}
    const json = atob(deel.replace(/-/g, '+').replace(/_/g, '/'))
    return JSON.parse(json) as ReturnType<typeof leesJwtClaims>
  } catch {
    return {}
  }
}

