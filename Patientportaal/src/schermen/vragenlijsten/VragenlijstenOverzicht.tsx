import { Link } from 'react-router-dom'
import { krijgCrm } from '@/api'
import { useCrmQuery } from '@/app/useCrmQuery'
import { StatusWeergave } from '@/ontwerp/StatusWeergave'
import { Icon } from '@/ontwerp/Icon'
import { useTaal } from '@/i18n/taalContext'
import { formatDatumTijd } from '@/app/datums'
import type { Vragenlijst } from '@/api/types'

function groepeerOpTraject(lijsten: Vragenlijst[]): Array<{ sleutel: string; titel: string; items: Vragenlijst[] }> {
  const groepen = new Map<string, { titel: string; items: Vragenlijst[] }>()
  for (const lijst of lijsten) {
    const sleutel = lijst.trajectId || lijst.trajectLabel || 'zonder-traject'
    const titel = lijst.trajectLabel || 'Zonder zorgtraject'
    const bestaand = groepen.get(sleutel)
    if (bestaand) bestaand.items.push(lijst)
    else groepen.set(sleutel, { titel, items: [lijst] })
  }
  return [...groepen.entries()].map(([sleutel, groep]) => ({ sleutel, ...groep }))
}

export function VragenlijstenOverzicht() {
  const { t } = useTaal()
  const crm = krijgCrm()
  const { data, status, foutTekst } = useCrmQuery(() => crm.haalVragenlijsten(), [])
  const lijsten = data ?? []
  const open = lijsten.filter((v) => v.status !== 'verzonden')
  const groepen = groepeerOpTraject(lijsten)

  return (
    <div>
      <h1 className="pagina-titel pagina-titel--sm">{t.vragenlijsten.titel}</h1>
      <p className="pagina-lead">{t.vragenlijsten.lead}</p>
      <StatusWeergave
        status={status}
        foutTekst={foutTekst}
        leegTekst={t.vragenlijsten.leeg}
      >
        {groepen.map((groep) => (
          <div className="peach-panel" key={groep.sleutel}>
            <div className="peach-panel__kop">
              <span className="peach-panel__icoon">
                <Icon name="clipboard" size={18} />
              </span>
              <div>
                <h2>{groep.titel}</h2>
                <p className="peach-panel__sub">{t.vragenlijsten.openAantal(groep.items.filter((v) => v.status !== 'verzonden').length)}</p>
              </div>
            </div>
            {groep.items.map((v) => (
              <Link key={v.id} to={`/vragenlijsten/${v.id}`} className="act-rij" data-m="actrow">
                <span className="act-rij__icoon">
                  <Icon name="pen" size={16} />
                </span>
                <span className="act-rij__tekst">
                  <span className="act-rij__titel">{v.titel}</span>
                  <span className="rij-lijst__meta">
                    {v.status === 'verzonden'
                      ? t.vragenlijsten.voltooid
                      : v.deadline
                        ? `vóór ${formatDatumTijd(v.deadline)}`
                        : 'Nog invullen'}
                  </span>
                </span>
                <span className="btn btn--primair btn--pill btn--sm">
                  {v.status === 'verzonden' ? t.vragenlijsten.voltooid : t.vragenlijsten.invullen}
                </span>
              </Link>
            ))}
          </div>
        ))}
        {open.length === 0 && lijsten.length > 0 ? (
          <p className="pagina-lead">{t.vragenlijsten.leeg}</p>
        ) : null}
      </StatusWeergave>
    </div>
  )
}
