import { useEffect, useId, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { krijgCrm } from '@/api'
import { useCrmQuery } from '@/app/useCrmQuery'
import { formatDatumTijd } from '@/app/datums'
import { StatusWeergave } from '@/ontwerp/StatusWeergave'
import { KeuzeLijst } from '@/ontwerp/KeuzeLijst'
import { Icon } from '@/ontwerp/Icon'
import { useToast } from '@/ontwerp/Toast'
import { useTaal } from '@/i18n/taalContext'

function formatNotificatieDatum(waarde: string) {
  return formatDatumTijd(waarde)
}

export function NotificatiesPagina() {
  const { t } = useTaal()
  const crm = krijgCrm()
  const toast = useToast()
  const [instellingenOpen, setInstellingenOpen] = useState(false)
  const [verborgen, setVerborgen] = useState<string[]>([])
  const { data, status, foutTekst, herlaad } = useCrmQuery(() => crm.haalOpenNotificaties(), [])

  const zichtbaar = (data ?? []).filter((n) => !verborgen.includes(n.id))

  return (
    <div>
      <p style={{ marginBottom: 12 }}>
        <Link className="link-pijl" to="/account">
          ← Mijn account
        </Link>
      </p>

      <div className="sectie-kop sectie-kop--spread" style={{ alignItems: 'flex-start' }}>
        <div>
          <h1 className="pagina-titel pagina-titel--sm">Notificaties</h1>
          <p className="pagina-lead" style={{ marginBottom: 0 }}>
            Updates over afspraken, berichten en documenten.
          </p>
        </div>
        <button
          type="button"
          className="btn btn--ghost btn--pill btn--sm notificatie-instellingen-knop"
          aria-haspopup="dialog"
          aria-expanded={instellingenOpen}
          aria-label="Notificatie-instellingen"
          title="Instellingen"
          onClick={() => setInstellingenOpen(true)}
        >
          <Icon name="settings" size={18} />
        </button>
      </div>

      <StatusWeergave
        status={status}
        foutTekst={foutTekst}
        leegTekst="Je hebt geen notificaties."
        onOpnieuw={() => void herlaad()}
      >
        {zichtbaar.length === 0 ? (
          <div className="panel klaar-kaart">
            <span className="klaar-kaart__icoon">
              <Icon name="check" size={18} />
            </span>
            <p>Je hebt geen openstaande notificaties.</p>
          </div>
        ) : (
          <div className="rij-lijst rij-lijst--nieuws notificatie-lijst">
            {zichtbaar.map((n) => (
              <div key={n.id} className="rij-lijst__rij rij-lijst__rij--nieuws">
                <Link
                  to={n.pad}
                  className="rij-lijst__nieuws-hoofd"
                  onClick={() => {
                    setVerborgen((ids) => [...ids, n.id])
                    void crm.markeerNotificatieGelezen(n.id)
                  }}
                >
                  <span className="icoon-cirkel">
                    <Icon name={n.icoon ?? 'bell'} size={17} />
                  </span>
                  <span className="rij-lijst__tekst">
                    <span className="rij-lijst__titel rij-lijst__titel--sm">{n.titel}</span>
                    <span className="rij-lijst__meta rij-lijst__meta--muted">
                      {formatNotificatieDatum(n.metaDatum)}
                    </span>
                  </span>
                </Link>
                <button
                  type="button"
                  className="rij-lijst__gelezen"
                  title="Markeren als gelezen"
                  aria-label="Markeren als gelezen"
                  onClick={() => {
                    setVerborgen((ids) => [...ids, n.id])
                    void crm.markeerNotificatieGelezen(n.id)
                  }}
                >
                  <Icon name="check" size={15} />
                </button>
              </div>
            ))}
          </div>
        )}
      </StatusWeergave>

      <NotificatieInstellingenModal
        open={instellingenOpen}
        onSluit={() => setInstellingenOpen(false)}
        onOpgeslagen={() => toast.succes(t.meldingen.notificatiesOpgeslagen)}
      />
    </div>
  )
}

function NotificatieInstellingenModal({
  open,
  onSluit,
  onOpgeslagen,
}: {
  open: boolean
  onSluit: () => void
  onOpgeslagen: () => void
}) {
  const { t } = useTaal()
  const crm = krijgCrm()
  const toast = useToast()
  const titelId = useId()
  const sluitRef = useRef<HTMLButtonElement>(null)
  const [kanaal, setKanaal] = useState('email')
  const [emailAan, setEmailAan] = useState(true)
  const [afspraak, setAfspraak] = useState(true)
  const [bericht, setBericht] = useState(true)
  const [documentAan, setDocumentAan] = useState(true)
  const [laden, setLaden] = useState(true)
  const [bezig, setBezig] = useState(false)

  useEffect(() => {
    if (!open) return
    let actief = true
    setLaden(true)
    void crm
      .haalVoorkeuren()
      .then((p) => {
        if (!actief) return
        setEmailAan(p.emailNotificationsEnabled)
        setKanaal(p.emailNotificationsEnabled ? 'email' : 'geen')
      })
      .catch(() => {
        /* defaults blijven */
      })
      .finally(() => {
        if (actief) setLaden(false)
      })
    return () => {
      actief = false
    }
  }, [crm, open])

  useEffect(() => {
    if (!open) return
    const focusTimer = window.setTimeout(() => sluitRef.current?.focus(), 0)
    function opToets(e: KeyboardEvent) {
      if (e.key === 'Escape' && !bezig) onSluit()
    }
    document.addEventListener('keydown', opToets)
    return () => {
      window.clearTimeout(focusTimer)
      document.removeEventListener('keydown', opToets)
    }
  }, [open, bezig, onSluit])

  async function opslaan(e: React.FormEvent) {
    e.preventDefault()
    setBezig(true)
    try {
      const enabled = kanaal !== 'geen' && emailAan
      await crm.zetVoorkeuren({ emailNotificationsEnabled: enabled })
      onOpgeslagen()
      onSluit()
    } catch (err) {
      toast.fout(err instanceof Error ? err.message : t.meldingen.opslaanMislukt)
    } finally {
      setBezig(false)
    }
  }

  if (!open) return null

  return (
    <div
      className="bevestig-overlay"
      role="presentation"
      onClick={() => {
        if (!bezig) onSluit()
      }}
    >
      <div
        className="bevestig-dialog notificatie-instellingen-dialog"
        role="dialog"
        aria-modal="true"
        aria-labelledby={titelId}
        onClick={(e) => e.stopPropagation()}
      >
        <div className="bevestig-dialog__kop">
          <span className="bevestig-dialog__icoon" aria-hidden>
            <Icon name="settings" size={19} />
          </span>
          <button
            ref={sluitRef}
            type="button"
            className="btn btn--ghost u-btn-compact"
            aria-label="Sluiten"
            disabled={bezig}
            onClick={onSluit}
          >
            <Icon name="x" size={17} />
          </button>
        </div>

        <h2 id={titelId}>Instellingen</h2>
        <p>Kies hoe je updates over afspraken, berichten en documenten wilt ontvangen.</p>

        <form className="notificatie-instellingen-form" onSubmit={(e) => void opslaan(e)}>
          <div className="veld">
            <KeuzeLijst
              id="kanaal"
              label="Voorkeurskanaal"
              value={kanaal}
              onChange={(v) => {
                setKanaal(v)
                setEmailAan(v !== 'geen')
              }}
              options={[
                { value: 'email', label: 'E-mail' },
                { value: 'geen', label: 'Geen notificaties' },
              ]}
              disabled={laden}
            />
          </div>

          <div className="check-rij check-rij--scheid check-rij--toggles">
            {(
              [
                {
                  id: 'afspraak',
                  label: 'Herinneringen voor aankomende afspraken',
                  aan: afspraak,
                  zet: setAfspraak,
                },
                {
                  id: 'bericht',
                  label: 'Nieuwe chatberichten van het zorgteam',
                  aan: bericht,
                  zet: setBericht,
                },
                {
                  id: 'document',
                  label: 'Nieuwe documenten en uitslagen',
                  aan: documentAan,
                  zet: setDocumentAan,
                },
              ] as const
            ).map((optie) => {
              const uit = kanaal === 'geen' || laden
              return (
                <button
                  key={optie.id}
                  type="button"
                  className="toggle-rij"
                  role="switch"
                  aria-checked={optie.aan && !uit}
                  aria-disabled={uit}
                  disabled={uit}
                  onClick={() => optie.zet((v) => !v)}
                >
                  <span className="toggle-rij__tekst">
                    <span className="toggle-rij__label">{optie.label}</span>
                  </span>
                  <span className={`toggle-track${optie.aan && !uit ? ' is-aan' : ''}`} aria-hidden>
                    <span className="toggle-knob" />
                  </span>
                </button>
              )
            })}
          </div>

          <div className="bevestig-dialog__acties">
            <button
              type="button"
              className="btn btn--ghost btn--pill"
              disabled={bezig}
              onClick={onSluit}
            >
              Annuleren
            </button>
            <button
              type="submit"
              className="btn btn--primair btn--pill"
              disabled={bezig || laden}
            >
              {bezig ? 'Bezig…' : 'Opslaan'}
            </button>
          </div>
        </form>
      </div>
    </div>
  )
}
