/**
 * Routebewaking: zonder sessie en tweede factor geen patiëntinhoud.
 * De URL bepaalt nooit of iemand data mag zien — alleen de sessie-status.
 * Na 2FA blijven voorwaarden verplicht voordat patiëntinhoud zichtbaar is.
 */

import { useEffect, useState, type ReactNode } from 'react'
import { Navigate, Outlet, useLocation } from 'react-router-dom'
import { isVeiligeAuthConfiguratie } from '@/beveiliging/omgeving'
import { useAuth } from './useAuth'
import { LaadIndicator } from '@/ontwerp/LaadIndicator'
import { heeftVoorwaardenAkkoord } from './voorwaardenAkkoord'

/** Cookie-herstel is vaak snel — spinner pas na 500ms. */
const AUTH_LAAD_VERTRAGING_MS = 500

function AuthLaden({ gereed }: { gereed: boolean }) {
  const [toonLaden, setToonLaden] = useState(false)

  useEffect(() => {
    if (gereed) {
      setToonLaden(false)
      return
    }
    const timer = window.setTimeout(() => setToonLaden(true), AUTH_LAAD_VERTRAGING_MS)
    return () => window.clearTimeout(timer)
  }, [gereed])

  return (
    <div className="status-scherm status-scherm--laden" aria-busy="true">
      {toonLaden ? <LaadIndicator /> : null}
    </div>
  )
}

function SessieKern({ children }: { children: ReactNode }) {
  const { gereed, ingelogd, tweedeFactor, sessieVerlopen } = useAuth()
  const locatie = useLocation()

  if (!isVeiligeAuthConfiguratie()) {
    return <Navigate to="/storing" replace />
  }

  if (!gereed) {
    return <AuthLaden gereed={gereed} />
  }

  if (!ingelogd) {
    if (sessieVerlopen) return null
    return <Navigate to="/auth/inloggen" state={{ van: locatie.pathname }} replace />
  }

  if (tweedeFactor === 'wachtend') {
    return <Navigate to="/auth/2fa" replace />
  }

  return <>{children}</>
}

/** Login + 2FA, zonder voorwaarden-gate (juridische teksten, voorwaarden zelf). */
export function SessieRoute() {
  return (
    <SessieKern>
      <Outlet />
    </SessieKern>
  )
}

export function BeschermdeRoute() {
  const { gereed, ingelogd, tweedeFactor, gebruiker } = useAuth()
  const [akkoord, setAkkoord] = useState<boolean | null>(null)

  useEffect(() => {
    if (!gereed || !ingelogd || tweedeFactor === 'wachtend') {
      setAkkoord(null)
      return
    }
    let actief = true
    setAkkoord(null)
    void heeftVoorwaardenAkkoord(gebruiker?.id ?? null).then((ok) => {
      if (actief) setAkkoord(ok)
    })
    return () => {
      actief = false
    }
  }, [gereed, ingelogd, tweedeFactor, gebruiker?.id])

  return (
    <SessieKern>
      {akkoord === null ? (
        <AuthLaden gereed={false} />
      ) : !akkoord ? (
        <Navigate to="/auth/voorwaarden" replace />
      ) : (
        <Outlet />
      )}
    </SessieKern>
  )
}
