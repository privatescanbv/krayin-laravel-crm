import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { krijgCrm } from '@/api'
import { useCrmQuery } from '@/app/useCrmQuery'
import { LaadIndicator } from '@/ontwerp/LaadIndicator'
import { StatusWeergave } from '@/ontwerp/StatusWeergave'
import { useTaal } from '@/i18n/taalContext'
import type { Vertalingen } from '@/i18n'
import {
  formatAankomst,
  formatDatumTijd,
  formatMaandKort,
  formatOverDagen,
  formatWeekdagKort,
} from '@/app/datums'
import { Icon, type IconName } from '@/ontwerp/Icon'
import { EVIDIA_BOCHUM, LocatieModal } from '@/ontwerp/LocatieModal'
import type { OpenActie, Zorgtraject } from '@/api/types'
import { UploadModal, type UploadVoorkeur } from '@/schermen/bestanden/UploadModal'
import { belMerkVoorActies } from '@/zorg/actieChip'
import { veiligLezen, veiligSchrijven } from '@/beveiliging/opslag'

/** Intro-lead zoals patient_desktop/mobile overviewLead. */
function overviewLead(acties: OpenActie[], teksten: Vertalingen['overzicht']): string {
  const n = acties.length
  if (n === 0) {
    return teksten.leadLeeg
  }
  const first = acties[0]!
  const basis = n === 1 ? teksten.leadEen : teksten.leadMeer(n)
  if (first.chipToon === 'urgent') {
    return basis + (n === 1 ? teksten.leadUrgentEen : teksten.leadUrgentMeer)
  }
  if (first.chipToon === 'morgen') {
    return basis + (n === 1 ? teksten.leadMorgenEen : teksten.leadMorgenMeer)
  }
  if (n > 1) {
    return `${basis}${teksten.leadVerdeeld}`
  }
  return basis
}

function actieIcoon(actie: OpenActie): IconName {
  if (actie.icoon) return actie.icoon as IconName
  switch (actie.type) {
    case 'vragenlijst':
      return 'clipboard'
    case 'upload':
      return 'scan'
    case 'bericht':
      return 'mail'
    case 'deelvoorstel':
      return 'share'
    case 'ondertekenen':
      return 'pen'
    case 'betalen':
      return 'card'
    default:
      return 'list'
  }
}

function MerkMini({ merk }: { merk?: 'privatescan' | 'herniapoli' }) {
  if (merk === 'herniapoli') {
    return (
      <img
        src="/merken/herniapoli-logo.svg"
        alt="Herniapoli"
        className="merk-mini merk-mini--hp"
      />
    )
  }
  if (merk === 'privatescan') {
    return (
      <img
        src="/merken/privatescan-logo.png"
        alt="Privatescan"
        className="merk-mini merk-mini--ps"
      />
    )
  }
  return null
}

function trajectStapIndex(z: Zorgtraject): number {
  const tekst = z.faseNu.toLowerCase()
  if (tekst.includes('nazo') || tekst.includes('afrond')) return 3
  if (tekst.includes('onderz') || tekst.includes('wacht') || tekst.includes('scan')) return 2
  if (tekst.includes('voorb')) return 0
  if (tekst.includes('inta') || tekst.includes('consult')) return 0
  return 0
}

function trajectProgress(z: Zorgtraject): ('aan' | 'nu' | 'uit')[] {
  const idx = trajectStapIndex(z)
  return [0, 1, 2, 3].map((i) => {
    if (i < idx) return 'aan'
    if (i === idx) return 'nu'
    return 'uit'
  })
}

const BEL_NUMMERS = {
  privatescan: { label: 'Privatescan', nummer: '074 - 255 26 80', tel: '+31742552680' },
  herniapoli: { label: 'Herniapoli', nummer: '074 - 8200 100', tel: '+31748200100' },
} as const

function OverzichtSkeleton() {
  const [toonSpinner, setToonSpinner] = useState(false)

  useEffect(() => {
    const timer = window.setTimeout(() => setToonSpinner(true), 500)
    return () => window.clearTimeout(timer)
  }, [])

  return (
    <div className="overzicht" aria-busy="true">
      <div className="overzicht__intro">
        <div className="overzicht__intro-tekst">
          <h1 className="pagina-titel">Welkom terug</h1>
          <p className="pagina-lead pagina-lead--soft">Even je overzicht ophalen…</p>
        </div>
      </div>
      {toonSpinner ? (
        <div className="status-scherm status-scherm--laden">
          <LaadIndicator />
        </div>
      ) : (
        <div className="ov-skel" aria-hidden>
          <div className="ov-skel__blok ov-skel__blok--breed" />
          <div className="ov-skel__rij">
            <div className="ov-skel__blok" />
            <div className="ov-skel__blok" />
          </div>
          <div className="ov-skel__blok ov-skel__blok--laag" />
        </div>
      )}
    </div>
  )
}

