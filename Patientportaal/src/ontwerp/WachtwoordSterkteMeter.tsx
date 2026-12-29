import { meetWachtwoordSterkte } from '@/app/validatie'
import { useTaal } from '@/i18n/taalContext'

interface Props {
  wachtwoord: string
  id?: string
}

const SEGMENTEN = 4

export function WachtwoordSterkteMeter({ wachtwoord, id }: Props) {
  const { t } = useTaal()
  const { niveau, label } = meetWachtwoordSterkte(wachtwoord)
  if (!wachtwoord) return null

  return (
    <div
      id={id}
      className={`ww-sterkte ww-sterkte--n${niveau}`}
      role="status"
      aria-live="polite"
      aria-label={label ? t.meldingen.sterkteLabel(label) : t.meldingen.sterkte}
    >
      <div className="ww-sterkte__balken" aria-hidden>
        {Array.from({ length: SEGMENTEN }, (_, i) => (
          <span
            key={i}
            className={`ww-sterkte__balk${i < niveau ? ' is-aan' : ''}`}
          />
        ))}
      </div>
      {label ? <span className="ww-sterkte__label">{label}</span> : null}
    </div>
  )
}
