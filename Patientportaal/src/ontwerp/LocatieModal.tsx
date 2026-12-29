/**
 * Locatie-modal met OpenStreetMap, foto en route vanaf eigen adres.
 */

import { useEffect, useId, useRef, useState, type FormEvent } from 'react'
import { Icon } from './Icon'
import { useTaal } from '@/i18n/taalContext'
import { vertaalBekendeMelding } from '@/i18n/vertaalMelding'
import './locatie-modal.css'

export interface LocatieInfo {
  naam: string
  adres: string
  plaats: string
  land?: string
  lat: number
  lon: number
  telefoon?: string
  afbeelding?: string
  beschrijving?: string
}

/** Evidia MVZ Radiologie Bochum — Bergstraße 25. */
export const EVIDIA_BOCHUM: LocatieInfo = {
  naam: 'Evidia',
  adres: 'Bergstraße 25',
  plaats: '44791 Bochum',
  land: 'Duitsland',
  lat: 51.48501,
  lon: 7.22083,
  telefoon: '+49 234 4388 202000',
  afbeelding: '/locaties/evidia-bochum.jpg',
  beschrijving:
    'Evidia MVZ Radiologie Bochum aan de Augusta Kliniken — 4e etage gezondheidscentrum.',
}

interface Props {
  open: boolean
  locatie: LocatieInfo
  onSluit: () => void
}

function osmDirectionsUrl(van: string, toLat: number, toLon: number): string {
  const params = new URLSearchParams({
    from: van,
    to: `${toLat},${toLon}`,
  })
  return `https://www.openstreetmap.org/directions?${params.toString()}`
}

export function LocatieModal({ open, locatie, onSluit }: Props) {
  const { t } = useTaal()
  const titelId = useId()
  const inputRef = useRef<HTMLInputElement>(null)
  const [adres, setAdres] = useState('')
  const [fout, setFout] = useState<string | null>(null)

  useEffect(() => {
    if (!open) return
    setFout(null)
    const t = window.setTimeout(() => inputRef.current?.focus(), 80)
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') onSluit()
    }
    document.addEventListener('keydown', onKey)
    const vorige = document.body.style.overflow
    document.body.style.overflow = 'hidden'
    return () => {
      window.clearTimeout(t)
      document.removeEventListener('keydown', onKey)
      document.body.style.overflow = vorige
    }
  }, [open, onSluit])

  if (!open) return null

  const volAdres = `${locatie.adres}, ${locatie.plaats}${locatie.land ? `, ${locatie.land}` : ''}`

  function planRoute(e: FormEvent) {
    e.preventDefault()
    const query = adres.trim()
    if (query.length < 3) {
      setFout(t.meldingen.adresNodig)
      return
    }
    setFout(null)
    window.open(
      osmDirectionsUrl(query, locatie.lat, locatie.lon),
      '_blank',
      'noopener,noreferrer',
    )
  }

  return (
    <div className="locatie-modal" role="presentation" onClick={onSluit}>
      <div
        className="locatie-modal__kaart"
        role="dialog"
        aria-modal="true"
        aria-labelledby={titelId}
        onClick={(e) => e.stopPropagation()}
      >
        <div className="locatie-modal__kop">
          <div>
            <p className="locatie-modal__eyebrow">Locatie afspraak</p>
            <h2 id={titelId} className="locatie-modal__titel">
              {locatie.naam}
            </h2>
            <p className="locatie-modal__adres">
              <Icon name="map-pin" size={15} />
              <span>{volAdres}</span>
            </p>
          </div>
          <button
            type="button"
            className="locatie-modal__sluit"
            aria-label="Sluiten"
            onClick={onSluit}
          >
            <Icon name="x" size={18} />
          </button>
        </div>

        <div className="locatie-modal__media">
          {locatie.afbeelding ? (
            <figure className="locatie-modal__foto">
              <img
                src={locatie.afbeelding}
                alt={`${locatie.naam} in ${locatie.plaats}`}
              />
              {locatie.beschrijving ? (
                <figcaption>{locatie.beschrijving}</figcaption>
              ) : null}
            </figure>
          ) : null}
          <div className="locatie-modal__kaart-wrap">
            <p className="locatie-modal__hint">{volAdres}</p>
            <a
              className="locatie-modal__osm-link"
              href={`https://www.openstreetmap.org/?mlat=${locatie.lat}&mlon=${locatie.lon}#map=17/${locatie.lat}/${locatie.lon}`}
              target="_blank"
              rel="noopener noreferrer"
            >
              Grotere kaart op OpenStreetMap
              <Icon name="arrow-right" size={14} />
            </a>
          </div>
        </div>

        <form className="locatie-modal__route" onSubmit={planRoute}>
          <label className="locatie-modal__label" htmlFor="route-van">
            Routebeschrijving vanaf jouw adres
          </label>
          <div className="locatie-modal__route-rij">
            <input
              ref={inputRef}
              id="route-van"
              type="text"
              className="locatie-modal__input"
              placeholder="Straat, postcode, plaats…"
              value={adres}
              onChange={(e) => setAdres(e.target.value)}
              autoComplete="street-address"
            />
            <button
              type="submit"
              className="btn btn--primair btn--pill locatie-modal__route-btn"
            >
              Route plannen
              <Icon name="arrow-right" size={15} />
            </button>
          </div>
          {fout ? (
            <p className="locatie-modal__fout" role="alert">
              {vertaalBekendeMelding(fout, t)}
            </p>
          ) : (
            <p className="locatie-modal__hint">
              Opent OpenStreetMap met een autoroute naar {locatie.naam}.
            </p>
          )}
        </form>

        <div className="locatie-modal__acties">
          {locatie.telefoon ? (
            <a
              className="btn btn--ghost btn--pill"
              href={`tel:${locatie.telefoon.replace(/\s/g, '')}`}
            >
              <Icon name="phone" size={16} />
              Bel locatie
            </a>
          ) : null}
          <button type="button" className="btn btn--ghost btn--pill" onClick={onSluit}>
            Sluiten
          </button>
        </div>
      </div>
    </div>
  )
}
