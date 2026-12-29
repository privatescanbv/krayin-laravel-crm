import { useRef, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { krijgCrm } from '@/api'
import { useCrmQuery } from '@/app/useCrmQuery'
import { Icon } from '@/ontwerp/Icon'
import { KeuzeLijst } from '@/ontwerp/KeuzeLijst'
import { useToast } from '@/ontwerp/Toast'
import { useTaal } from '@/i18n/taalContext'
import { vertaalBekendeMelding } from '@/i18n/vertaalMelding'
import { BerichtMediaBalk } from '@/berichten/BerichtMediaBalk'
import { bereidBijlageVoor, standaardBerichtTekst } from '@/berichten/bijlageVoorbereiden'

const STANDAARD_CATEGORIEEN = [
  { value: '1', label: 'Voorbereiding' },
  { value: '2', label: 'Afspraak' },
  { value: '3', label: 'Financiële vraag' },
  { value: '4', label: 'Uitslag' },
  { value: '5', label: 'Overig' },
]

export function NieuwBerichtPagina() {
  const { t } = useTaal()
  const crm = krijgCrm()
  const navigate = useNavigate()
  const toast = useToast()
  const { data: trajecten } = useCrmQuery(() => crm.haalTrajecten().catch(() => []), [])
  const { data: categorieen } = useCrmQuery(
    () => crm.haalBerichtCategorieen().catch(() => STANDAARD_CATEGORIEEN.map((c) => ({ id: c.value, label: c.label }))),
    [],
  )
  const [onderwerp, setOnderwerp] = useState('')
  const [categorie, setCategorie] = useState('5')
  const [trajectId, setTrajectId] = useState('')
  const [tekst, setTekst] = useState('')
  const [bijlagen, setBijlagen] = useState<File[]>([])
  const [bevestigd, setBevestigd] = useState(false)
  const [fout, setFout] = useState('')
  const [bezig, setBezig] = useState(false)
  const tekstRef = useRef<HTMLTextAreaElement>(null)

  const categorieOpties =
    categorieen && categorieen.length > 0
      ? categorieen.map((c) => ({ value: c.id, label: c.label }))
      : STANDAARD_CATEGORIEEN

  async function verzenden(e: React.FormEvent) {
    e.preventDefault()
    setFout('')
    if (!bevestigd) {
      setFout(t.meldingen.berichtSpoed)
      return
    }
    if (!onderwerp.trim()) {
      setFout(t.meldingen.berichtOnderwerp)
      return
    }
    if (!tekst.trim() && bijlagen.length === 0) {
      setFout(t.meldingen.berichtInhoud)
      return
    }
    setBezig(true)
    try {
      const klaar = await Promise.all(bijlagen.map((bestand) => bereidBijlageVoor(bestand)))
      const resultaat = await crm.verzendBericht({
        onderwerp: onderwerp.trim(),
        categorie,
        trajectId: trajectId || undefined,
        tekst: standaardBerichtTekst(tekst, klaar),
        bijlagen: klaar,
      })
      navigate(`/berichten/${resultaat.conversatieId}`)
    } catch (err) {
      const melding = err instanceof Error ? err.message : t.meldingen.berichtMislukt
      setFout(melding)
      toast.fout(melding)
    } finally {
      setBezig(false)
    }
  }

  return (
    <div className="pagina-kolom pagina-kolom--bericht">
      <p className="u-mb-1">
        <Link className="terug-link" to="/berichten">
          Chatberichten
        </Link>
      </p>
      <h1 className="pagina-titel pagina-titel--sm">Nieuw chatbericht</h1>

      <div className="spoedstrip" role="note">
        <Icon name="alert" size={18} />
        <span>
          <strong>Niet voor spoed.</strong> Bij acute klachten bel 112 of je huisartsenpost.
          Dit kanaal is alleen voor niet-urgente vragen over je zorg.
        </span>
      </div>

      <form className="form-kaart" onSubmit={(e) => void verzenden(e)}>
        <div className="veld">
          <label htmlFor="msg-onderwerp">Onderwerp</label>
          <input
            id="msg-onderwerp"
            value={onderwerp}
            onChange={(e) => setOnderwerp(e.target.value)}
            required
          />
        </div>
        <div className="veld-grid veld-grid--2">
          <div className="veld">
            <KeuzeLijst
              id="msg-cat"
              label="Categorie"
              value={categorie}
              onChange={setCategorie}
              options={categorieOpties}
            />
          </div>
          <div className="veld">
            <KeuzeLijst
              id="msg-traject"
              label="Traject"
              value={trajectId}
              onChange={setTrajectId}
              options={[
                { value: '', label: 'Geen specifiek traject' },
                ...(trajecten ?? []).map((t) => ({ value: t.id, label: t.titel })),
              ]}
            />
          </div>
        </div>
        <div className="veld">
          <label htmlFor="msg-tekst">Bericht</label>
          <BerichtMediaBalk
            veldRef={tekstRef}
            tekst={tekst}
            onTekst={setTekst}
            bijlagen={bijlagen}
            onBijlagen={setBijlagen}
            disabled={bezig}
            meerregels
          >
            <textarea
              id="msg-tekst"
              ref={tekstRef}
              value={tekst}
              onChange={(e) => setTekst(e.target.value)}
              rows={5}
            />
          </BerichtMediaBalk>
        </div>
        <label className="chip-nav__item u-mb-1">
          <input
            type="checkbox"
            checked={bevestigd}
            onChange={(e) => setBevestigd(e.target.checked)}
          />
          <span>Ik begrijp dat dit geen spoedkanaal is.</span>
        </label>
        {fout ? <p className="veld__fout">{vertaalBekendeMelding(fout, t)}</p> : null}
        <div className="u-gap-acties">
          <button type="submit" className="btn btn--primair btn--pill" disabled={bezig}>
            Verzenden
          </button>
          <Link to="/berichten" className="btn btn--ghost btn--pill">
            Annuleren
          </Link>
        </div>
      </form>
    </div>
  )
}
