import { AuthProvider } from '@/auth/AuthContext'
import { SessieTimeout } from '@/auth/SessieTimeout'
import { SessieVerlopenModal } from '@/auth/SessieVerlopenModal'
import { ErrorBoundary } from '@/app/ErrorBoundary'
import { AppRouter } from '@/app/router'
import { ThemaProvider } from '@/ontwerp/ThemaProvider'
import { TaalProvider } from '@/i18n/TaalProvider'
import { useTaal } from '@/i18n/taalContext'
import { TaalSync } from '@/i18n/TaalSync'
import { ToastProvider } from '@/ontwerp/Toast'
import { CookieBanner } from '@/schermen/cookies/CookieBanner'
import { isVeiligeAuthConfiguratie } from '@/beveiliging/omgeving'
import { StoringPagina } from '@/schermen/auth/StoringPagina'
import { useEffect } from 'react'
import { BrowserRouter } from 'react-router-dom'
import { activeerBfcacheBescherming } from '@/auth/sessieOpschonen'
import { wisTokens } from '@/auth/tokenOpslag'
import { wisRefreshCookie } from '@/auth/sessieCookie'
function SkipLink() {
  const { t } = useTaal()
  return (
    <a className="skip-link" href="#hoofdinhoud">
      {t.nav.skip}
    </a>
  )
}

export default function App() {
  useEffect(() => {
    return activeerBfcacheBescherming(() => {
      wisTokens()
      void wisRefreshCookie()
      window.location.replace('/')
    })
  }, [])

  if (!isVeiligeAuthConfiguratie()) {
    return <StoringPagina />
  }

  return (
    <ErrorBoundary>
      <BrowserRouter>
        <ThemaProvider>
          <TaalProvider>
            <AuthProvider>
              <ToastProvider>
                <TaalSync />
                <SkipLink />
                <AppRouter />
                <SessieTimeout />
                <SessieVerlopenModal />
                <CookieBanner />
              </ToastProvider>
            </AuthProvider>
          </TaalProvider>
        </ThemaProvider>
      </BrowserRouter>
    </ErrorBoundary>
  )
}
