import { useEffect, useRef, useState, type ReactNode, type RefObject } from 'react'
import { Icon } from '@/ontwerp/Icon'
import { useToast } from '@/ontwerp/Toast'
import { useTaal } from '@/i18n/taalContext'
import { isAudioBestand } from './bijlageVoorbereiden'

const EMOJIS = [
  '😀', '🙂', '😉', '😊', '😍', '😘', '😅', '😂',
  '🥰', '😇', '🤗', '🤔', '😌', '😢', '😮', '😴',
  '👍', '👎', '👏', '🙏', '💪', '👋', '❤️', '💙',
  '✅', '❌', '⭐', '☀️', '🌙', '🎉', '🩺', '💊',
]

const MAX_BIJLAGEN = 3
const MAX_OPNAME_MS = 120_000

interface Props {
  veldRef: RefObject<HTMLInputElement | HTMLTextAreaElement | null>
  tekst: string
  onTekst: (waarde: string) => void
  bijlagen: File[]
  onBijlagen: (bestanden: File[]) => void
  disabled?: boolean
  meerregels?: boolean
  children: ReactNode
}

function kiesMime(): string {
  if (typeof MediaRecorder === 'undefined') return ''
  const kandidaten = ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4', 'audio/ogg']
  return kandidaten.find((type) => MediaRecorder.isTypeSupported(type)) ?? ''
}

function extensieVanMime(mime: string): string {
  if (mime.includes('mp4')) return 'm4a'
  if (mime.includes('ogg')) return 'ogg'
  return 'webm'
}

