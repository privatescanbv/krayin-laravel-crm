import { useMemo, useState } from 'react'
import { Icon } from '@/ontwerp/Icon'
import { useTaal } from '@/i18n/taalContext'

const FAQ_NL = [
  {
    q: 'Hoe wijzig ik mijn afspraak?',
    a: 'Afspraak wijzigen of annuleren is in deze versie niet mogelijk via het portaal. Neem contact op met het zorgteam via de belkaarten hiernaast.',
  },
  {
    q: 'Waar vind ik mijn factuur?',
    a: 'Facturen staan onder Bestanden, categorie Financieel.',
  },
  {
    q: 'Is dit portaal voor spoedgevallen?',
    a: 'Nee. Bel bij spoed 112 of je huisartsenpost. Dit portaal is alleen voor niet-urgente zorgzaken.',
  },
  {
    q: 'Hoe deel ik documenten met mijn huisarts?',
    a: 'Delen van documenten is nog niet beschikbaar tot de daarvoor benodigde CRM-onderdelen live zijn.',
  },
]

const FAQ_EN = [
  {
    q: 'How do I change my appointment?',
    a: 'Changing or cancelling an appointment is not possible in this version of the portal. Contact the care team using the call cards.',
  },
  {
    q: 'Where can I find my invoice?',
    a: 'Invoices are under Files, category Financial.',
  },
  {
    q: 'Is this portal for emergencies?',
    a: 'No. In an emergency call 112 or your GP out-of-hours service. This portal is only for non-urgent care matters.',
  },
  {
    q: 'How do I share documents with my GP?',
    a: 'Sharing documents is not available until the required CRM components are live.',
  },
]

const BEL = [
  {
    merk: 'Privatescan',
    nummer: '+31 88 123 4500',
    uren: 'Ma–vr 08:00–17:00',
  },
  {
    merk: 'Herniapoli',
    nummer: '+31 88 123 4600',
    uren: 'Ma–vr 08:30–17:00',
  },
]

export function HelpPagina() {
  const { t, taal } = useTaal()
  const [open, setOpen] = useState<number | null>(0)
  const [zoek, setZoek] = useState('')
  const faq = taal === 'en' ? FAQ_EN : FAQ_NL
  const gefilterd = useMemo(() => {
    const q = zoek.trim().toLowerCase()
    if (!q) return faq.map((item, i) => ({ item, i }))
    return faq
      .map((item, i) => ({ item, i }))
      .filter(({ item }) => `${item.q} ${item.a}`.toLowerCase().includes(q))
  }, [faq, zoek])

  return (
    <div>
      <h1 className="pagina-titel pagina-titel--sm">{t.help.titel}</h1>
      <p className="pagina-lead pagina-lead--kort">{t.help.lead}</p>

      <div className="spoedstrip" role="note">
        <Icon name="alert" size={18} />
        <span>
          <strong>{t.help.spoedTitel}</strong> {t.help.spoedTekst}
        </span>
      </div>

      <div className="help-layout">
        <section className="help-faq">
          <h2 className="sectie-titel sectie-titel--panel">{t.help.faqTitel}</h2>
          <div className="veld">
            <label htmlFor="help-zoek">{t.help.zoeken}</label>
            <input
              id="help-zoek"
              type="search"
              value={zoek}
              onChange={(e) => setZoek(e.target.value)}
            />
          </div>
          {gefilterd.length === 0 ? (
            <p role="status">{t.help.geenResultaat}</p>
          ) : (
            gefilterd.map(({ item, i }) => {
              const expanded = open === i
              return (
                <div key={item.q} className="faq-rij">
                  <button
                    type="button"
                    className="faq-rij__btn"
                    aria-expanded={expanded}
                    onClick={() => setOpen(expanded ? null : i)}
                  >
                    <Icon name="chevron" size={16} />
                    {item.q}
                  </button>
                  {expanded ? <div className="faq-rij__antwoord">{item.a}</div> : null}
                </div>
              )
            })
          )}
        </section>

        <aside className="help-contact">
          <h2 className="sectie-titel sectie-titel--panel">{t.help.belOns}</h2>
          {BEL.map((b) => (
            <a
              key={b.merk}
              className="bel-kaart"
              href={`tel:${b.nummer.replace(/\s/g, '')}`}
            >
              <span className="bel-blok__icoon" aria-hidden>
                <Icon name="phone" size={18} />
              </span>
              <span>
                <span className="bel-kaart__merk">{b.merk}</span>
                <div className="bel-kaart__nr">{b.nummer}</div>
                <div className="bel-kaart__uren">{b.uren}</div>
              </span>
            </a>
          ))}
          <div style={{ borderTop: '1px solid #F3F3F0', paddingTop: 14 }}>
            <p className="rij-lijst__meta">E-mailcontact is nog niet beschikbaar.</p>
          </div>
        </aside>
      </div>
    </div>
  )
}
