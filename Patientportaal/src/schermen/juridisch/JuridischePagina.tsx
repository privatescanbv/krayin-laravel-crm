import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { Icon } from '@/ontwerp/Icon'
import { haalDocument, type CookieCategorie, type JuridischBlok } from './inhoud'
import './juridisch.css'

const NAV = [
  { id: 'privacy', label: 'Privacybeleid' },
  { id: 'gegevensverwerking', label: 'Gegevensverwerking' },
  { id: 'cookies', label: 'Cookiebeleid' },
  { id: 'voorwaarden', label: 'Voorwaarden' },
  { id: 'disclaimer', label: 'Disclaimer' },
] as const

function Blokken({ items }: { items: JuridischBlok[] }) {
  return (
    <>
      {items.map((blok) => (
        <section key={blok.titel} className="juridisch-blok">
          <h2>{blok.titel}</h2>
          {blok.alineas.map((tekst, i) => (
            <p key={`${blok.titel}-${i}`}>{tekst}</p>
          ))}
        </section>
      ))}
    </>
  )
}

function CookieAccordeons({ categorieen }: { categorieen: CookieCategorie[] }) {
  const [openId, setOpenId] = useState<string | null>(categorieen[0]?.id ?? null)

  return (
    <div className="juridisch-cookies">
      {categorieen.map((cat) => {
        const open = openId === cat.id
        const badgeUit = cat.badge === 'Niet in gebruik'
        return (
          <div key={cat.id} className={`cookie-acc${open ? ' is-open' : ''}`}>
            <button
              type="button"
              className="cookie-acc__btn"
              aria-expanded={open}
              onClick={() => setOpenId(open ? null : cat.id)}
            >
              <span className="cookie-acc__chevron" aria-hidden>
                <Icon name="chevron" size={16} />
              </span>
              <span className="cookie-acc__titel">{cat.titel}</span>
              {cat.badge ? (
                <span
                  className={`cookie-acc__badge${badgeUit ? ' cookie-acc__badge--uit' : ''}`}
                >
                  {cat.badge}
                </span>
              ) : null}
            </button>
            {open ? (
              <div className="cookie-acc__body">
                <p className="cookie-acc__intro">{cat.intro}</p>
                {cat.cookies.length === 0 ? (
                  <p className="cookie-acc__leeg">
                    Er worden in deze categorie geen cookies geplaatst.
                  </p>
                ) : (
                  cat.cookies.map((c) => (
                    <div key={c.naam} className="cookie-acc__item">
                      <span className="cookie-acc__naam">{c.naam}</span>
                      <div className="cookie-acc__meta">
                        <div>
                          <strong>Doel:</strong> {c.doel}
                        </div>
                        <div>
                          <strong>Type:</strong> {c.type}
                        </div>
                        <div>
                          <strong>Bewaartermijn:</strong> {c.bewaartermijn}
                        </div>
                        <div>
                          <strong>Aanbieder:</strong> {c.aanbieder}
                        </div>
                      </div>
                    </div>
                  ))
                )}
              </div>
            ) : null}
          </div>
        )
      })}
    </div>
  )
}

export function JuridischePagina() {
  const { document: docId = 'privacy' } = useParams()
  const doc = haalDocument(docId)
  const cats = doc.cookieCategorieen
  const laatste = cats && doc.blokken.length > 1 ? doc.blokken.at(-1) : null
  const voorAccordeon = cats
    ? laatste
      ? doc.blokken.slice(0, -1)
      : doc.blokken
    : doc.blokken

  useEffect(() => {
    window.scrollTo({ top: 0, behavior: 'smooth' })
  }, [docId])

  return (
    <div className="juridisch" style={{ padding: '24px 16px', maxWidth: 880, margin: '0 auto' }}>
      <p className="u-mb-1">
        <Link className="link-pijl" to="/">
          ← Terug
        </Link>
      </p>

      <h1 className="pagina-titel pagina-titel--sm">{doc.titel}</h1>
      <p className="pagina-lead juridisch__meta">{doc.lead}</p>

      <nav className="juridisch__nav" aria-label="Juridische documenten">
        {NAV.map((n) => (
          <Link
            key={n.id}
            to={`/juridisch/${n.id}`}
            className={`juridisch__nav-link${docId === n.id ? ' is-actief' : ''}`}
          >
            {n.label}
          </Link>
        ))}
      </nav>

      <div className="panel">
        <Blokken items={voorAccordeon} />

        {cats ? <CookieAccordeons categorieen={cats} /> : null}

        {laatste ? <Blokken items={[laatste]} /> : null}

        <div className="juridisch__acties">
          {doc.id === 'cookies' ? (
            <button
              type="button"
              className="btn btn--primair btn--pill btn--sm"
              onClick={() => document.dispatchEvent(new CustomEvent('pp:cookies-open'))}
            >
              Cookievoorkeuren wijzigen
            </button>
          ) : null}
          {doc.id !== 'privacy' ? (
            <Link className="btn btn--ghost btn--pill btn--sm" to="/juridisch/privacy">
              Privacybeleid
            </Link>
          ) : null}
          <Link className="btn btn--ghost btn--pill btn--sm" to="/help">
            Contact / Help
          </Link>
        </div>
      </div>
    </div>
  )
}
