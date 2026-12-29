import { useEffect, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { krijgCrm } from '@/api'
import { ApiFout } from '@/api/httpClient'
import { useCrmQuery } from '@/app/useCrmQuery'
import { VEILIGE_FOUTMELDING } from '@/beveiliging/fouten'
import { vertaalBekendeMelding } from '@/i18n/vertaalMelding'
import { useTaal } from '@/i18n/taalContext'
import { HandtekeningPad } from '@/ontwerp/HandtekeningPad'
import { Icon } from '@/ontwerp/Icon'
import { StatusWeergave } from '@/ontwerp/StatusWeergave'
import { useThema } from '@/ontwerp/ThemaProvider'
import { isGetekendeHandtekening } from '@/vragenlijsten/handtekening'
import { overeenkomstRegels } from '@/zorg/overeenkomst'
import './overeenkomst.css'

export function OvereenkomstPagina() {
  const { id = '' } = useParams()
  const crm = krijgCrm()
  const navigate = useNavigate()
  const { t } = useTaal()
  const { setMerk } = useThema()
  const { data, status, foutTekst } = useCrmQuery(() => crm.haalOvereenkomst(id), [id])
  const [akkoord, setAkkoord] = useState(false)
  const [handtekening, setHandtekening] = useState('')
  const [fout, setFout] = useState('')
  const [bezig, setBezig] = useState(false)

  useEffect(() => {
    if (data?.merk) setMerk(data.merk)
  }, [data?.merk, setMerk])

  async function onderteken() {
    if (!akkoord) {
      setFout(t.zorg.overeenkomstAkkoordNodig)
      return
    }
    if (!isGetekendeHandtekening(handtekening)) {
      setFout(t.zorg.overeenkomstHandtekeningNodig)
      return
    }
    setBezig(true)
    setFout('')
    try {
      await crm.ondertekenOvereenkomst(id, handtekening)
      navigate(`/zorg/${id}`, { replace: true })
    } catch (oorzaak) {
      const melding =
        oorzaak instanceof ApiFout && oorzaak.message ? oorzaak.message : VEILIGE_FOUTMELDING
      setFout(melding)
    } finally {
      setBezig(false)
    }
  }

  if (status !== 'klaar' || !data) {
    return <StatusWeergave status={status} foutTekst={foutTekst} />
  }

  const regels = overeenkomstRegels(data)

  return (
    <div className="overeenkomst-pagina">
      <p>
        <Link className="terug-link" to={`/zorg/${id}`}>
          <Icon name="chevron-left" size={15} />
          {t.zorg.terugNaarTraject}
        </Link>
      </p>
      <h1 className="pagina-titel pagina-titel--sm">{t.zorg.overeenkomstTitel}</h1>

      <div className="overeenkomst-grid">
        <article className="overeenkomst-document">
          <p className="overeenkomst-document__label">{t.zorg.overeenkomstDocument}</p>
          <h2>Behandelingsovereenkomst</h2>
          <p>
            Deze behandelingsovereenkomst hoort bij je zorgtraject. De gegevens hieronder komen uit je
            dossier.
          </p>
          <dl className="overeenkomst-regels">
            {regels.map((regel) => (
              <div key={regel.label}>
                <dt>{regel.label}</dt>
                <dd>{regel.waarde}</dd>
              </div>
            ))}
          </dl>
          <p>
            {data.ondertekend
              ? 'Je hebt deze behandelingsovereenkomst ondertekend. De getekende versie staat bij Bestanden.'
              : 'Lees de overeenkomst en zet rechts je handtekening. Na bevestiging staat de ondertekende versie bij Bestanden.'}
          </p>
          {data.documentId ? (
            <Link className="overeenkomst-document__link" to={`/bestanden/${data.documentId}`}>
              Document openen
            </Link>
          ) : null}
        </article>

        <aside className="overeenkomst-teken">
          <h2>{data.ondertekend ? 'Ondertekend' : 'Ondertekenen'}</h2>
          {data.ondertekend ? (
            <>
              <p>De handtekening is vastgelegd bij deze behandelingsovereenkomst.</p>
              <Link className="btn btn--primair btn--pill" to={`/zorg/${id}`}>
                Terug naar zorgtraject
              </Link>
            </>
          ) : (
            <>
              <p>
                Lees het document en zet hieronder je handtekening. De ondertekende versie komt terug
                in Bestanden.
              </p>
              <div className="check-rij">
                <label>
                  <input
                    type="checkbox"
                    checked={akkoord}
                    onChange={(event) => {
                      setAkkoord(event.target.checked)
                      if (event.target.checked) setFout('')
                    }}
                  />
                  <span>Ik heb het document gelezen en ga akkoord</span>
                </label>
              </div>
              <div className="veld">
                <label htmlFor="overeenkomst-handtekening">Handtekening</label>
                <HandtekeningPad
                  id="overeenkomst-handtekening"
                  value={handtekening}
                  onChange={(waarde) => {
                    setHandtekening(waarde)
                    if (isGetekendeHandtekening(waarde)) setFout('')
                  }}
                  invalid={Boolean(fout) && !isGetekendeHandtekening(handtekening)}
                />
              </div>
              {fout ? <p className="veld__fout">{vertaalBekendeMelding(fout, t)}</p> : null}
              <button
                type="button"
                className="btn btn--primair btn--pill overeenkomst-teken__knop"
                onClick={() => void onderteken()}
                disabled={bezig}
              >
                {bezig ? 'Bezig met opslaan…' : 'Ondertekenen en bevestigen'}
              </button>
              <p className="overeenkomst-teken__hint">
                Datum en tijdstip worden bij je handtekening vastgelegd.
              </p>
            </>
          )}
        </aside>
      </div>
    </div>
  )
}
