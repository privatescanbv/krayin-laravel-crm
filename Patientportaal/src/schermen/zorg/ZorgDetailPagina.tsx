import { Link, useParams } from 'react-router-dom'
import { useEffect, useMemo, useState } from 'react'
import { krijgCrm } from '@/api'
import { useCrmQuery } from '@/app/useCrmQuery'
import { formatDatumTijd, formatTijd } from '@/app/datums'
import { StatusWeergave } from '@/ontwerp/StatusWeergave'
import { Icon } from '@/ontwerp/Icon'
import { useTaal } from '@/i18n/taalContext'
import { useThema } from '@/ontwerp/ThemaProvider'
import type { Afspraak, DocumentItem, OpenActie, Zorgtraject } from '@/api/types'
import { maakVragenlijstDownload, moetVragenlijstPdfMaken } from '@/bestanden/vragenlijstDownload'
import { downloadBestandsnaam } from '@/bestanden/documentDownload'
import { isOvereenkomstHandtekening } from '@/zorg/overeenkomst'
import { UploadModal, type UploadVoorkeur } from '@/schermen/bestanden/UploadModal'

const FASEN_HP = ['Voorbereiding', 'Wachten op je operatie', 'Dag van je operatie', 'Herstel en nazorg']
const FASEN_PS = ['Voorbereiding', 'Wachten op je onderzoek', 'Dag van je onderzoek', 'Uitslag en nazorg']

function trajectStapIndex(z: Zorgtraject): number {
  if (!z.actief) return 3
  const tekst = z.faseNu.toLowerCase()
  if (tekst.includes('nazo') || tekst.includes('afrond') || tekst.includes('herstel') || tekst.includes('uitslag')) {
    return 3
  }
  if (tekst.includes('dag van')) return 2
  if (
    tekst.includes('wacht') ||
    tekst.includes('onderz') ||
    tekst.includes('gepland') ||
    (tekst.includes('scan') && !tekst.includes('privatescan'))
  ) {
    return 2
  }
  if (tekst.includes('voorb')) return 0
  return 0
}

function tijdlijnChip(tag: string): string {
  const t = tag.toLowerCase()
  if (t.includes('afgerond') || t.includes('verzonden')) return 'is-afgerond'
  if (t.includes('gepland')) return 'is-gepland'
  if (t.includes('gestart') || t.includes('open') || t.includes('nieuw') || t.includes('te doen')) return 'is-open'
  return 'is-volgt'
}

function afspraakKop(afspraak: Afspraak): string {
  const titel = afspraak.titel.toLowerCase()
  if (titel.includes('intake')) return 'Intake'
  if (titel.includes('operatie')) return 'Operatie'
  return afspraak.titel
}

function afspraakTijd(afspraak: Afspraak): string {
  const tijd = formatTijd(afspraak.start)
  if (tijd) return tijd
  return formatDatumTijd(afspraak.start) || 'Tijd volgt'
}

interface TrajectBestandRij {
  sleutel: string
  label: string
  groep: 'voorbereiding' | 'verzekering' | 'uitslag'
  document: DocumentItem
}

function documentHoortBijTraject(doc: DocumentItem, traject: Zorgtraject): boolean {
  if (doc.trajectId) return doc.trajectId === traject.id
  const label = (doc.trajectLabel ?? '').trim().toLowerCase()
  const titel = traject.titel.trim().toLowerCase()
  return Boolean(label && titel && (label === titel || label.includes(titel) || titel.includes(label)))
}

function groepVanDocument(doc: DocumentItem): TrajectBestandRij['groep'] {
  const tekst = `${doc.categorie} ${doc.type} ${doc.titel}`.toLowerCase()
  if (doc.categorie === 'financieel' || tekst.includes('factuur') || tekst.includes('kosten') || tekst.includes('verzeker')) {
    return 'verzekering'
  }
  if (doc.categorie === 'mri' || tekst.includes('uitslag') || tekst.includes('verslag') || tekst.includes('beeld')) {
    return 'uitslag'
  }
  return 'voorbereiding'
}

