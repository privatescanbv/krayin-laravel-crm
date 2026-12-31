/**
 * App-schil: sidebar (desktop) / drawer (mobiel), header.
 * Mobiel/tablet: hamburger + titel + actie-pill, drawer. Geen footer-menu.
 */

import { useEffect, useState } from 'react'
import { Link, NavLink, Outlet, useLocation, useNavigate } from 'react-router-dom'
import { useAuth } from '@/auth/useAuth'
import { krijgCrm } from '@/api'
import { isCrmRateLimited } from '@/api/httpClient'
import { veiligLezen, veiligSchrijven } from '@/beveiliging/opslag'
import {
  BADGES_VERVERS_EVENT,
  HOOFDNAV,
  badgeTekst,
  isActiefPad,
  paginaTitel,
} from './navigatie'
import { Icon } from './Icon'
import { ApiVerbindingBalk } from './ApiVerbindingBalk'
import { MerkLogos } from './MerkLogos'
import { UitloggenModal } from './UitloggenModal'
import {
  A11Y_OPEN_EVENT,
  ToegankelijkheidModal,
} from './ToegankelijkheidModal'
import { useToast } from './Toast'
import { useTaal } from '@/i18n/taalContext'
import { leesDossierKeuze } from '@/api/dossierKeuze'

