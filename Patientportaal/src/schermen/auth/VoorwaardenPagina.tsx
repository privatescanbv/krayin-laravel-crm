import { useEffect, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { useToast } from '@/ontwerp/Toast'
import { JURIDISCH_VERSIE } from '@/schermen/juridisch/inhoud'
import { JuridischModal, type JuridischModalId } from '@/schermen/juridisch/JuridischModal'
import { useAuth } from '@/auth/useAuth'
import {
  heeftVoorwaardenAkkoord,
  legVoorwaardenAkkoordVast,
} from '@/auth/voorwaardenAkkoord'
import { useTaal } from '@/i18n/taalContext'

export function VoorwaardenPagina() {
  const navigate = useNavigate()
  const toast = useToast()
  const { t } = useTaal()
  const { gereed, ingelogd, tweedeFactor, gebruiker } = useAuth()
  const [akkoord, setAkkoord] = useState(false)
  const [bezig, setBezig] = useState(false)
  const [controle, setControle] = useState<'bezig' | 'nodig'>('bezig')
  const [juridischId, setJuridischId] = useState<JuridischModalId | null>(null)

  useEffect(() => {
    if (!gereed) return
    if (ingelogd && tweedeFactor === 'wachtend') {
      navigate('/auth/2fa', { replace: true })
      return
    }
    if (!ingelogd) {
      setControle('nodig')
      return
    }
    let actief = true
    setControle('bezig')
    void heeftVoorwaardenAkkoord(gebruiker?.id ?? null).then((ok) => {
      if (!actief) return
      if (ok) navigate('/', { replace: true })
      else setControle('nodig')
    })
    return () => {
      actief = false
    }
  }, [gereed, ingelogd, tweedeFactor, gebruiker?.id, navigate])

  async function doorgaan() {
    setBezig(true)
    try {
      await legVoorwaardenAkkoordVast(ingelogd ? (gebruiker?.id ?? null) : null)
      toast.succes(t.voorwaarden.succes)
      navigate(ingelogd ? '/' : '/auth/inloggen', { replace: true })
    } finally {
      setBezig(false)
    }
  }

  if (controle !== 'nodig') {
    return <div className="auth-scherm" aria-busy="true" />
  }

  return (
    <div className="auth-scherm">
      <div className="auth-kaart auth-kaart--voorwaarden">
        <h1 className="pagina-titel">{t.voorwaarden.titel}</h1>
        <p className="pagina-lead">{t.voorwaarden.lead(JURIDISCH_VERSIE)}</p>
        <div className="voorwaarden-uitleg">
          <p>{t.voorwaarden.uitleg}</p>
          <nav className="voorwaarden-links" aria-label={t.voorwaarden.titel}>
            <button type="button" onClick={() => setJuridischId('voorwaarden')}>
              {t.voorwaarden.linkVoorwaarden}
            </button>
            <button type="button" onClick={() => setJuridischId('privacy')}>
              {t.voorwaarden.linkPrivacy}
            </button>
            <button type="button" onClick={() => setJuridischId('disclaimer')}>
              {t.voorwaarden.linkDisclaimer}
            </button>
          </nav>
        </div>
        <label className="voorwaarden-akkoord">
          <input
            type="checkbox"
            checked={akkoord}
            onChange={(e) => setAkkoord(e.target.checked)}
          />
          <span>{t.voorwaarden.checkbox(JURIDISCH_VERSIE)}</span>
        </label>
        <button
          type="button"
          className="btn btn--primair voorwaarden-doorgaan"
          disabled={!akkoord || bezig}
          onClick={() => void doorgaan()}
        >
          {t.voorwaarden.doorgaan}
        </button>
      </div>
      <JuridischModal
        documentId={juridischId}
        onSluit={() => setJuridischId(null)}
        onWissel={setJuridischId}
      />
    </div>
  )
}
