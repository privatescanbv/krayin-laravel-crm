import { useEffect, useState } from 'react'
import { zoekAdresSuggesties, type AdresSuggestie } from '@/adres/nominatim'
import { Link } from 'react-router-dom'
import { krijgCrm } from '@/api'
import { useCrmQuery } from '@/app/useCrmQuery'
import { StatusWeergave } from '@/ontwerp/StatusWeergave'
import { Icon } from '@/ontwerp/Icon'
import { A11Y_OPEN_EVENT } from '@/ontwerp/ToegankelijkheidModal'
import { useToast } from '@/ontwerp/Toast'
import { WachtwoordSterkteMeter } from '@/ontwerp/WachtwoordSterkteMeter'
import { useTaal } from '@/i18n/taalContext'
import type { Profiel } from '@/api/types'
import { valideerWachtwoord } from '@/app/validatie'
import { haalWachtwoordPolicy, valideerTegenPolicy, type WachtwoordPolicy } from '@/auth/wachtwoordPolicy'
import { formatDatumTijd } from '@/app/datums'

const ONDERDELEN = [
  { to: '/account/notificaties', label: 'Notificaties' },
  { to: '/machtigingen', label: 'Machtigingen' },
  { to: '/adresboek', label: 'Adresboek' },
  { to: '/account/toegang', label: 'Toegang en historie' },
  { to: '/toestemmingen', label: 'Toestemmingen gegevensdeling' },
  { to: '/bestanden/delen', label: 'Documenten delen' },
  { to: '/bestanden/deelhistorie', label: 'Deelhistorie' },
  { to: 'a11y', label: 'Toegankelijkheid' },
  { to: '/juridisch/voorwaarden', label: 'Gebruikersvoorwaarden' },
  { to: '/juridisch/privacy', label: 'Privacybeleid' },
] as const

