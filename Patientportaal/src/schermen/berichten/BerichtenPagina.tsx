import { useEffect, useMemo, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { krijgCrm } from '@/api'
import { leesDossierKeuze } from '@/api/dossierKeuze'
import type { Bericht } from '@/api/types'
import { useCrmQuery } from '@/app/useCrmQuery'
import {
  berichtenVanGesprek,
  eersteTreffer,
  gesprekPast,
  normaliseerZoek,
  snippetVan,
} from '@/berichten/gesprekZoek'
import { StatusWeergave } from '@/ontwerp/StatusWeergave'
import { useTaal } from '@/i18n/taalContext'
import { GesprekRij } from './GesprekRij'

export function BerichtenPagina() {
  const { t } = useTaal()
  const crm = krijgCrm()
  const navigate = useNavigate()
  const { data, status, foutTekst, herlaad } = useCrmQuery(() => crm.haalConversaties(), [])
  const [zoek, setZoek] = useState('')
  const [alleBerichten, setAlleBerichten] = useState<Bericht[] | null>(null)

  useEffect(() => {
    if (status === 'laden') return
    let actief = true
    void crm
      .haalBerichten('inbox')
      .then((lijst) => {
        if (actief) setAlleBerichten(lijst)
      })
      .catch(() => {
        if (actief) setAlleBerichten([])
      })
    return () => {
      actief = false
    }
  }, [crm, status])

  const zoekTerm = normaliseerZoek(zoek)
  const berichtenKlaar = alleBerichten != null

  const gefilterd = useMemo(() => {
    const lijst = data ?? []
    if (!zoekTerm) return lijst
    return lijst.filter((gesprek) => gesprekPast(gesprek, alleBerichten ?? [], zoekTerm))
  }, [alleBerichten, data, zoekTerm])

  return (
    <div className="berichten-pagina">
      <div className="berichten-kop">
        <div className="berichten-kop__rij">
          <h1 className="pagina-titel pagina-titel--sm">{t.berichten.titel}</h1>
          {(() => {
            const keuze = leesDossierKeuze()
            return keuze?.soort === 'gemachtigde' && !keuze.canAct
          })() ? null : (
          <Link className="btn btn--primair btn--pill btn--sm" to="/berichten/nieuw">
            Nieuw gesprek
          </Link>
          )}
        </div>
        <p className="berichten-kop__lead">{t.berichten.lead}</p>
        <p className="berichten-kop__spoed">{t.berichten.spoed}</p>
      </div>

      <StatusWeergave
        status={status}
        foutTekst={foutTekst}
        leegTekst={t.berichten.leeg}
        onOpnieuw={() => void herlaad()}
      >
        <div className="berichten-split is-lijst-only u-mt-15" data-m="stack">
          <div className="berichten-split__lijst">
            <div className="berichten-split__zoek">
              <input
                type="search"
                placeholder={t.berichten.zoekPlaceholder}
                value={zoek}
                onChange={(e) => setZoek(e.target.value)}
                aria-label={t.berichten.zoeken}
              />
              {zoekTerm && !berichtenKlaar ? (
                <p className="berichten-split__zoek-status" role="status">
                  {t.berichten.zoekBezig}
                </p>
              ) : null}
            </div>
            <div className="berichten-split__threads">
              {gefilterd.length === 0 ? (
                <p className="berichten-split__leeg" role="status">
                  {zoekTerm && !berichtenKlaar
                    ? t.berichten.zoekBezig
                    : zoekTerm
                      ? t.berichten.geenChats
                      : t.berichten.geenGesprekken}
                </p>
              ) : (
                gefilterd.map((gesprek) => {
                  const treffer = zoekTerm
                    ? eersteTreffer(berichtenVanGesprek(alleBerichten ?? [], gesprek.id), zoekTerm)
                    : undefined
                  const snippetBron = treffer?.tekst || treffer?.bijlagen?.[0]?.naam || ''
                  return (
                    <GesprekRij
                      key={gesprek.id}
                      gesprek={gesprek}
                      zoek={zoek}
                      snippet={snippetBron ? snippetVan(snippetBron, zoekTerm) : undefined}
                    />
                  )
                })
              )}
            </div>
          </div>
          <div className="berichten-split__chat">
            <div className="leegstaat" style={{ margin: 'auto', maxWidth: 320 }}>
              <p>Selecteer een gesprek of start een nieuw gesprek.</p>
              <button
                type="button"
                className="btn btn--primair btn--pill btn--sm"
                onClick={() => navigate('/berichten/nieuw')}
              >
                Nieuw gesprek
              </button>
            </div>
          </div>
        </div>
      </StatusWeergave>
    </div>
  )
}