export function AppSchil() {
  const { gebruiker, logout, isMedewerkerImpersonatie, ingelogd } = useAuth()
  const { t } = useTaal()
  const toast = useToast()
  const locatie = useLocation()
  const navigate = useNavigate()
  const [ingeklapt, setIngeklapt] = useState(
    () => veiligLezen('pp.sidebar.ingeklapt') === '1',
  )
  const [menuOpen, setMenuOpen] = useState(false)
  const [uitloggenOpen, setUitloggenOpen] = useState(false)
  const [uitloggenBezig, setUitloggenBezig] = useState(false)
  const [a11yOpen, setA11yOpen] = useState(false)
  const [badges, setBadges] = useState({ overzicht: 0, berichten: 0 })
  const titel = paginaTitel(locatie.pathname, t.nav)

  useEffect(() => {
    const open = () => setA11yOpen(true)
    window.addEventListener(A11Y_OPEN_EVENT, open)
    return () => window.removeEventListener(A11Y_OPEN_EVENT, open)
  }, [])

  useEffect(() => {
    if (!ingelogd || leesDossierKeuze()) return
    let actief = true
    void krijgCrm()
      .haalPatientContexten()
      .then((contexten) => {
        if (!actief || leesDossierKeuze()) return
        if (contexten.length > 1) navigate('/auth/dossier-kiezen', { replace: true })
        else if (contexten[0]?.relatie === 'gemachtigde' && contexten[0].mandateId && contexten[0].saleId) {
          navigate('/auth/dossier-kiezen', { replace: true })
        }
      })
      .catch(() => undefined)
    return () => {
      actief = false
    }
  }, [ingelogd, navigate])

  useEffect(() => {
    if (!ingelogd) return
    let actief = true
    function laadBadges() {
      // Tijdens CRM-cooldown geen extra /counters — concurreerde met Overzicht (429-storm).
      if (isCrmRateLimited()) return
      const crm = krijgCrm()
      void crm
        .haalCounters()
        .then(async (c) => {
          const documenten = await crm.haalDocumenten().catch(() => null)
          if (!actief) return
          const nieuweDocumenten = documenten
            ? documenten.filter((doc) => doc.ongelezen).length
            : c.documenten
          setBadges({
            berichten: c.berichten,
            overzicht:
              c.afspraken +
              nieuweDocumenten +
              c.berichten +
              (c.formulieren ?? 0) +
              (c.acties ?? 0),
          })
        })
        .catch(() => {
          /* badges optioneel */
        })
    }
    // Eerste fetch uitstellen: Overzicht/pagina krijgt eerst de CRM-slot (snellere F5).
    const start = window.setTimeout(laadBadges, 2_500)
    const timer = window.setInterval(laadBadges, 120_000)
    document.addEventListener(BADGES_VERVERS_EVENT, laadBadges)
    return () => {
      actief = false
      window.clearTimeout(start)
      window.clearInterval(timer)
      document.removeEventListener(BADGES_VERVERS_EVENT, laadBadges)
    }
  }, [ingelogd])

  useEffect(() => {
    setMenuOpen(false)
  }, [locatie.pathname])

  useEffect(() => {
    if (!menuOpen) return
    const vorige = document.body.style.overflow
    document.body.style.overflow = 'hidden'
    function opToets(e: KeyboardEvent) {
      if (e.key === 'Escape') setMenuOpen(false)
    }
    document.addEventListener('keydown', opToets)
    return () => {
      document.body.style.overflow = vorige
      document.removeEventListener('keydown', opToets)
    }
  }, [menuOpen])

  const toggleSidebar = () => {
    setIngeklapt((v) => {
      const next = !v
      veiligSchrijven('pp.sidebar.ingeklapt', next ? '1' : '0')
      return next
    })
  }

  async function bevestigUitloggen() {
    setUitloggenBezig(true)
    try {
      await logout()
      navigate('/auth/uitgelogd', { replace: true })
      toast.succes(t.nav.uitgelogd)
    } finally {
      setUitloggenBezig(false)
      setUitloggenOpen(false)
    }
  }

  function sluitMenu() {
    setMenuOpen(false)
  }

  return (
    <div className={`app-schil${menuOpen ? ' is-menu-open' : ''}`}>
      {menuOpen ? (
        <button
          type="button"
          className="app-schil__scrim"
          aria-label={t.nav.menuSluiten}
          onClick={sluitMenu}
        />
      ) : null}

      <aside
        className={`app-schil__sidebar${ingeklapt ? ' is-ingeklapt' : ''}${menuOpen ? ' is-open' : ''}`}
        aria-label={t.nav.hoofdmenu}
      >
        <div className="app-schil__sidebar-boven">
          <div className="app-schil__sidebar-head">
            <div className="app-schil__merk">
              <span className="app-schil__merk-naam">{t.nav.portaal}</span>
              <button
                type="button"
                className={`btn btn--ghost u-sidebar-toggle app-schil__desktop-only${ingeklapt ? '' : ' is-open'}`}
                aria-label={ingeklapt ? t.nav.menuUitklappen : t.nav.menuInklappen}
                aria-expanded={!ingeklapt}
                onClick={toggleSidebar}
              >
                <Icon name="chevron" size={18} />
              </button>
              <button
                type="button"
                className="btn btn--ghost u-sidebar-toggle app-schil__mob-only"
                aria-label={t.nav.menuSluiten}
                onClick={sluitMenu}
              >
                <Icon name="x" size={18} />
              </button>
            </div>
            <span className="app-schil__lijn" />
          </div>
          <div className="app-schil__nav-spacer" aria-hidden />
          <nav className="nav-desktop">
            {HOOFDNAV.filter((item) => item.id !== 'account').map((item) => {
              const actief = isActiefPad(locatie.pathname, item.pad)
              const navLabel = t.nav[item.id as 'overzicht' | 'afspraken' | 'zorg' | 'dossier' | 'berichten' | 'bestanden' | 'account']
              const label = navLabel ?? item.label
              const badge =
                item.id === 'berichten'
                  ? badges.berichten
                  : item.id === 'overzicht' && badges.overzicht > 0
                    ? badges.overzicht
                    : undefined
              return (
                <NavLink
                  key={item.id}
                  to={item.pad}
                  end={item.pad === '/'}
                  className={`nav-item${actief ? ' is-actief' : ''}`}
                  title={label}
                  onClick={sluitMenu}
                >
                  <span className="nav-item__mark" aria-hidden />
                  <span className="nav-item__icon">
                    <Icon name={item.icoon} size={18} />
                  </span>
                  <span className="nav-item__label">{label}</span>
                  {badge ? (
                    <span
                      className="nav-item__badge"
                      aria-label={
                        item.id === 'berichten'
                          ? t.nav.ongelezenBericht(badge)
                          : t.nav.nieuw(badge)
                      }
                    >
                      {badgeTekst(badge)}
                    </span>
                  ) : null}
                </NavLink>
              )
            })}
          </nav>
        </div>

        <div className="app-schil__sidebar-onder">
          <div className="sidebar-sec">
            <Link to="/help" className="sidebar-sec__item" onClick={sluitMenu}>
              <Icon name="help" size={18} />
              <span>{t.nav.help}</span>
            </Link>
            <button
              type="button"
              className={`sidebar-sec__item${a11yOpen ? ' is-actief' : ''}`}
              aria-expanded={a11yOpen}
              aria-haspopup="dialog"
              onClick={() => {
                setA11yOpen(true)
                sluitMenu()
              }}
            >
              <Icon name="accessibility" size={18} />
              <span>{t.nav.toegankelijkheid}</span>
            </button>
          </div>

          <Link
            to="/account"
            className="sidebar-account"
            title={t.nav.account}
            onClick={sluitMenu}
          >
            <span className="sidebar-account__avatar" aria-hidden>
              {gebruiker?.initialen ?? 'SV'}
            </span>
            <span className="sidebar-account__tekst">
              <span className="sidebar-account__naam">
                {gebruiker?.weergaveNaam ?? 'Sanne de Vries'}
              </span>
              <span className="sidebar-account__sub">{t.nav.account}</span>
            </span>
            <span className="sidebar-account__chevron" aria-hidden>
              <Icon name="chevron" size={15} />
            </span>
          </Link>

          <button
            type="button"
            className="sidebar-sec__item sidebar-sec__item--uitloggen"
            onClick={() => {
              sluitMenu()
              setUitloggenOpen(true)
            }}
          >
            <Icon name="x" size={18} />
            <span>{t.nav.uitloggen}</span>
          </button>

          <MerkLogos variant="sidebar" />
        </div>
      </aside>

      <div className="app-schil__main">
        {isMedewerkerImpersonatie ? (
          <div className="impersonatie-banner" role="status">
            {t.nav.impersonatie}
          </div>
        ) : null}

        <ApiVerbindingBalk />

        {/* Alleen mobiele header — desktop heeft geen topbalk (HTML zijbalk-modus). */}
        <header className="app-header app-header--mob">
          <button
            type="button"
            className="app-header__menu"
            aria-label={t.nav.menuOpenen}
            aria-expanded={menuOpen}
            onClick={() => setMenuOpen(true)}
          >
            <Icon name="menu" size={22} />
          </button>
          <div className="app-header__paginatitel">{titel}</div>
          <div className="app-header__pill">
            <Link
              to="/account/notificaties"
              className="app-header__pill-btn"
              aria-label={t.nav.notificaties}
            >
              <Icon name="bell" size={16} />
            </Link>
            <Link
              to="/account"
              className="app-header__pill-profiel"
              aria-label={t.nav.account}
            >
              <span className="app-header__pill-avatar" aria-hidden>
                {gebruiker?.initialen ?? '?'}
              </span>
            </Link>
          </div>
        </header>

        <main id="hoofdinhoud" className="app-inhoud">
          {leesDossierKeuze()?.soort === 'gemachtigde' ? (
            <p className="inzage-banner" role="status">
              Je bekijkt het dossier van {(leesDossierKeuze() as { naam: string }).naam}.{' '}
              <Link to="/auth/dossier-kiezen">Ander dossier kiezen</Link>
            </p>
          ) : null}
          <Outlet />
        </main>
        <footer className="juridische-voet" aria-label={t.footer.label}>
          <Link to="/juridisch/privacy">{t.footer.privacy}</Link>
          <Link to="/juridisch/gegevensverwerking">{t.footer.gegevensverwerking}</Link>
          <Link to="/juridisch/cookies">{t.footer.cookies}</Link>
          <Link to="/juridisch/disclaimer">{t.footer.disclaimer}</Link>
        </footer>
      </div>

      <UitloggenModal
        open={uitloggenOpen}
        bezig={uitloggenBezig}
        onBevestig={() => void bevestigUitloggen()}
        onAnnuleer={() => {
          if (!uitloggenBezig) setUitloggenOpen(false)
        }}
      />

      <ToegankelijkheidModal
        open={a11yOpen}
        ingeklapt={ingeklapt}
        onSluit={() => setA11yOpen(false)}
      />
    </div>
  )
}
