/**
 * Cookievoorkeuren — MediaMarkt-achtige lagen, medisch gericht.
 * Geen marketingcookies; medische gegevens zitten nooit in cookies.
 */

import { useEffect, useId, useState } from 'react'
import { Link } from 'react-router-dom'
import { Icon } from '@/ontwerp/Icon'
import { veiligLezen, veiligSchrijven } from '@/beveiliging/opslag'
import { useTaal } from '@/i18n/taalContext'
import './cookie-banner.css'

export type CookieKeuze = {
  noodzakelijk: true
  voorkeuren: boolean
  statistiek: boolean
}

const STANDAARD: CookieKeuze = {
  noodzakelijk: true,
  voorkeuren: false,
  statistiek: false,
}

function leesKeuze(): CookieKeuze | null {
  const raw = veiligLezen('pp.cookies.keuze')
  if (!raw) return null
  try {
    const parsed = JSON.parse(raw) as Partial<CookieKeuze>
    if (typeof parsed.voorkeuren === 'boolean' && typeof parsed.statistiek === 'boolean') {
      return {
        noodzakelijk: true,
        voorkeuren: parsed.voorkeuren,
        statistiek: parsed.statistiek,
      }
    }
  } catch {
    /* legacy string-waarden */
  }
  if (raw === 'met-functioneel' || raw === 'alles') {
    return { noodzakelijk: true, voorkeuren: true, statistiek: raw === 'alles' }
  }
  if (raw === 'alleen-noodzakelijk') {
    return { ...STANDAARD }
  }
  return STANDAARD
}