function bouwBestandRijen(traject: Zorgtraject, documenten: DocumentItem[]): TrajectBestandRij[] {
  return documenten
    .filter((doc) => {
      if (!documentHoortBijTraject(doc, traject) || isOvereenkomstHandtekening(doc)) return false
      const ondertekend = documenten.some(
        (ander) =>
          documentHoortBijTraject(ander, traject) &&
          ander.titel.toLowerCase().includes('behandelingsovereenkomst ondertekend'),
      )
      if (ondertekend && doc.titel.trim().toLowerCase() === 'behandelingsovereenkomst') return false
      return true
    })
    .map((doc) => ({
      sleutel: doc.id,
      label: doc.titel,
      groep: groepVanDocument(doc),
      document: doc,
    }))
}

function BestandRij({ rij }: { rij: TrajectBestandRij }) {
  const crm = krijgCrm()

  async function download() {
    const bestand = moetVragenlijstPdfMaken(rij.document)
      ? await maakVragenlijstDownload(crm, rij.document)
      : {
          blob: await crm.downloadDocument(rij.document.id),
          naam: downloadBestandsnaam(rij.document),
        }
    const url = URL.createObjectURL(bestand.blob)
    const a = document.createElement('a')
    a.href = url
    a.download = bestand.naam
    a.click()
    window.setTimeout(() => URL.revokeObjectURL(url), 1500)
  }

  return (
    <div className="traject-bestand">
      <Link to={`/bestanden/${rij.document.id}`} className="traject-bestand__link">
        <Icon name="file-text" size={17} />
        <span>{rij.label}</span>
      </Link>
      <button type="button" className="traject-bestand__download" onClick={() => void download()} aria-label={`Download ${rij.label}`}>
        <Icon name="download" size={16} />
      </button>
    </div>
  )
}