export function AccountPagina() {
  const { t } = useTaal()
  const crm = krijgCrm()
  const toast = useToast()
  const { data, status, herlaad, foutTekst } = useCrmQuery(() => crm.haalProfiel(), [])
  const [form, setForm] = useState<Profiel | null>(null)
  const [huidigWachtwoord, setHuidigWachtwoord] = useState('')
  const [nieuwWachtwoord, setNieuwWachtwoord] = useState('')
  const [bevestigWachtwoord, setBevestigWachtwoord] = useState('')
  const [wwBezig, setWwBezig] = useState(false)
  const [adresZoek, setAdresZoek] = useState('')
  const [suggesties, setSuggesties] = useState<AdresSuggestie[]>([])
  const [zoekMislukt, setZoekMislukt] = useState(false)
  const [policy, setPolicy] = useState<WachtwoordPolicy>({ beschikbaar: false, regels: [] })
  const [nieuwEmail, setNieuwEmail] = useState('')
  const [emailWachtwoord, setEmailWachtwoord] = useState('')
  const emailWijziging = useCrmQuery(() => crm.haalEmailWijziging(), [])

  useEffect(() => {
    void haalWachtwoordPolicy().then(setPolicy)
  }, [])

  useEffect(() => {
    if (data) setForm(structuredClone(data))
  }, [data])

  useEffect(() => {
    const term = adresZoek.trim()
    if (term.length < 3) {
      setSuggesties([])
      return
    }
    const controller = new AbortController()
    const timer = window.setTimeout(() => {
      void zoekAdresSuggesties(term, controller.signal).then((uitkomst) => {
        if (controller.signal.aborted) return
        setZoekMislukt(!uitkomst.bereikbaar)
        setSuggesties(uitkomst.items)
      })
    }, 350)
    return () => {
      controller.abort()
      window.clearTimeout(timer)
    }
  }, [adresZoek])

  if (status !== 'klaar' || !form) {
    return (
      <StatusWeergave
        status={status === 'klaar' ? 'laden' : status}
        foutTekst={foutTekst}
        onOpnieuw={() => void herlaad()}
      />
    )
  }

  async function opslaan(e: React.FormEvent) {
    e.preventDefault()
    try {
      await crm.werkContactBij({
        telefoons: form!.telefoons,
        adres: form!.adres,
      })
      toast.succes(t.meldingen.contactBijgewerkt)
      void herlaad()
    } catch (err) {
      toast.fout(err instanceof Error ? err.message : t.meldingen.opslaanMislukt)
    }
  }

  async function wijzigWachtwoord(e: React.FormEvent) {
    e.preventDefault()
    const pwFout = valideerTegenPolicy(nieuwWachtwoord, policy) ?? valideerWachtwoord(nieuwWachtwoord)
    if (pwFout) {
      toast.fout(pwFout)
      return
    }
    if (nieuwWachtwoord !== bevestigWachtwoord) {
      toast.fout(t.meldingen.wachtwoordenOngelijk)
      return
    }
    setWwBezig(true)
    try {
      await crm.wijzigWachtwoord(huidigWachtwoord, nieuwWachtwoord)
      setHuidigWachtwoord('')
      setNieuwWachtwoord('')
      setBevestigWachtwoord('')
      toast.succes(t.meldingen.wachtwoordGewijzigd)
    } catch (err) {
      toast.fout(err instanceof Error ? err.message : t.meldingen.wachtwoordWijzigenMislukt)
    } finally {
      setWwBezig(false)
    }
  }

  return (
    <div>
      <h1 className="pagina-titel pagina-titel--sm">{t.account.titel}</h1>
      <p className="pagina-lead pagina-lead--kort">{t.account.lead}</p>

      <div className="account-layout">
        <div className="account-layout__hoofd">
        <form className="panel" onSubmit={(e) => void opslaan(e)}>
          <h2 className="sectie-titel sectie-titel--panel">Persoonlijke gegevens</h2>
          <p className="pagina-lead" style={{ marginBottom: '1rem' }}>
            {t.account.alleenLezen}
          </p>

          <div className="account-readonly">
            <span className="account-readonly__naam">
              {form.aanhef} {form.voornaam} {form.achternaam}
            </span>
            <span className="account-readonly__meta">
              Geboortedatum: {formatDatumTijd(form.geboortedatum)}
            </span>
          </div>

          <h2 className="sectie-titel sectie-titel--panel">Contact</h2>
          <p className="pagina-lead">{t.account.geenVerificatie}</p>
          <div className="veld-grid veld-grid--2">
            <div className="veld">
              <label htmlFor="tel">Telefoon (standaard)</label>
              <input
                id="tel"
                value={form.telefoons[0]?.nummer ?? ''}
                onChange={(e) =>
                  setForm({
                    ...form,
                    telefoons: [{ nummer: e.target.value, standaard: true }],
                  })
                }
              />
            </div>
            <div className="veld">
              <label htmlFor="email">E-mail (standaard)</label>
              <input id="email" type="email" value={form.loginEmail || form.emails[0]?.adres || ''} readOnly />
              <p className="pagina-lead">{t.account.emailAlleenLezen}</p>
            </div>
          </div>

          <h2 className="sectie-titel sectie-titel--panel">Adres</h2>
          <div className="veld">
            <label htmlFor="adres-zoek">{t.account.adresZoeken}</label>
            <input
              id="adres-zoek"
              value={adresZoek}
              autoComplete="off"
              aria-autocomplete="list"
              aria-controls="adres-suggesties"
              onChange={(e) => setAdresZoek(e.target.value)}
            />
            <p className="pagina-lead">{t.account.adresZoekenHint}</p>
            {zoekMislukt ? <p className="veld__fout">{t.account.adresZoekenMislukt}</p> : null}
            {suggesties.length > 0 ? (
              <ul id="adres-suggesties" className="adres-suggesties" aria-label={t.account.adresSuggesties}>
                {suggesties.map((suggestie) => (
                  <li key={suggestie.label}>
                    <button
                      type="button"
                      className="adres-suggesties__item"
                      onClick={() => {
                        setForm({
                          ...form,
                          adres: {
                            ...form.adres,
                            straat: suggestie.straat || form.adres.straat,
                            huisnummer: suggestie.huisnummer || form.adres.huisnummer,
                            toevoeging: suggestie.toevoeging || form.adres.toevoeging,
                            postcode: suggestie.postcode || form.adres.postcode,
                            stad: suggestie.stad || form.adres.stad,
                            land: suggestie.land || form.adres.land,
                          },
                        })
                        setAdresZoek('')
                        setSuggesties([])
                      }}
                    >
                      {suggestie.label}
                    </button>
                  </li>
                ))}
              </ul>
            ) : null}
          </div>
          <div className="veld">
            <label htmlFor="straat">Straat</label>
            <input
              id="straat"
              value={form.adres.straat}
              onChange={(e) =>
                setForm({ ...form, adres: { ...form.adres, straat: e.target.value } })
              }
            />
          </div>
          <div className="veld-grid veld-grid--3">
            <div className="veld">
              <label htmlFor="hnr">Huisnummer</label>
              <input
                id="hnr"
                value={form.adres.huisnummer}
                onChange={(e) =>
                  setForm({ ...form, adres: { ...form.adres, huisnummer: e.target.value } })
                }
              />
            </div>
            <div className="veld">
              <label htmlFor="pc">Postcode</label>
              <input
                id="pc"
                value={form.adres.postcode}
                onChange={(e) =>
                  setForm({ ...form, adres: { ...form.adres, postcode: e.target.value } })
                }
              />
            </div>
            <div className="veld">
              <label htmlFor="stad">Stad</label>
              <input
                id="stad"
                value={form.adres.stad}
                onChange={(e) =>
                  setForm({ ...form, adres: { ...form.adres, stad: e.target.value } })
                }
              />
            </div>
          </div>
          <div className="veld-grid veld-grid--2">
            <div className="veld">
              <label htmlFor="toev">Toevoeging</label>
              <input
                id="toev"
                value={form.adres.toevoeging ?? ''}
                onChange={(e) =>
                  setForm({ ...form, adres: { ...form.adres, toevoeging: e.target.value } })
                }
              />
            </div>
            <div className="veld">
              <label htmlFor="land">Land</label>
              <input
                id="land"
                value={form.adres.land}
                onChange={(e) =>
                  setForm({ ...form, adres: { ...form.adres, land: e.target.value } })
                }
              />
            </div>
          </div>

          <button type="submit" className="btn btn--primair btn--pill btn--sm">
            {t.account.opslaan}
          </button>
        </form>

        <form
          className="panel"
          onSubmit={(e) => {
            e.preventDefault()
            void crm
              .startEmailWijziging(nieuwEmail, emailWachtwoord)
              .then(() => {
                setNieuwEmail('')
                setEmailWachtwoord('')
                toast.succes('Er is een bevestigingslink naar het nieuwe adres gestuurd.')
                void emailWijziging.herlaad()
              })
              .catch((err: unknown) => toast.fout(err instanceof Error ? err.message : t.meldingen.opslaanMislukt))
          }}
        >
          <h2 className="sectie-titel sectie-titel--panel">Loginadres wijzigen</h2>
          <p className="pagina-lead">De link is 24 uur geldig. Na bevestiging moet je opnieuw inloggen.</p>
          {emailWijziging.data?.status === 'pending' ? (
            <p>
              Open verzoek voor een nieuw adres, geldig tot {emailWijziging.data.verlooptOp || 'onbekend'}.{' '}
              <button
                type="button"
                className="btn--link"
                onClick={() => void crm.annuleerEmailWijziging(emailWijziging.data!.id).then(() => emailWijziging.herlaad())}
              >
                Verzoek intrekken
              </button>
            </p>
          ) : null}
          <div className="veld">
            <label htmlFor="nieuw-email">Nieuw e-mailadres</label>
            <input id="nieuw-email" type="email" value={nieuwEmail} onChange={(e) => setNieuwEmail(e.target.value)} required />
          </div>
          <div className="veld">
            <label htmlFor="email-ww">Huidig wachtwoord</label>
            <input
              id="email-ww"
              type="password"
              autoComplete="current-password"
              value={emailWachtwoord}
              onChange={(e) => setEmailWachtwoord(e.target.value)}
              required
            />
          </div>
          <button type="submit" className="btn btn--primair btn--pill btn--sm">
            Wijziging aanvragen
          </button>
        </form>

        <form className="panel" onSubmit={(e) => void wijzigWachtwoord(e)}>
          <h2 className="sectie-titel sectie-titel--panel">Wachtwoord wijzigen</h2>
          <div className="veld">
            <label htmlFor="ww-huidig">Huidig wachtwoord</label>
            <input
              id="ww-huidig"
              type="password"
              autoComplete="current-password"
              value={huidigWachtwoord}
              onChange={(e) => setHuidigWachtwoord(e.target.value)}
              required
            />
          </div>
          <div className="veld-grid veld-grid--2">
            <div className="veld">
              <label htmlFor="ww-nieuw">Nieuw wachtwoord</label>
              <input
                id="ww-nieuw"
                type="password"
                autoComplete="new-password"
                value={nieuwWachtwoord}
                onChange={(e) => setNieuwWachtwoord(e.target.value)}
                aria-describedby={nieuwWachtwoord ? 'ww-nieuw-sterkte' : undefined}
                required
              />
              <WachtwoordSterkteMeter wachtwoord={nieuwWachtwoord} id="ww-nieuw-sterkte" />
              {policy.beschikbaar && policy.regels.length > 0 ? (
                <ul className="ww-eisen">
                  {policy.regels.map((regel) => (
                    <li key={regel}>{regel}</li>
                  ))}
                </ul>
              ) : null}
            </div>
            <div className="veld">
              <label htmlFor="ww-bevestig">Bevestig wachtwoord</label>
              <input
                id="ww-bevestig"
                type="password"
                autoComplete="new-password"
                value={bevestigWachtwoord}
                onChange={(e) => setBevestigWachtwoord(e.target.value)}
                required
              />
            </div>
          </div>
          <button type="submit" className="btn btn--primair btn--pill btn--sm" disabled={wwBezig}>
            {wwBezig ? 'Bezig…' : 'Wachtwoord opslaan'}
          </button>
        </form>
        </div>

        <aside className="panel account-layout__aside" aria-label="Accountonderdelen">
          <h2 className="sectie-titel sectie-titel--panel">Accountonderdelen</h2>
          <nav className="chip-nav">
            {ONDERDELEN.map((item) =>
              item.to === 'a11y' ? (
                <button
                  key={item.to}
                  type="button"
                  className="chip-nav__item"
                  onClick={() => window.dispatchEvent(new Event(A11Y_OPEN_EVENT))}
                >
                  <span>{item.label}</span>
                  <span className="rij-lijst__chevron">
                    <Icon name="chevron" size={16} />
                  </span>
                </button>
              ) : (
                <Link key={item.to} to={item.to} className="chip-nav__item">
                  <span>{item.label}</span>
                  <span className="rij-lijst__chevron">
                    <Icon name="chevron" size={16} />
                  </span>
                </Link>
              ),
            )}
          </nav>
        </aside>
      </div>
    </div>
  )
}