export function BerichtMediaBalk({
  veldRef,
  tekst,
  onTekst,
  bijlagen,
  onBijlagen,
  disabled = false,
  meerregels = false,
  children,
}: Props) {
  const { t } = useTaal()
  const toast = useToast()
  const recorderRef = useRef<MediaRecorder | null>(null)
  const chunksRef = useRef<Blob[]>([])
  const streamRef = useRef<MediaStream | null>(null)
  const timerRef = useRef<number | null>(null)
  const bijlagenRef = useRef(bijlagen)
  const [menuOpen, setMenuOpen] = useState(false)
  const [emojiOpen, setEmojiOpen] = useState(false)
  const menuRef = useRef<HTMLDivElement>(null)
  const [opname, setOpname] = useState(false)
  const [seconden, setSeconden] = useState(0)
  const [voorbeelden, setVoorbeelden] = useState<{ naam: string; url: string; soort: string }[]>([])

  useEffect(() => {
    bijlagenRef.current = bijlagen
    const urls = bijlagen.map((bestand) => ({
      naam: bestand.name,
      url: URL.createObjectURL(bestand),
      soort: isAudioBestand(bestand) ? 'audio' : 'bestand',
    }))
    setVoorbeelden(urls)
    return () => {
      for (const item of urls) URL.revokeObjectURL(item.url)
    }
  }, [bijlagen])

  useEffect(() => {
    return () => stopStream()
  }, [])

  useEffect(() => {
    if (!menuOpen && !emojiOpen) return
    function sluit(e: MouseEvent) {
      if (!menuRef.current?.contains(e.target as Node)) {
        setMenuOpen(false)
        setEmojiOpen(false)
      }
    }
    function opToets(e: KeyboardEvent) {
      if (e.key === 'Escape') {
        setMenuOpen(false)
        setEmojiOpen(false)
      }
    }
    document.addEventListener('mousedown', sluit)
    document.addEventListener('keydown', opToets)
    return () => {
      document.removeEventListener('mousedown', sluit)
      document.removeEventListener('keydown', opToets)
    }
  }, [menuOpen, emojiOpen])

  function stopStream() {
    if (timerRef.current != null) {
      window.clearInterval(timerRef.current)
      timerRef.current = null
    }
    streamRef.current?.getTracks().forEach((track) => track.stop())
    streamRef.current = null
    recorderRef.current = null
  }

  function voegEmoji(emoji: string) {
    const veld = veldRef.current
    if (!veld) {
      onTekst(`${tekst}${emoji}`)
      setEmojiOpen(false)
      return
    }
    const start = veld.selectionStart ?? tekst.length
    const eind = veld.selectionEnd ?? tekst.length
    const volgende = `${tekst.slice(0, start)}${emoji}${tekst.slice(eind)}`
    onTekst(volgende)
    setEmojiOpen(false)
    requestAnimationFrame(() => {
      const positie = start + emoji.length
      veld.focus()
      veld.setSelectionRange(positie, positie)
    })
  }

  async function startOpname() {
    if (disabled || opname) return
    if (bijlagen.length >= MAX_BIJLAGEN) {
      toast.fout(t.meldingen.bijlageMax)
      return
    }
    if (!navigator.mediaDevices?.getUserMedia || typeof MediaRecorder === 'undefined') {
      toast.fout(t.meldingen.memoNietOndersteund)
      return
    }
    try {
      const stream = await navigator.mediaDevices.getUserMedia({ audio: true })
      const mime = kiesMime()
      const recorder = mime ? new MediaRecorder(stream, { mimeType: mime }) : new MediaRecorder(stream)
      chunksRef.current = []
      recorder.ondataavailable = (event) => {
        if (event.data.size > 0) chunksRef.current.push(event.data)
      }
      recorder.onstop = () => {
        const type = recorder.mimeType || mime || 'audio/webm'
        const blob = new Blob(chunksRef.current, { type })
        stopStream()
        setOpname(false)
        setSeconden(0)
        if (blob.size === 0) {
          toast.fout(t.meldingen.memoLeeg)
          return
        }
        const bestand = new File([blob], `spraakmemo.${extensieVanMime(type)}`, { type })
        onBijlagen([...bijlagenRef.current, bestand])
      }
      streamRef.current = stream
      recorderRef.current = recorder
      recorder.start()
      setOpname(true)
      setSeconden(0)
      const start = Date.now()
      timerRef.current = window.setInterval(() => {
        const duur = Date.now() - start
        setSeconden(Math.floor(duur / 1000))
        if (duur >= MAX_OPNAME_MS) recorder.stop()
      }, 250)
    } catch {
      stopStream()
      toast.fout(t.meldingen.microfoonNee)
    }
  }

  function stopOpname() {
    const recorder = recorderRef.current
    if (recorder && recorder.state !== 'inactive') recorder.stop()
  }

  return (
    <div className="chat-media">
      {voorbeelden.length > 0 ? (
        <ul className="chat-media__lijst">
          {voorbeelden.map((item, index) => (
            <li key={`${item.naam}-${index}`} className="chat-media__item">
              {item.soort === 'audio' ? <audio src={item.url} controls /> : null}
              <span>{item.naam}</span>
              <button
                type="button"
                className="chat-media__weg"
                aria-label={`${item.naam} verwijderen`}
                disabled={disabled || opname}
                onClick={() => onBijlagen(bijlagen.filter((_, i) => i !== index))}
              >
                <Icon name="x" size={14} />
              </button>
            </li>
          ))}
        </ul>
      ) : null}
      <div className={`chat-veld${meerregels ? ' chat-veld--meerregels' : ''}${opname ? ' is-opname' : ''}`}>
        {children}
        <div className="chat-media__tools" ref={menuRef}>
          {opname ? (
            <>
              <span className="chat-media__opname" role="status">
                {seconden}s
              </span>
              <button
                type="button"
                className="chat-media__knop is-opname"
                aria-label="Opname stoppen"
                disabled={disabled}
                onClick={stopOpname}
              >
                <Icon name="mic" size={18} />
              </button>
            </>
          ) : (
            <button
              type="button"
              className="chat-media__knop"
              aria-label="Berichtopties"
              aria-expanded={menuOpen || emojiOpen}
              disabled={disabled}
              onClick={() => {
                setEmojiOpen(false)
                setMenuOpen((open) => !open)
              }}
            >
              <Icon name="plus" size={18} />
            </button>
          )}
          {menuOpen ? (
            <div className="chat-plusmenu" role="menu" aria-label="Berichtopties">
              <button
                type="button"
                role="menuitem"
                onClick={() => {
                  setMenuOpen(false)
                  setEmojiOpen(true)
                }}
              >
                <Icon name="smile" size={16} />
                Emoticon
              </button>
              <button
                type="button"
                role="menuitem"
                onClick={() => {
                  setMenuOpen(false)
                  void startOpname()
                }}
              >
                <Icon name="mic" size={16} />
                Spraakmemo
              </button>
            </div>
          ) : null}
          {emojiOpen ? (
            <div className="chat-emoji" role="listbox" aria-label="Emoticons">
              {EMOJIS.map((emoji) => (
                <button
                  key={emoji}
                  type="button"
                  className="chat-emoji__item"
                  onClick={() => voegEmoji(emoji)}
                >
                  {emoji}
                </button>
              ))}
            </div>
          ) : null}
        </div>
      </div>
    </div>
  )
}
