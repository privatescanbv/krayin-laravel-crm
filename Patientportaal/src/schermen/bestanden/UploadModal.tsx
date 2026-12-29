import { useEffect, useId, useRef, useState, type DragEvent, type FormEvent } from 'react'
import { krijgCrm } from '@/api'
import { ApiFout } from '@/api/httpClient'
import { Icon } from '@/ontwerp/Icon'
import { KeuzeLijst } from '@/ontwerp/KeuzeLijst'
import {
  UPLOAD_ACCEPT,
  titelVanBestand,
  uploadInhoudFout,
} from '@/bestanden/uploadValidatie'
import type { DocumentTypeOptie } from '@/api/poorten'
import type { Zorgtraject } from '@/api/types'
import { kiesUploadTypeId } from '@/bestanden/uploadKeuze'
import { useTaal } from '@/i18n/taalContext'
import { vertaalBekendeMelding } from '@/i18n/vertaalMelding'
import { verversNavigatieBadges } from '@/ontwerp/navigatie'
import './upload-modal.css'

export interface UploadVoorkeur {
  titel?: string
  typeId?: string
  typeLabel?: string
  trajectId?: string
}

interface Props {
  open: boolean
  onSluit: () => void
  onKlaar: () => void
  voorkeur?: UploadVoorkeur
}

