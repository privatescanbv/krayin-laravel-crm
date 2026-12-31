import { useCallback, useEffect, useMemo, useRef, useState, type FormEvent } from 'react'
import { Link, useLocation, useNavigate, useParams } from 'react-router-dom'
import { krijgCrm } from '@/api'
import { useCrmQuery } from '@/app/useCrmQuery'
import type { Bericht, BerichtConversatie } from '@/api/types'
import {
  berichtenVanGesprek,
  berichtPast,
  eersteTreffer,
  gesprekPast,
  normaliseerZoek,
  snippetVan,
} from '@/berichten/gesprekZoek'
import { ZoekMarkering } from '@/berichten/ZoekMarkering'
import { StatusWeergave } from '@/ontwerp/StatusWeergave'
import { Icon } from '@/ontwerp/Icon'
import { useToast } from '@/ontwerp/Toast'
import { useTaal } from '@/i18n/taalContext'
import { BerichtBijlagen } from '@/berichten/BerichtBijlagen'
import { BerichtMediaBalk } from '@/berichten/BerichtMediaBalk'
import { GesprekRij } from './GesprekRij'
import { bereidBijlageVoor, standaardBerichtTekst } from '@/berichten/bijlageVoorbereiden'
import { verversNavigatieBadges } from '@/ontwerp/navigatie'
import { formatBerichtKlok, formatChatDag } from '@/berichten/gesprekTijd'
import { leesDossierKeuze } from '@/api/dossierKeuze'