export function OverzichtPagina() {
  const { t } = useTaal()
  const crm = krijgCrm()
  const { data, status, herlaad, foutTekst } = useCrmQuery(() => crm.haalOverzicht(), [])
  const [onboardingOpen, setOnboardingOpen] = useState(
    () => veiligLezen('pp.onboarding.klaar') !== '1',
  )
  const [gelezenNieuws, setGelezenNieuws] = useState<string[]>([])
  const [belMerk, setBelMerk] = useState<'privatescan' | 'herniapoli'>('privatescan')
  const [locatieOpen, setLocatieOpen] = useState(false)
  const [uploadActie, setUploadActie] = useState<OpenActie | null>(null)
  const uploadVoorkeur: UploadVoorkeur | undefined = uploadActie
    ? {
        titel: uploadActie.uploadTitel || uploadActie.titel,
        typeId: uploadActie.uploadTypeId,
        typeLabel: uploadActie.uploadTypeLabel,
        trajectId: uploadActie.trajectId,
      }
    : undefined

  if (status === 'laden') {
    return <OverzichtSkeleton />
  }

  if (status !== 'klaar' || !data) {
    return <StatusWeergave status={status} foutTekst={foutTekst} onOpnieuw={() => void herlaad()} />
  }

  const showOnboarding =
    data.showOnboarding && onboardingOpen && veiligLezen('pp.onboarding.klaar') !== '1'
  const volgende = data.volgende
  const start = volgende ? new Date(volgende.start) : null
  const nieuws = data.nieuws.filter((n) => !gelezenNieuws.includes(n.id))
  const fallbackBel = BEL_NUMMERS[belMerk]
  const contactTelefoon = data.contact?.telefoon
  const bel = contactTelefoon
    ? {
        label: fallbackBel.label,
        nummer: contactTelefoon,
        tel: contactTelefoon.replace(/[^\d+]/g, ''),
      }
    : fallbackBel
  const belWissel = belMerk === 'privatescan' ? 'herniapoli' : 'privatescan'
  const taakBel = BEL_NUMMERS[belMerkVoorActies(data.acties, data.trajecten)]
  const belTekst = data.contact?.openingstijden
    ? data.contact.openingstijden
    : t.overzicht.belTijden(bel.label)

  const prepTotaal = Math.max(data.acties.length, 4)
  const prepKlaar = Math.max(0, prepTotaal - data.acties.length)

  return (
    <div className="overzicht">
      <div className="overzicht__intro">
        <div className="overzicht__intro-tekst">
          <h1 className="pagina-titel">{t.overzicht.begroeting(data.firstName)}</h1>
          <p className="pagina-lead">{overviewLead(data.acties, t.overzicht)}</p>
        </div>
      </div>

      {showOnboarding ? (
        <div className="onboarding-overlay" role="presentation">
          <div
            className="onboarding-dialog"
            role="dialog"
            aria-labelledby="onboarding-titel"
            aria-modal="true"
          >
            <div className="onboarding-dialog__kop">
              <span className="onboarding-dialog__icoon">
                <Icon name="info" size={19} />
              </span>
              <span className="onboarding-dialog__stap">Stap 1 van 1</span>
              <button
                type="button"
                className="btn btn--ghost u-btn-compact"
                aria-label="Onboarding sluiten"
                onClick={() => setOnboardingOpen(false)}
              >
                <Icon name="x" size={17} />
              </button>
            </div>
            <h2 id="onboarding-titel">{t.overzicht.onboardingTitel}</h2>
            <p>{t.overzicht.onboardingBody}</p>
            <div className="onboarding-dialog__acties">
              <button
                type="button"
                className="btn btn--primair btn--pill btn--sm"
                onClick={() => {
                  veiligSchrijven('pp.onboarding.klaar', '1')
                  setOnboardingOpen(false)
                  void crm.onboardingAfgerond().then(() => void herlaad()).catch(() => {
                    /* Lokaal al opgeslagen; CRM mag ontbreken. */
                  })
                }}
              >
                {t.overzicht.onboardingSluiten}
              </button>
              <button
                type="button"
                className="btn btn--ghost btn--pill btn--sm"
                onClick={() => setOnboardingOpen(false)}
              >
                {t.overzicht.onboardingLater}
              </button>
            </div>
          </div>
        </div>
      ) : null}

      {volgende && start ? (
        <section
          className="afspraak-kaart"
          data-ak-merk={volgende.merk === 'herniapoli' ? 'herniapoli' : 'privatescan'}
        >
          <div className="afspraak-kaart__label">
            <span className="afspraak-kaart__pill">{t.overzicht.eerstvolgende}</span>
            <span className="afspraak-kaart__notch afspraak-kaart__notch--r" aria-hidden />
            <span className="afspraak-kaart__notch afspraak-kaart__notch--b" aria-hidden />
          </div>
          <div className="afspraak-kaart__frame">
            <div className="afspraak-kaart__body">
              <span className="afspraak-datumblok">
                <span className="afspraak-datumblok__maand">
                  {formatMaandKort(volgende.start)}
                </span>
                <span className="afspraak-datumblok__dag">{start.getDate()}</span>
                <span className="afspraak-datumblok__weekdag">
                  {formatWeekdagKort(volgende.start)}
                </span>
              </span>

              <div className="afspraak-kaart__info">
                <div className="afspraak-kaart__chips">
                  <span className="afspraak-kaart__chip">
                    {formatOverDagen(volgende.start)}
                  </span>
                  <MerkMini merk={volgende.merk} />
                </div>
                <h2 className="afspraak-kaart__titel">{volgende.titel}</h2>
                <div className="afspraak-kaart__meta-rij">
                  <span>
                    <Icon name="calendar" size={16} />
                    <span>{formatDatumTijd(volgende.start)}</span>
                  </span>
                  <span>
                    <Icon name="clock" size={16} />
                    <span>{formatAankomst(volgende.start)}</span>
                  </span>
                  {volgende.locatie.toLowerCase().includes('evidia') ? (
                    <button
                      type="button"
                      className="afspraak-kaart__locatie"
                      onClick={() => setLocatieOpen(true)}
                    >
                      <Icon name="map-pin" size={16} />
                      <span>{volgende.locatie}</span>
                    </button>
                  ) : (
                    <span>
                      <Icon name="map-pin" size={16} />
                      <span>{volgende.locatie || 'Locatie volgt'}</span>
                    </span>
                  )}
                </div>
              </div>

              <div className="afspraak-kaart__acties">
                <Link
                  className="btn btn--primair btn--pill afspraak-kaart__cta"
                  to={`/afspraken/${volgende.id}`}
                >
                  {t.overzicht.bekijkAfspraak}
                  <Icon name="arrow-right" size={16} />
                </Link>
                {data.meerAfspraken > 0 ? (
                  <Link className="afspraak-kaart__meer" to="/afspraken">
                    {t.overzicht.meerAfspraken(data.meerAfspraken)}
                    <Icon name="arrow-right" size={14} />
                  </Link>
                ) : null}
              </div>
            </div>

            {data.acties.length > 0 ? (
              <div className="afspraak-kaart__prep">
                <span className="afspraak-kaart__prep-icoon" aria-hidden>
                  <Icon name="alert" size={16} />
                </span>
                <p className="afspraak-kaart__prep-tekst">
                  <strong>{t.overzicht.prepOnvolledig}</strong>
                </p>
                <div className="afspraak-kaart__prep-prog">
                  <span className="afspraak-kaart__prep-balk" aria-hidden>
                    <span
                      style={{
                        width: `${Math.round((prepKlaar / prepTotaal) * 100)}%`,
                      }}
                    />
                  </span>
                  <span>{t.overzicht.prepGeregeld(prepKlaar, prepTotaal)}</span>
                </div>
                {data.acties[0]!.type === 'upload' ? (
                  <button
                    type="button"
                    className="afspraak-kaart__prep-cta"
                    onClick={() => setUploadActie(data.acties[0]!)}
                  >
                    <span>{t.overzicht.prepVerder}</span>
                    <Icon name="arrow-right" size={15} />
                  </button>
                ) : (
                  <Link className="afspraak-kaart__prep-cta" to={data.acties[0]!.doelPad}>
                    <span>{t.overzicht.prepVerder}</span>
                    <Icon name="arrow-right" size={15} />
                  </Link>
                )}
              </div>
            ) : (
              <div className="afspraak-kaart__prep afspraak-kaart__prep--klaar">
                <span className="afspraak-kaart__prep-icoon afspraak-kaart__prep-icoon--ok" aria-hidden>
                  <Icon name="check" size={18} />
                </span>
                <p className="afspraak-kaart__prep-tekst">
                  <strong>{t.overzicht.klaarVoor}</strong> {t.overzicht.klaarTekst}
                </p>
              </div>
            )}
          </div>
        </section>
      ) : (
        <section className="afspraak-leeg">
          <span className="afspraak-leeg__icoon" aria-hidden>
            <Icon name="calendar" size={22} />
          </span>
          <div className="afspraak-leeg__tekst">
            <h2>Geen afspraak gepland</h2>
            <p>Zodra er een afspraak voor je klaarstaat, zie je die hier.</p>
          </div>
          <Link className="afspraak-leeg__link" to="/afspraken">
            Naar afspraken
            <Icon name="arrow-right" size={15} />
          </Link>
        </section>
      )}

      <section className="overzicht__blok">
        <div className="sectie-kop">
          <h2 className="sectie-titel u-mb-0">{t.overzicht.nuTeDoen}</h2>
          <span className="sectie-teller">
            {data.acties.length === 1
              ? '1 actie'
              : `${data.acties.length} acties`}
          </span>
        </div>
        {data.acties.length === 0 ? (
          <div className="panel klaar-kaart">
            <span className="klaar-kaart__icoon">
              <Icon name="check" size={18} />
            </span>
            <p>
              <strong>{t.overzicht.klaarVoor}</strong> {t.overzicht.klaarTekst}
            </p>
          </div>
        ) : (
          <div className="rij-lijst">
            {data.acties.map((actie) => {
              const inhoud = (
                <>
                <span className="icoon-tegel">
                  <Icon name={actieIcoon(actie)} size={20} />
                </span>
                <span className="rij-lijst__tekst">
                  <span className="rij-lijst__titel">{actie.titel}</span>
                  {actie.merk || actie.nodigVoor ? (
                    <span className="rij-lijst__meta">
                      {actie.merk ? (
                        <span className="rij-lijst__merk">
                          <MerkMini merk={actie.merk} />
                        </span>
                      ) : null}
                      {actie.nodigVoor ? <span>{actie.nodigVoor}</span> : null}
                    </span>
                  ) : null}
                </span>
                {actie.chip ? (
                  <span
                    className={`rij-lijst__chip rij-lijst__chip--${actie.chipToon ?? 'neutraal'}`}
                  >
                    {actie.chipToon === 'urgent' ? (
                      <Icon name="alert" size={13} />
                    ) : null}
                    {actie.chip}
                  </span>
                ) : null}
                <span className="rij-lijst__cta">
                  {actie.cta}
                  <Icon name="arrow-right" size={15} />
                </span>
                </>
              )
              if (actie.type === 'upload') {
                return (
                  <button
                    key={actie.id}
                    type="button"
                    className="rij-lijst__rij"
                    onClick={() => setUploadActie(actie)}
                  >
                    {inhoud}
                  </button>
                )
              }
              return (
              <Link key={actie.id} to={actie.doelPad} className="rij-lijst__rij">
                {inhoud}
              </Link>
              )
            })}
            <div className="rij-lijst__voet">
              <Icon name="phone" size={15} />
              <span>Lukt het niet op tijd? Bel {taakBel.label} op</span>
              <a href={`tel:${taakBel.tel}`}>{taakBel.nummer}</a>
            </div>
          </div>
        )}
      </section>

      <div className="overzicht-split">
        <section className="overzicht__blok overzicht__blok--nieuws">
          <div className="sectie-kop sectie-kop--spread">
            <div className="sectie-kop">
              <h2 className="sectie-titel u-mb-0">{t.overzicht.nieuwVoorJou}</h2>
              {nieuws.length > 0 ? (
                <span className="sectie-teller">{t.overzicht.nieuwsBadge(nieuws.length)}</span>
              ) : null}
            </div>
            <Link className="sectie-link" to="/berichten">
              {t.overzicht.alleBerichten}
              <Icon name="arrow-right" size={15} />
            </Link>
          </div>
          {nieuws.length === 0 ? (
            <div className="panel klaar-kaart">
              <span className="klaar-kaart__icoon">
                <Icon name="check" size={18} />
              </span>
              <p>Er staat niets nieuws voor je klaar.</p>
            </div>
          ) : (
            <div className="rij-lijst rij-lijst--nieuws">
              {nieuws.map((n) => (
                <div key={n.id} className="rij-lijst__rij rij-lijst__rij--nieuws">
                  <Link
                    to={n.pad}
                    className="rij-lijst__nieuws-hoofd"
                    onClick={() => {
                      setGelezenNieuws((ids) => [...ids, n.id])
                      void crm.markeerNotificatieGelezen(n.id)
                    }}
                  >
                    <span className="icoon-cirkel">
                      <Icon name={n.icoon ?? 'mail'} size={17} />
                    </span>
                    <span className="rij-lijst__tekst">
                      <span className="rij-lijst__titel rij-lijst__titel--sm">{n.titel}</span>
                      <span className="rij-lijst__meta rij-lijst__meta--muted">
                        {formatDatumTijd(n.metaDatum)}
                      </span>
                    </span>
                  </Link>
                  <button
                    type="button"
                    className="rij-lijst__gelezen"
                    title="Markeren als gelezen"
                    aria-label="Markeren als gelezen"
                    onClick={(e) => {
                      e.preventDefault()
                      setGelezenNieuws((ids) => [...ids, n.id])
                      void crm.markeerNotificatieGelezen(n.id)
                    }}
                  >
                    <Icon name="check" size={15} />
                  </button>
                </div>
              ))}
            </div>
          )}
        </section>

        <aside className="bel-kaart" aria-label="Contact">
          <div className="bel-kaart__kop">
            <span className="bel-kaart__titel">{t.overzicht.lieverBellen}</span>
            <p className="bel-kaart__tekst">{belTekst}</p>
            {data.contact?.email ? (
              <p className="bel-kaart__tekst">
                <a href={`mailto:${data.contact.email}`}>{data.contact.email}</a>
              </p>
            ) : null}
          </div>
          <a className="bel-kaart__nummer" href={`tel:${bel.tel}`}>
            <span className="bel-kaart__telefoon" aria-hidden>
              <Icon name="phone" size={18} />
            </span>
            <span>{bel.nummer}</span>
          </a>
          <button
            type="button"
            className="bel-kaart__wissel"
            onClick={() => setBelMerk(belWissel)}
          >
            {belMerk === 'privatescan'
              ? t.overzicht.belWisselHp
              : t.overzicht.belWisselPs}
            <Icon name="arrow-right" size={13} />
          </button>
          <Link to="/help" className="bel-kaart__faq">
            <span className="bel-kaart__faq-icoon" aria-hidden>
              <Icon name="help" size={18} />
            </span>
            <span className="bel-kaart__faq-tekst">
              <span className="bel-kaart__faq-titel">{t.overzicht.faqTitel}</span>
              <span className="bel-kaart__faq-sub">{t.overzicht.faqSub}</span>
            </span>
            <span className="bel-kaart__faq-pijl" aria-hidden>
              <Icon name="arrow-right" size={15} />
            </span>
          </Link>
        </aside>
      </div>

      <section className="overzicht__blok">
        <div className="sectie-kop sectie-kop--spread">
          <h2 className="sectie-titel u-mb-0">{t.overzicht.actieveTrajecten}</h2>
          <Link className="sectie-link" to="/zorg">
            {t.overzicht.allesBekijken}
            <Icon name="arrow-right" size={15} />
          </Link>
        </div>
        <div className="traject-grid">
          {data.trajecten.map((z) => {
            const stap = trajectStapIndex(z)
            const segs = trajectProgress(z)
            return (
              <Link key={z.id} to={`/zorg/${z.id}`} className="traject-kaart">
                <div className="traject-kaart__top">
                  <MerkMini merk={z.merk} />
                </div>
                <strong className="traject-kaart__titel">
                  {z.titel}
                </strong>
                <div className="traject-kaart__fase">
                  <span>{z.faseNu}</span>
                  <span className="traject-kaart__fase-meta">
                    Stap {stap + 1} van 4
                  </span>
                </div>
                <div className="progress-balken" aria-hidden>
                  {segs.map((s, i) => (
                    <span
                      key={i}
                      className={`progress-balken__seg${s === 'aan' ? ' is-aan' : ''}${s === 'nu' ? ' is-nu' : ''}`}
                    />
                  ))}
                </div>
                <span className="traject-kaart__footer">
                  <span className="traject-kaart__next">{z.next}</span>
                  <span className="traject-kaart__pijl">
                    <Icon name="arrow-right" size={15} />
                  </span>
                </span>
              </Link>
            )
          })}
        </div>
        <Link className="overzicht__eerder" to="/zorg">
          Eerdere onderzoeken en behandelingen bekijken
          <Icon name="arrow-right" size={15} />
        </Link>
      </section>

      <LocatieModal
        open={locatieOpen}
        locatie={EVIDIA_BOCHUM}
        onSluit={() => setLocatieOpen(false)}
      />
      <UploadModal
        open={Boolean(uploadActie)}
        voorkeur={uploadVoorkeur}
        onSluit={() => setUploadActie(null)}
        onKlaar={() => {
          setUploadActie(null)
          void herlaad()
        }}
      />
    </div>
  )
}