export function UploadModal({ open, onSluit, onKlaar, voorkeur }: Props) {
  const { t } = useTaal()
  const titelId = useId()
  const crm = krijgCrm()
  const invoerRef = useRef<HTMLInputElement>(null)
  const [titel, setTitel] = useState('')
  const [bestanden, setBestanden] = useState<File[]>([])
  const [slepen, setSlepen] = useState(false)
  const [fout, setFout] = useState('')
  const [bezig, setBezig] = useState(false)
  const [voortgang, setVoortgang] = useState(0)
  const [statusTekst, setStatusTekst] = useState('')
  const [types, setTypes] = useState<DocumentTypeOptie[]>([])
  const [trajecten, setTrajecten] = useState<Zorgtraject[]>([])
  const [typeId, setTypeId] = useState('')
  const [trajectId, setTrajectId] = useState('')
  const [geenTraject, setGeenTraject] = useState(false)
  const [ontvangen, setOntvangen] = useState(false)
  const abortRef = useRef<AbortController | null>(null)

  useEffect(() => {
    if (!open) return
    function opToets(e: KeyboardEvent) {
      if (e.key === 'Escape' && !bezig) onSluit()
    }
    document.addEventListener('keydown', opToets)
    const vorige = document.body.style.overflow
    document.body.style.overflow = 'hidden'
    return () => {
      document.removeEventListener('keydown', opToets)
      document.body.style.overflow = vorige
    }
  }, [open, bezig, onSluit])

  useEffect(() => {
    if (!open) return
    let actief = true
    void Promise.all([
      crm.haalDocumentTypes().catch(() => [] as DocumentTypeOptie[]),
      crm.haalTrajecten().catch(() => [] as Zorgtraject[]),
    ]).then(([typeLijst, trajectLijst]) => {
      if (!actief) return
      setTypes(typeLijst)
      setTrajecten(trajectLijst)
      const gekozenType = kiesUploadTypeId(typeLijst, voorkeur)
      if (gekozenType) setTypeId(gekozenType)
      else if (typeLijst.length === 1) setTypeId(typeLijst[0]!.id)
      if (voorkeur?.trajectId && trajectLijst.some((item) => item.id === voorkeur.trajectId)) {
        setTrajectId(voorkeur.trajectId)
      } else if (trajectLijst.length === 1) {
        setTrajectId(trajectLijst[0]!.id)
      }
      if (voorkeur?.titel) setTitel(voorkeur.titel)
    })
    return () => {
      actief = false
    }
  }, [open, crm, voorkeur?.titel, voorkeur?.typeId, voorkeur?.typeLabel, voorkeur?.trajectId])

  useEffect(() => {
    if (open) return
    setTitel('')
    setBestanden([])
    setFout('')
    setBezig(false)
    setVoortgang(0)
    setSlepen(false)
    setStatusTekst('')
    setTypeId('')
    setTrajectId('')
    setGeenTraject(false)
    setOntvangen(false)
  }, [open])

  async function voegBestandenToe(lijst: FileList | File[]) {
    const gekozen = [...lijst]
    const fouten = await Promise.all(gekozen.map((bestand) => uploadInhoudFout(bestand)))
    const eerste = fouten.find((melding): melding is string => Boolean(melding))
    if (eerste) {
      setFout(eerste)
      return
    }
    setFout('')
    setBestanden((huidig) => {
      const namen = new Set(huidig.map((bestand) => `${bestand.name}-${bestand.size}`))
      const nieuw = gekozen.filter((bestand) => !namen.has(`${bestand.name}-${bestand.size}`))
      const samen = [...huidig, ...nieuw]
      if (!titel.trim() && samen[0]) setTitel(titelVanBestand(samen[0].name))
      return samen
    })
  }

  function opDrop(e: DragEvent<HTMLDivElement>) {
    e.preventDefault()
    setSlepen(false)
    if (bezig) return
    if (e.dataTransfer.files.length > 0) void voegBestandenToe(e.dataTransfer.files)
  }

  async function verzenden(e: FormEvent) {
    e.preventDefault()
    if (bestanden.length === 0) {
      setFout(t.meldingen.uploadKiesBestand)
      return
    }
    if (!titel.trim()) {
      setFout(t.meldingen.uploadTitel)
      return
    }
    if (!typeId) {
      setFout(t.meldingen.uploadType)
      return
    }
    if (trajecten.length > 0 && !trajectId) {
      setFout(t.meldingen.uploadTraject)
      return
    }
    if (trajecten.length === 0 && !geenTraject) {
      setFout(t.meldingen.uploadGeenTraject)
      return
    }
    const gekozenType = types.find((item) => item.id === typeId)
    const controller = new AbortController()
    abortRef.current = controller
    setBezig(true)
    setFout('')
    setStatusTekst('')
    setVoortgang(0)
    try {
      for (let index = 0; index < bestanden.length; index += 1) {
        const bestand = bestanden[index]!
        const naam = bestanden.length === 1 ? titel.trim() : index === 0 ? titel.trim() : titelVanBestand(bestand.name)
        await crm.uploadDocument({
          titel: naam,
          type: gekozenType?.label ?? 'Upload',
          documentTypeId: typeId,
          trajectId: trajectId || undefined,
          bestandNaam: bestand.name,
          omvang: bestand.size,
          file: bestand,
          signal: controller.signal,
          onVoortgang: (percentage) => {
            const totaal = ((index + percentage / 100) / bestanden.length) * 100
            setVoortgang(Math.round(totaal))
          },
        })
      }
      setVoortgang(100)
      setStatusTekst('Ontvangen')
      setOntvangen(true)
      verversNavigatieBadges()
    } catch (err) {
      setFout(
        err instanceof ApiFout
          ? err.message
          : t.meldingen.uploadMislukt,
      )
    } finally {
      abortRef.current = null
      setBezig(false)
    }
  }

  if (!open) return null

  return (
    <div
      className="upload-overlay"
      role="presentation"
      onClick={() => {
        if (bezig) return
        if (ontvangen) onKlaar()
        else onSluit()
      }}
    >
      <div
        className="upload-modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby={titelId}
        onClick={(e) => e.stopPropagation()}
      >
        <div className="upload-modal__kop">
          <span className="upload-modal__icoon" aria-hidden>
            <Icon name="upload" size={18} />
          </span>
          <button
            type="button"
            className="btn btn--ghost u-btn-compact"
            aria-label="Sluiten"
            disabled={bezig}
            onClick={() => (ontvangen ? onKlaar() : onSluit())}
          >
            <Icon name="x" size={17} />
          </button>
        </div>
        <h2 id={titelId}>{voorkeur?.titel ? voorkeur.titel : 'Bestand uploaden'}</h2>
        <p className="upload-modal__lead">
          {voorkeur?.titel
            ? 'Het documenttype en zorgtraject staan al klaar. Sleep het bestand hierheen of kies het op je apparaat. Maximaal 20 MB.'
            : 'Sleep bestanden hierheen of kies ze op je apparaat. Maximaal 20 MB per bestand.'}
        </p>

        <form onSubmit={(e) => void verzenden(e)}>
          <div className="veld">
            <label htmlFor="upload-titel">Titel</label>
            <input
              id="upload-titel"
              value={titel}
              disabled={bezig}
              onChange={(e) => setTitel(e.target.value)}
            />
          </div>

          <div className="veld">
            <KeuzeLijst
              id="upload-type"
              label="Documenttype"
              value={typeId}
              disabled={bezig || types.length === 0}
              onChange={setTypeId}
              options={[
                { value: '', label: types.length === 0 ? 'Geen types beschikbaar' : 'Kies een type' },
                ...types.map((item) => ({ value: item.id, label: item.label })),
              ]}
            />
          </div>

          {trajecten.length > 0 ? (
            <div className="veld">
              <KeuzeLijst
                id="upload-traject"
                label="Zorgtraject / order"
                value={trajectId}
                disabled={bezig}
                onChange={setTrajectId}
                options={[
                  { value: '', label: 'Kies een zorgtraject' },
                  ...trajecten.map((item) => ({ value: item.id, label: item.titel })),
                ]}
              />
            </div>
          ) : (
            <label>
              <input
                type="checkbox"
                checked={geenTraject}
                disabled={bezig}
                onChange={(e) => setGeenTraject(e.target.checked)}
              />{' '}
              Dit bestand hoort niet bij een specifiek zorgtraject
            </label>
          )}

          <div
            className={`upload-drop${slepen ? ' is-slepen' : ''}`}
            onDragEnter={(e) => {
              e.preventDefault()
              if (!bezig) setSlepen(true)
            }}
            onDragOver={(e) => e.preventDefault()}
            onDrop={opDrop}
          >
            <Icon name="upload" size={22} />
            <p>Sleep bestanden hierheen</p>
            <button
              type="button"
              className="btn btn--secundair btn--pill btn--sm"
              disabled={bezig}
              onClick={() => invoerRef.current?.click()}
            >
              Bestand kiezen
            </button>
            <input
              ref={invoerRef}
              className="sr-only"
              type="file"
              accept={UPLOAD_ACCEPT}
              multiple
              disabled={bezig}
              onChange={(e) => {
                if (e.target.files) void voegBestandenToe(e.target.files)
                e.target.value = ''
              }}
            />
          </div>

          {bestanden.length > 0 ? (
            <ul className="upload-lijst">
              {bestanden.map((bestand) => (
                <li key={`${bestand.name}-${bestand.size}`}>
                  <span>{bestand.name}</span>
                  <span>{Math.max(1, Math.round(bestand.size / 1024))} KB</span>
                  <button
                    type="button"
                    className="btn btn--ghost u-btn-compact"
                    disabled={bezig}
                    aria-label={`${bestand.name} verwijderen`}
                    onClick={() =>
                      setBestanden((huidig) => huidig.filter((item) => item !== bestand))
                    }
                  >
                    <Icon name="x" size={14} />
                  </button>
                </li>
              ))}
            </ul>
          ) : null}

          {bezig ? (
            <div className="upload-meter-rij">
              <div className="upload-meter" role="progressbar" aria-valuemin={0} aria-valuemax={100} aria-valuenow={voortgang} aria-label="Uploadvoortgang">
                <div className="upload-meter__balk" style={{ width: `${voortgang}%` }} />
              </div>
              <span>{voortgang}%</span>
            </div>
          ) : null}

          {statusTekst ? <p role="status">Status: {statusTekst}</p> : null}
          {fout ? <p className="veld__fout">{vertaalBekendeMelding(fout, t)}</p> : null}

          <div className="upload-modal__acties">
            <button
              type="button"
              className="btn btn--ghost"
              disabled={bezig}
              onClick={() => (ontvangen ? onKlaar() : onSluit())}
            >
              {ontvangen ? 'Sluiten' : 'Annuleren'}
            </button>
            {ontvangen ? (
              <button type="button" className="btn btn--primair" onClick={onKlaar}>
                Klaar
              </button>
            ) : (
              <button type="submit" className="btn btn--primair" disabled={bezig}>
                Uploaden
              </button>
            )}
          </div>
        </form>
      </div>
    </div>
  )
}
