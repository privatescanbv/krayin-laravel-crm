import { useState } from 'react'
import { Link } from 'react-router-dom'
import { krijgCrm } from '@/api'
import { ApiFout } from '@/api/httpClient'
import { useCrmQuery } from '@/app/useCrmQuery'
import { valideerEmail } from '@/app/validatie'
import { StatusWeergave } from '@/ontwerp/StatusWeergave'
import { TabelRij } from '@/ontwerp/TabelRij'
import { useToast } from '@/ontwerp/Toast'
import { useTaal } from '@/i18n/taalContext'
import type { AdresboekContact } from '@/api/types'
import './adresboek.css'

export function AdresboekPagina() {
  const { t } = useTaal()
  const crm = krijgCrm()
  const toast = useToast()
  const { data, status, herlaad, foutTekst } = useCrmQuery(() => crm.haalAdresboek(), [])
  const [naam, setNaam] = useState('')
  const [email, setEmail] = useState('')
  const [bewerkId, setBewerkId] = useState<string | null>(null)
  const [naamFout, setNaamFout] = useState('')
  const [emailFout, setEmailFout] = useState('')
  const [bezig, setBezig] = useState(false)
  const [verwijderId, setVerwijderId] = useState<string | null>(null)

  const contacten = data ?? []
  const toonFormulier = status !== 'laden'
  const teVerwijderen = contacten.find((c) => c.id === verwijderId) ?? null

  function resetFormulier() {
    setNaam('')
    setEmail('')
    setBewerkId(null)
    setNaamFout('')
    setEmailFout('')
  }

  function startWijzigen(contact: AdresboekContact) {
    setBewerkId(contact.id)
    setNaam(contact.naam)
    setEmail(contact.email)
    setNaamFout('')
    setEmailFout('')
    setVerwijderId(null)
  }

  function controleer(): boolean {
    const naamOk = naam.trim() ? '' : t.adresboek.naamVerplicht
    const emailOk = valideerEmail(email) ?? ''
    const dubbel = contacten.some(
      (c) => c.email.toLowerCase() === email.trim().toLowerCase() && c.id !== bewerkId,
    )
    setNaamFout(naamOk)
    setEmailFout(emailOk || (dubbel ? t.adresboek.emailDubbel : ''))
    return !naamOk && !emailOk && !dubbel
  }

  async function opslaan(e: React.FormEvent) {
    e.preventDefault()
    if (!controleer()) return
    setBezig(true)
    try {
      await crm.bewaarAdresboekContact({
        id: bewerkId ?? undefined,
        naam: naam.trim(),
        email: email.trim(),
      })
      toast.succes(bewerkId ? t.adresboek.bijgewerkt : t.adresboek.toegevoegd)
      resetFormulier()
      void herlaad()
    } catch (err) {
      if (err instanceof DOMException && err.name === 'AbortError') return
      toast.fout(err instanceof ApiFout ? err.message : t.meldingen.opslaanMislukt)
    } finally {
      setBezig(false)
    }
  }

  async function verwijderen() {
    if (!verwijderId) return
    setBezig(true)
    try {
      await crm.verwijderAdresboekContact(verwijderId)
      toast.succes(t.adresboek.verwijderd)
      if (bewerkId === verwijderId) resetFormulier()
      setVerwijderId(null)
      void herlaad()
    } catch (err) {
      if (err instanceof DOMException && err.name === 'AbortError') return
      toast.fout(err instanceof ApiFout ? err.message : t.meldingen.opslaanMislukt)
    } finally {
      setBezig(false)
    }
  }

  return (
    <div className="adresboek">
      <p style={{ marginBottom: 12 }}>
        <Link className="link-pijl" to="/account">
          ← {t.adresboek.terug}
        </Link>
      </p>
      <h1 className="pagina-titel pagina-titel--sm">{t.adresboek.titel}</h1>
      <p className="pagina-lead">{t.adresboek.lead}</p>
      <div className="inzage-banner" style={{ marginTop: 0 }}>
        {t.adresboek.banner}
      </div>

      {toonFormulier ? (
        <form className="form-kaart adresboek__form" noValidate onSubmit={(e) => void opslaan(e)}>
          <h2>{bewerkId ? t.adresboek.opslaan : t.adresboek.toevoegen}</h2>
          <div className="veld-grid veld-grid--2">
            <div className="veld">
              <label htmlFor="a-naam">{t.adresboek.naam}</label>
              <input
                id="a-naam"
                value={naam}
                onChange={(e) => setNaam(e.target.value)}
                autoComplete="name"
                aria-invalid={naamFout ? true : undefined}
                aria-describedby={naamFout ? 'a-naam-fout' : undefined}
              />
              {naamFout ? (
                <p id="a-naam-fout" className="veld__fout">
                  {naamFout}
                </p>
              ) : null}
            </div>
            <div className="veld">
              <label htmlFor="a-email">{t.adresboek.email}</label>
              <input
                id="a-email"
                type="email"
                value={email}
                onChange={(e) => setEmail(e.target.value)}
                autoComplete="email"
                aria-invalid={emailFout ? true : undefined}
                aria-describedby={emailFout ? 'a-email-fout' : undefined}
              />
              {emailFout ? (
                <p id="a-email-fout" className="veld__fout">
                  {emailFout}
                </p>
              ) : null}
            </div>
          </div>
          <div className="u-gap-acties">
            <button type="submit" className="btn btn--primair btn--pill btn--sm" disabled={bezig}>
              {bezig ? t.gemeenschappelijk.laden : bewerkId ? t.adresboek.opslaan : t.adresboek.toevoegen}
            </button>
            {bewerkId ? (
              <button
                type="button"
                className="btn btn--ghost btn--pill btn--sm"
                onClick={resetFormulier}
                disabled={bezig}
              >
                {t.gemeenschappelijk.annuleren}
              </button>
            ) : null}
          </div>
        </form>
      ) : null}

      {teVerwijderen ? (
        <div className="form-kaart adresboek__form">
          <h2>{t.adresboek.verwijderenTitel}</h2>
          <p className="pagina-lead" style={{ margin: 0 }}>
            {t.adresboek.verwijderenTekst} <strong>{teVerwijderen.naam}</strong>
          </p>
          <div className="u-gap-acties">
            <button
              type="button"
              className="btn btn--primair btn--pill btn--sm"
              onClick={() => void verwijderen()}
              disabled={bezig}
            >
              {t.adresboek.verwijderen}
            </button>
            <button
              type="button"
              className="btn btn--ghost btn--pill btn--sm"
              onClick={() => setVerwijderId(null)}
              disabled={bezig}
            >
              {t.gemeenschappelijk.annuleren}
            </button>
          </div>
        </div>
      ) : null}

      <div className="adresboek__lijst">
        <StatusWeergave
          status={status}
          foutTekst={foutTekst}
          leegTekst={t.adresboek.leeg}
          onOpnieuw={() => void herlaad()}
        >
          <div className="tabel-wrap tabel--adresboek">
            <div className="tabel-kop" data-m="thead">
              <span>{t.adresboek.naam}</span>
              <span>{t.adresboek.email}</span>
              <span>{t.adresboek.acties}</span>
            </div>
            {contacten.map((contact) => (
              <TabelRij
                key={contact.id}
                primair={<strong>{contact.naam}</strong>}
                hint={contact.email}
              >
                <span className="tabel-cel tabel-cel--primair-dup">
                  <strong>{contact.naam}</strong>
                </span>
                <span className="tabel-cel" data-label={t.adresboek.email}>
                  {contact.email}
                </span>
                <span className="tabel-cel tabel-cel--acties" data-label={t.adresboek.acties}>
                  <span className="adresboek__acties">
                    <button
                      type="button"
                      className="btn--link"
                      onClick={() => startWijzigen(contact)}
                    >
                      {t.adresboek.wijzigen}
                    </button>
                    <button
                      type="button"
                      className="btn--link"
                      style={{ color: '#B9592A' }}
                      onClick={() => setVerwijderId(contact.id)}
                    >
                      {t.adresboek.verwijderen}
                    </button>
                  </span>
                </span>
              </TabelRij>
            ))}
          </div>
        </StatusWeergave>
      </div>
    </div>
  )
}