export function ZorgDetailPagina() {
  const { t } = useTaal()
  const { id = '' } = useParams()
  const crm = krijgCrm()
  const { setMerk } = useThema()
  const { data, status, foutTekst, herlaad } = useCrmQuery(() => crm.haalTraject(id), [id])
  const documentenQuery = useCrmQuery(() => crm.haalDocumenten(), [])
  const contextQuery = useCrmQuery(() => crm.haalDossierContext(id).catch(() => null), [id])
  const context = contextQuery.data
  const herlaadDocumenten = documentenQuery.herlaad
  const [faqOpen, setFaqOpen] = useState(0)
  const [uploadActie, setUploadActie] = useState<OpenActie | null>(null)

  const uploadVoorkeur: UploadVoorkeur | undefined = uploadActie
    ? {
        titel: uploadActie.uploadTitel || uploadActie.titel,
        typeId: uploadActie.uploadTypeId,
        typeLabel: uploadActie.uploadTypeLabel,
        trajectId: uploadActie.trajectId || id,
      }
    : undefined

  useEffect(() => {
    if (data?.merk) setMerk(data.merk)
  }, [data?.merk, setMerk])

  useEffect(() => {
    if (!data?.actief || !(data.acties ?? []).some((actie) => actie.type === 'ondertekenen')) return
    let bezig = true
    void crm
      .zorgOvereenkomstAan(data.id)
      .then(() => {
        if (bezig) void herlaadDocumenten()
      })
      .catch(() => undefined)
    return () => {
      bezig = false
    }
  }, [crm, data?.actief, data?.id, herlaadDocumenten])

  const bestandRijen = useMemo(
    () => (data ? bouwBestandRijen(data, documentenQuery.data ?? []) : []),
    [data, documentenQuery.data],
  )

  if (status !== 'klaar' || !data) {
    return <StatusWeergave status={status} foutTekst={foutTekst} />
  }

  const stap = trajectStapIndex(data)
  const fasen = data.merk === 'herniapoli' ? FASEN_HP : FASEN_PS
  const verzonden = (data.vragenlijsten ?? []).filter((lijst) => lijst.status === 'verzonden')
  const voorbereiding = bestandRijen.filter((rij) => rij.groep === 'voorbereiding')
  const verzekering = bestandRijen.filter((rij) => rij.groep === 'verzekering')
  const uitslagen = bestandRijen.filter((rij) => rij.groep === 'uitslag')
  const eersteActie = data.acties[0]

  return (
    <div className="zorg-detail" data-merk={data.merk === 'herniapoli' ? 'herniapoli' : 'privatescan'}>
      {eersteActie ? (
        eersteActie.type === 'upload' ? (
          <button type="button" className="taak-balk" onClick={() => setUploadActie(eersteActie)}>
            <span className="taak-balk__chip">Nog te doen</span>
            <span className="taak-balk__titel">
              {data.acties.length === 1
                ? eersteActie.titel
                : `Nog ${data.acties.length} taken voor ${data.titel}`}
            </span>
            <span className="btn btn--primair btn--pill btn--sm">
              Ga verder
              <Icon name="arrow-right" size={15} />
            </span>
          </button>
        ) : (
          <Link className="taak-balk" to={eersteActie.doelPad}>
            <span className="taak-balk__chip">
              {eersteActie.type === 'ondertekenen' ? 'Nog te ondertekenen' : 'Nog te doen'}
            </span>
            <span className="taak-balk__titel">
              {data.acties.length === 1
                ? eersteActie.titel
                : `Nog ${data.acties.length} taken voor ${data.titel}`}
            </span>
            <span className="btn btn--primair btn--pill btn--sm">
              Ga verder
              <Icon name="arrow-right" size={15} />
            </span>
          </Link>
        )
      ) : null}

      <p>
        <Link className="terug-link" to="/zorg">
          <Icon name="chevron-left" size={15} />
          Alle zorgtrajecten
        </Link>
      </p>

      <header className="zorg-hero">
        <div className="zorg-hero__kop">
          <div>
            {data.merk === 'herniapoli' ? (
              <img src="/merken/herniapoli-logo.svg" alt="Herniapoli" className="zorg-hero__logo zorg-hero__logo--hp" />
            ) : (
              <img src="/merken/privatescan-logo.png" alt="Privatescan" className="zorg-hero__logo zorg-hero__logo--ps" />
            )}
            <h1>{data.titel}</h1>
          </div>
          {!data.actief || data.merk === 'privatescan' ? (
            <span className={`form-flow__status${data.actief ? '' : ' is-voltooid'}`}>
              {data.actief ? data.faseNu : 'Afgerond'}
            </span>
          ) : null}
        </div>
        <div className="zorg-stappen">
          {fasen.map((fase, i) => (
            <div key={fase} className="zorg-stappen__item">
              <span
                className={`zorg-stappen__balk${i < stap ? ' is-aan' : ''}${i === stap ? ' is-nu' : ''}`}
              />
              <span className={`zorg-stappen__label${i === stap ? ' is-nu' : ''}${i > stap ? ' is-later' : ''}`}>
                {fase}
              </span>
            </div>
          ))}
        </div>
      </header>

      {context?.modules.includes('info_cards') ? (
        <p>
          <Link className="link-pijl" to={`/zorg/${id}/infokaarten`}>
            Infokaarten bekijken
          </Link>
        </p>
      ) : null}

      {data.typeLabel || ((context?.scopes.includes('financial') ?? true) && (data.betaalStatus || data.openstaandBedrag != null)) || (data.features && data.features.length > 0) ? (
        <section className="panel">
          <h2 className="sectie-titel">Trajectgegevens</h2>
          {data.typeLabel ? (
            <div className="kv" data-m="kv">
              <span className="kv__label">Type</span>
              <span className="kv__waarde">{data.typeLabel}</span>
            </div>
          ) : null}
          {(context?.scopes.includes('financial') ?? true) && data.betaalStatus ? (
            <div className="kv" data-m="kv">
              <span className="kv__label">Betaalstatus</span>
              <span className="kv__waarde">{data.betaalStatus}</span>
            </div>
          ) : null}
          {(context?.scopes.includes('financial') ?? true) && data.openstaandBedrag != null ? (
            <div className="kv" data-m="kv">
              <span className="kv__label">Openstaand bedrag</span>
              <span className="kv__waarde">
                {new Intl.NumberFormat('nl-NL', { style: 'currency', currency: 'EUR' }).format(data.openstaandBedrag)}
              </span>
            </div>
          ) : null}
          {data.features && data.features.length > 0 ? (
            <div className="kv" data-m="kv">
              <span className="kv__label">Onderdelen</span>
              <span className="kv__waarde">{data.features.join(', ')}</span>
            </div>
          ) : null}
        </section>
      ) : null}

      <div className="zorg-grid" data-m="stack-l">
        <div className="zorg-detail__hoofd">
          {data.acties.length > 0 ? (
            <section className="peach-panel">
              <div className="peach-panel__kop">
                <span className="peach-panel__icoon">
                  <Icon name="list" size={21} />
                </span>
                <div style={{ flex: 1 }}>
                  <div className="u-gap-acties u-between" style={{ alignItems: 'center' }}>
                    <h2>Door jou te doen</h2>
                    <span className="peach-panel__telling">{data.acties.length} open</span>
                  </div>
                  <p className="peach-panel__sub">Dit hebben we van je nodig voordat we verder kunnen.</p>
                </div>
              </div>
              {data.acties.map((actie) => {
                const inhoud = (
                  <>
                    <span className="act-rij__icoon">
                      <Icon
                        name={
                          actie.type === 'betalen'
                            ? 'card'
                            : actie.type === 'upload'
                              ? 'upload'
                              : actie.type === 'ondertekenen'
                                ? 'pen'
                                : 'clipboard'
                        }
                        size={18}
                      />
                    </span>
                    <span className="act-rij__tekst">
                      <span className="act-rij__titel">{actie.titel}</span>
                      {actie.nodigVoor ? <span className="rij-lijst__meta">{actie.nodigVoor}</span> : null}
                    </span>
                    <span className="btn btn--primair btn--pill btn--sm">{actie.cta}</span>
                  </>
                )
                if (actie.type === 'upload') {
                  return (
                    <button
                      key={actie.id}
                      type="button"
                      className="act-rij"
                      data-m="actrow"
                      onClick={() => setUploadActie(actie)}
                    >
                      {inhoud}
                    </button>
                  )
                }
                return (
                  <Link key={actie.id} to={actie.doelPad} className="act-rij" data-m="actrow">
                    {inhoud}
                  </Link>
                )
              })}
            </section>
          ) : null}

          {verzonden.length > 0 ? (
            <section className="panel zorg-afgerond">
              {verzonden.map((lijst) => {
                const pad = lijst.documentId ? `/bestanden/${lijst.documentId}` : `/vragenlijsten/${lijst.id}`
                return (
                  <Link key={lijst.id} to={pad} className="zorg-afgerond__item">
                    <span className="zorg-afgerond__vink" aria-hidden>
                      <Icon name="check" size={14} />
                    </span>
                    {t.zorg.vragenlijstVerzonden(lijst.titel)}
                  </Link>
                )
              })}
            </section>
          ) : null}

          {data.afspraken.length > 0 ? (
            <section>
              <h2 className="sectie-titel">
                {data.afspraken.length === 1
                  ? 'Je afspraak'
                  : data.afspraken.length === 2
                    ? 'Je twee afspraken'
                    : data.afspraken.length === 3
                      ? 'Je drie afspraken'
                      : 'Je afspraken'}
              </h2>
              <div className="zorg-afspraken">
                {data.afspraken.map((afspraak) => (
                  <Link key={afspraak.id} to={`/afspraken/${afspraak.id}`} className="zorg-afspraak">
                    <span className="zorg-afspraak__soort">{afspraakKop(afspraak)}</span>
                    <strong>{formatDatumTijd(afspraak.start).split(' ')[0]}</strong>
                    {afspraak.onderdelen && afspraak.onderdelen.length > 1
                      ? afspraak.onderdelen.map((onderdeel) => (
                          <span key={onderdeel}>{onderdeel}</span>
                        ))
                      : null}
                    <span>
                      <Icon name="clock" size={16} />
                      {afspraakTijd(afspraak)}
                    </span>
                    <span>
                      <Icon name="map-pin" size={16} />
                      {afspraak.locatie}
                    </span>
                  </Link>
                ))}
              </div>
            </section>
          ) : null}
        </div>

        <aside className="zorg-detail__zij">
          {context && !context.modules.includes('documents') ? null : bestandRijen.length === 0 ? (
            <section className="prep-aside">
              <h2>Bestanden</h2>
              <p className="prep-aside__lead">Er staan nog geen bestanden bij dit traject.</p>
            </section>
          ) : null}
          {voorbereiding.length > 0 ? (
            <section className="prep-aside">
              <h2>Voorbereiding</h2>
              {voorbereiding.map((rij) => (
                <BestandRij key={rij.sleutel} rij={rij} />
              ))}
            </section>
          ) : null}
          {verzekering.length > 0 ? (
            <section className="prep-aside">
              <h2>Voor jouw zorgverzekering</h2>
              <p className="prep-aside__lead">
                Deze stukken heb je nodig als je de behandeling indient bij je zorgverzekeraar.
              </p>
              {verzekering.map((rij) => (
                <BestandRij key={rij.sleutel} rij={rij} />
              ))}
            </section>
          ) : null}
          {uitslagen.length > 0 ? (
            <section className="prep-aside">
              <h2>Uitslagen en beelden</h2>
              {uitslagen.map((rij) => (
                <BestandRij key={rij.sleutel} rij={rij} />
              ))}
            </section>
          ) : null}
        </aside>
      </div>

      <section className="panel zorg-tijdlijn">
        <h2 className="sectie-titel">Tijdlijn</h2>
        <p className="pagina-lead pagina-lead--kort">Wat er is gebeurd en wat er nog komt.</p>
        <div className="tl-zorg" data-m="tl">
          {data.tijdlijn.map((item, i) => {
            const isLaatste = i === data.tijdlijn.length - 1
            const inhoud = (
              <>
                <time className="tl-zorg__wanneer rij-lijst__meta" dateTime={item.wanneer}>
                  {formatDatumTijd(item.wanneer)}
                </time>
                <span className="tl-zorg__rail" aria-hidden>
                  <span className="tl-zorg__dot" />
                  {!isLaatste ? <span className="tl-zorg__lijn" /> : null}
                </span>
                <span className="tl-zorg__hoofd">
                  <span>
                    <span className="rij-lijst__titel rij-lijst__titel--sm">{item.titel}</span>
                    {item.sub ? <span className="tl-zorg__sub">{item.sub}</span> : null}
                  </span>
                  <span className={`rij-lijst__chip ${tijdlijnChip(item.tag ?? item.type)}`}>
                    {item.tag ?? item.type}
                  </span>
                </span>
              </>
            )
            return item.objectPad ? (
              <Link key={item.id} to={item.objectPad} className={`tl-zorg__rij${isLaatste ? ' is-laatste' : ''}`}>
                {inhoud}
              </Link>
            ) : (
              <div key={item.id} className={`tl-zorg__rij${isLaatste ? ' is-laatste' : ''}`}>
                {inhoud}
              </div>
            )
          })}
        </div>
      </section>

      {data.faq && data.faq.length > 0 ? (
        <section className="panel zorg-faq">
          <h2 className="sectie-titel">Veelgestelde vragen</h2>
          {data.faq.map((item, i) => {
            const open = faqOpen === i
            return (
              <div key={item.vraag} className="zorg-faq__item">
                <button
                  type="button"
                  className="zorg-faq__vraag"
                  aria-expanded={open}
                  onClick={() => setFaqOpen(open ? -1 : i)}
                >
                  <span>{item.vraag}</span>
                  <span className="zorg-faq__icoon">
                    <Icon name={open ? 'x' : 'plus'} size={16} />
                  </span>
                </button>
                {open ? <p>{item.antwoord}</p> : null}
              </div>
            )
          })}
        </section>
      ) : null}

      <UploadModal
        open={Boolean(uploadActie)}
        voorkeur={uploadVoorkeur}
        onSluit={() => setUploadActie(null)}
        onKlaar={() => {
          setUploadActie(null)
          void herlaad()
          void herlaadDocumenten()
        }}
      />
    </div>
  )
}