export function CookieBanner() {
  const { t } = useTaal()
  const titelId = useId()
  const opgeslagen = leesKeuze()
  const [open, setOpen] = useState(() => !opgeslagen)
  const [detail, setDetail] = useState(false)
  const [voorkeuren, setVoorkeuren] = useState(opgeslagen?.voorkeuren ?? false)
  const [statistiek, setStatistiek] = useState(opgeslagen?.statistiek ?? false)

  useEffect(() => {
    const openHandler = () => {
      const huidig = leesKeuze()
      setVoorkeuren(huidig?.voorkeuren ?? false)
      setStatistiek(huidig?.statistiek ?? false)
      setDetail(true)
      setOpen(true)
    }
    document.addEventListener('pp:cookies-open', openHandler)
    return () => document.removeEventListener('pp:cookies-open', openHandler)
  }, [])

  if (!open) return null

  function opslaan(keuze: CookieKeuze) {
    veiligSchrijven('pp.cookies.keuze', JSON.stringify(keuze))
    veiligSchrijven('pp.cookies.ts', new Date().toISOString())
    setOpen(false)
    setDetail(false)
  }

  return (
    <div className="cookie-banner" role="presentation">
      <div
        className="cookie-banner__kaart"
        role="dialog"
        aria-modal="true"
        aria-labelledby={titelId}
      >
        <div className="cookie-banner__kop">
          <span className="cookie-banner__merk" aria-hidden>
            <Icon name="info" size={18} />
          </span>
          <div>
            <h2 id={titelId} className="cookie-banner__titel">
              {t.cookies.titel}
            </h2>
            <p className="cookie-banner__lead">
              {t.cookies.lead}
            </p>
          </div>
        </div>

        {!detail ? (
          <>
            <ul className="cookie-banner__punten">
              <li>
                <Icon name="check" size={15} />
                {t.cookies.puntNodig}
              </li>
              <li>
                <Icon name="check" size={15} />
                {t.cookies.puntOptioneel}
              </li>
              <li>
                <Icon name="check" size={15} />
                {t.cookies.puntGeenAds}
              </li>
            </ul>

            <div className="cookie-banner__acties">
              <button
                type="button"
                className="btn btn--primair btn--pill cookie-banner__btn"
                onClick={() =>
                  opslaan({ noodzakelijk: true, voorkeuren: true, statistiek: true })
                }
              >
                {t.cookies.alles}
              </button>
              <button
                type="button"
                className="btn btn--ghost btn--pill cookie-banner__btn"
                onClick={() => opslaan({ ...STANDAARD })}
              >
                {t.cookies.alleenNodig}
              </button>
            </div>

            <button
              type="button"
              className="cookie-banner__link-btn"
              onClick={() => setDetail(true)}
            >
              {t.cookies.aanpassen}
              <Icon name="arrow-right" size={14} />
            </button>
          </>
        ) : (
          <>
            <p className="cookie-banner__detail-intro">
              {t.cookies.detailIntro}
            </p>

            <div className="cookie-banner__cats">
              <div className="cookie-cat">
                <div className="cookie-cat__rij">
                  <div className="cookie-cat__tekst">
                    <span className="cookie-cat__naam">{t.cookies.noodzakelijk}</span>
                    <span className="cookie-cat__badge">{t.cookies.altijdAan}</span>
                  </div>
                  <span className="cookie-toggle is-vast" aria-hidden>
                    <span className="cookie-toggle__knop" />
                  </span>
                </div>
                <p className="cookie-cat__uitleg">
                  {t.cookies.noodzakelijkUitleg}
                </p>
              </div>

              <div className="cookie-cat">
                <div className="cookie-cat__rij">
                  <div className="cookie-cat__tekst">
                    <span className="cookie-cat__naam">{t.cookies.voorkeuren}</span>
                  </div>
                  <button
                    type="button"
                    className={`cookie-toggle${voorkeuren ? ' is-aan' : ''}`}
                    role="switch"
                    aria-checked={voorkeuren}
                    aria-label={t.cookies.voorkeuren}
                    onClick={() => setVoorkeuren((v) => !v)}
                  >
                    <span className="cookie-toggle__knop" />
                  </button>
                </div>
                <p className="cookie-cat__uitleg">
                  {t.cookies.voorkeurenUitleg}
                </p>
              </div>

              <div className="cookie-cat">
                <div className="cookie-cat__rij">
                  <div className="cookie-cat__tekst">
                    <span className="cookie-cat__naam">{t.cookies.statistiek}</span>
                  </div>
                  <button
                    type="button"
                    className={`cookie-toggle${statistiek ? ' is-aan' : ''}`}
                    role="switch"
                    aria-checked={statistiek}
                    aria-label={t.cookies.statistiek}
                    onClick={() => setStatistiek((v) => !v)}
                  >
                    <span className="cookie-toggle__knop" />
                  </button>
                </div>
                <p className="cookie-cat__uitleg">
                  {t.cookies.statistiekUitleg}
                </p>
              </div>

              <div className="cookie-cat cookie-cat--uit">
                <div className="cookie-cat__rij">
                  <div className="cookie-cat__tekst">
                    <span className="cookie-cat__naam">{t.cookies.marketing}</span>
                    <span className="cookie-cat__badge cookie-cat__badge--uit">
                      {t.cookies.nietInGebruik}
                    </span>
                  </div>
                </div>
                <p className="cookie-cat__uitleg">
                  {t.cookies.marketingUitleg}
                </p>
              </div>
            </div>

            <div className="cookie-banner__acties">
              <button
                type="button"
                className="btn btn--primair btn--pill cookie-banner__btn"
                onClick={() =>
                  opslaan({
                    noodzakelijk: true,
                    voorkeuren,
                    statistiek,
                  })
                }
              >
                {t.cookies.opslaan}
              </button>
              <button
                type="button"
                className="btn btn--ghost btn--pill cookie-banner__btn"
                onClick={() => opslaan({ ...STANDAARD })}
              >
                {t.cookies.alleenNodig}
              </button>
            </div>

            <button
              type="button"
              className="cookie-banner__link-btn"
              onClick={() => setDetail(false)}
            >
              {t.cookies.terug}
            </button>
          </>
        )}

        <p className="cookie-banner__juridisch">
          {t.cookies.meer}{' '}
          <Link to="/juridisch/cookies" onClick={() => setOpen(false)}>
            {t.cookies.cookiebeleid}
          </Link>{' '}
          {t.cookies.en}{' '}
          <Link to="/juridisch/privacy" onClick={() => setOpen(false)}>
            {t.cookies.privacy}
          </Link>
          .
        </p>
      </div>
    </div>
  )
}