export function ConversatiePagina() {
  const { t } = useTaal()
  const { id = '' } = useParams()
  const locatie = useLocation()
  const startZoek =
    typeof (locatie.state as { zoek?: unknown } | null)?.zoek === 'string'
      ? String((locatie.state as { zoek: string }).zoek)
      : ''
  const navigate = useNavigate()
  const crm = krijgCrm()
  const toast = useToast()
  // Alleen berichten via useCrmQuery; gesprekslijst pas ná chat klaar (geen parallelle 429).
  const { data, status, herlaad, foutTekst } = useCrmQuery(() => crm.haalBerichten(id), [id])
  const [conversatiesData, setConversatiesData] = useState<BerichtConversatie[] | null>(null)
  const [, setConversatiesStatus] = useState<'laden' | 'klaar' | 'leeg'>('laden')
  const [tekst, setTekst] = useState('')
  const [bijlagen, setBijlagen] = useState<File[]>([])
  const [bezig, setBezig] = useState(false)
  const [zoek, setZoek] = useState(() => startZoek)
  const [chatZoek, setChatZoek] = useState(() => startZoek)
  const [zoekIndex, setZoekIndex] = useState<Bericht[] | null>(null)
  const tekstRef = useRef<HTMLInputElement>(null)
  const eindeRef = useRef<HTMLDivElement>(null)
  const gelezenVoor = useRef('')

  const laadConversaties = useCallback(() => {
    setConversatiesStatus('laden')
    return crm
      .haalConversaties()
      .then((lijst) => {
        setConversatiesData(lijst)
        setConversatiesStatus(lijst.length === 0 ? 'leeg' : 'klaar')
      })
      .catch(() => {
        setConversatiesData([])
        setConversatiesStatus('leeg')
      })
  }, [crm])

  // Hard gate: nooit /conversations starten zolang berichten nog 'laden'.
  useEffect(() => {
    if (status === 'laden') return
    let actief = true
    void crm
      .haalConversaties()
      .then((lijst) => {
        if (!actief) return
        setConversatiesData(lijst)
        setConversatiesStatus(lijst.length === 0 ? 'leeg' : 'klaar')
      })
      .catch(() => {
        if (!actief) return
        setConversatiesData([])
        setConversatiesStatus('leeg')
      })
    return () => {
      actief = false
    }
  }, [crm, status, id])

  useEffect(() => {
    if (status === 'laden') return
    let actief = true
    void crm
      .haalBerichten('inbox')
      .then((lijst) => {
        if (actief) setZoekIndex(lijst)
      })
      .catch(() => {
        if (actief) setZoekIndex([])
      })
    return () => {
      actief = false
    }
  }, [crm, status, id])

  useEffect(() => {
    const term = chatZoek.trim()
    if (term) {
      document.querySelector('.chat-bericht.is-treffer')?.scrollIntoView({ block: 'center' })
      return
    }
    eindeRef.current?.scrollIntoView({ block: 'end' })
  }, [data, id, chatZoek])

  useEffect(() => {
    if (status !== 'klaar' || gelezenVoor.current === id) return
    gelezenVoor.current = id
    void crm
      .markeerBerichtenGelezen()
      .then(() => {
        verversNavigatieBadges()
      })
      .catch(() => {
        gelezenVoor.current = ''
      })
  }, [crm, status, id])

  useEffect(() => {
    if (id !== 'inbox') return
    const lijst = conversatiesData ?? []
    if (lijst.length === 1 && lijst[0]) {
      navigate(`/berichten/${lijst[0].id}`, { replace: true })
    }
  }, [conversatiesData, id, navigate])

  const actief =
    conversatiesData?.find((c) => c.id === id) ??
    (id === 'inbox' && conversatiesData?.length === 1 ? conversatiesData[0] : undefined)
  const zoekTerm = normaliseerZoek(zoek)
  const chatZoekTerm = normaliseerZoek(chatZoek)
  const gefilterd = useMemo(() => {
    const list = conversatiesData ?? []
    if (!zoekTerm) return list
    return list.filter((gesprek) => gesprekPast(gesprek, zoekIndex ?? [], zoekTerm))
  }, [conversatiesData, zoekIndex, zoekTerm])
  const chatTreffers = useMemo(() => {
    if (!chatZoekTerm) return data ?? []
    return (data ?? []).filter((bericht) => berichtPast(bericht, chatZoekTerm))
  }, [chatZoekTerm, data])

  const kanVersturen = Boolean(tekst.trim() || bijlagen.length > 0)

  async function verstuur(e: FormEvent) {
    e.preventDefault()
    if (!kanVersturen || bezig) return
    setBezig(true)
    try {
      const klaar = await Promise.all(bijlagen.map((bestand) => bereidBijlageVoor(bestand)))
      await crm.verzendBericht({
        conversatieId: id,
        categorie: actief?.categorie ?? 'Algemeen',
        tekst: standaardBerichtTekst(tekst, klaar),
        bijlagen: klaar,
      })
      setTekst('')
      setBijlagen([])
      void herlaad()
      void laadConversaties()
      void crm.haalBerichten('inbox').then(setZoekIndex).catch(() => setZoekIndex([]))
    } catch (err) {
      toast.fout(err instanceof Error ? err.message : t.meldingen.berichtMislukt)
    } finally {
      setBezig(false)
    }
  }

  return (
    <div className="chat-pagina">
      <div className="sectie-kop sectie-kop--spread" style={{ alignItems: 'flex-start' }}>
        <div>
          <h1 className="pagina-titel pagina-titel--sm">{t.berichten.titel}</h1>
          <p className="pagina-lead" style={{ marginBottom: 0 }}>
            Niet bedoeld voor spoed.
          </p>
        </div>
        <Link className="btn btn--primair btn--pill btn--sm" to="/berichten/nieuw">
          Nieuw gesprek
        </Link>
      </div>

      <div className="berichten-split is-chat-only u-mt-15">
        <div className="berichten-split__lijst">
          <div className="berichten-split__zoek">
            <input
              type="search"
              placeholder={t.berichten.zoekPlaceholder}
              value={zoek}
              onChange={(e) => setZoek(e.target.value)}
              aria-label={t.berichten.zoeken}
            />
          </div>
          <div className="berichten-split__threads">
            {gefilterd.length === 0 ? (
              <p className="berichten-split__leeg" role="status">
                {zoekTerm ? t.berichten.geenChats : t.berichten.geenGesprekken}
              </p>
            ) : (
              gefilterd.map((gesprek) => {
                const treffer = zoekTerm
                  ? eersteTreffer(berichtenVanGesprek(zoekIndex ?? [], gesprek.id), zoekTerm)
                  : undefined
                const snippetBron = treffer?.tekst || treffer?.bijlagen?.[0]?.naam || ''
                return (
                  <GesprekRij
                    key={gesprek.id}
                    gesprek={gesprek}
                    actief={gesprek.id === id}
                    zoek={zoek}
                    snippet={snippetBron ? snippetVan(snippetBron, zoekTerm) : undefined}
                  />
                )
              })
            )}
          </div>
        </div>

        <div className="berichten-split__chat">
          <div className="chat-kop">
            <Link className="chat-kop__terug" to="/berichten" aria-label={t.berichten.terugGesprekken}>
              <Icon name="chevron-left" size={18} />
              {t.berichten.alleGesprekken}
            </Link>
            <div className="chat-kop__rij">
              <h2>{actief?.titel ?? 'Gesprek'}</h2>
              {actief?.merk === 'herniapoli' ? (
                <img src="/merken/herniapoli-logo.svg" alt="Herniapoli" className="chat-kop__merk chat-kop__merk--hp" />
              ) : actief?.merk === 'privatescan' ? (
                <img src="/merken/privatescan-logo.png" alt="Privatescan" className="chat-kop__merk chat-kop__merk--ps" />
              ) : null}
            </div>
            <div className="chat-kop__zoek">
              <input
                type="search"
                placeholder={t.berichten.zoekInGesprek}
                value={chatZoek}
                onChange={(e) => setChatZoek(e.target.value)}
                aria-label={t.berichten.zoekInGesprek}
              />
              {chatZoekTerm ? (
                <p className="chat-kop__zoek-status" role="status">
                  {chatTreffers.length === 0
                    ? t.berichten.geenBerichtenInGesprek
                    : t.berichten.treffers(chatTreffers.length)}
                </p>
              ) : null}
            </div>
          </div>

          <StatusWeergave status={status} foutTekst={foutTekst}>
            <div className="chat-bubbles">
              {(data ?? []).map((b, index, lijst) => {
                const vorige = lijst[index - 1]
                const nieuweDag = !vorige || formatChatDag(vorige.verzondenOp) !== formatChatDag(b.verzondenOp)
                const zelf = b.van === 'patient'
                const treffer = Boolean(chatZoekTerm && berichtPast(b, chatZoekTerm))
                return (
                  <div key={b.id} className="chat-bericht-groep">
                    {nieuweDag ? (
                      <div className="chat-dag">
                        <span />
                        <span>{formatChatDag(b.verzondenOp)}</span>
                        <span />
                      </div>
                    ) : null}
                    <div
                      className={`chat-bericht chat-bericht--${zelf ? 'zelf' : 'zorg'}${treffer ? ' is-treffer' : ''}${chatZoekTerm && !treffer ? ' is-gedimd' : ''}`}
                    >
                      <div className="chat-bericht__meta">
                        <span className="chat-bericht__van">{zelf ? 'Jij' : b.afzender || 'Zorgteam'}</span>
                        <span className="chat-bericht__tijd">{formatBerichtKlok(b.verzondenOp)}</span>
                      </div>
                      <div className={`bubble bubble--${zelf ? 'zelf' : 'zorg'}`}>
                        <ZoekMarkering tekst={b.tekst} zoek={chatZoek} />
                        {b.bijlagen && b.bijlagen.length > 0 ? (
                          <BerichtBijlagen berichtId={b.id} bijlagen={b.bijlagen} />
                        ) : null}
                        {b.status === 'concept' ? <span className="bubble__tijd">{t.berichten.concept}</span> : null}
                        {zelf && b.status === 'verzonden' ? (
                          <span
                            className={`bubble__status${b.gelezen ? ' is-gelezen' : ''}`}
                            title={b.gelezen ? 'Gelezen door het zorgteam' : 'Verzonden'}
                            aria-label={b.gelezen ? 'Gelezen door het zorgteam' : 'Verzonden'}
                          >
                            <Icon name={b.gelezen ? 'checks' : 'check'} size={14} />
                          </span>
                        ) : null}
                      </div>
                    </div>
                  </div>
                )
              })}
              <div ref={eindeRef} />
            </div>
            {(() => {
              const keuze = leesDossierKeuze()
              return keuze?.soort === 'gemachtigde' && !keuze.canAct
            })() ? (
              <p className="pagina-noot">Je kunt dit gesprek lezen. Antwoorden is voor deze machtiging niet toegestaan.</p>
            ) : (
            <form className="chat-composer" onSubmit={(e) => void verstuur(e)}>
              <div className="chat-composer__rij">
                <BerichtMediaBalk
                  veldRef={tekstRef}
                  tekst={tekst}
                  onTekst={setTekst}
                  bijlagen={bijlagen}
                  onBijlagen={setBijlagen}
                  disabled={bezig}
                >
                  <input
                    ref={tekstRef}
                    value={tekst}
                    onChange={(e) => setTekst(e.target.value)}
                    placeholder="Typ je bericht over dit onderwerp"
                    aria-label="Bericht"
                  />
                </BerichtMediaBalk>
                <button
                  type="submit"
                  className="chat-verstuur"
                  disabled={bezig || !kanVersturen}
                  aria-label="Versturen"
                >
                  <span className="chat-composer__verstuur">Versturen</span>
                  <Icon name="send" size={15} />
                </button>
              </div>
              <p className="chat-composer__hint">
                Berichten worden op werkdagen gelezen. Je krijgt meestal binnen één werkdag antwoord.
              </p>
            </form>
            )}
          </StatusWeergave>
        </div>
      </div>
    </div>
  )
}
