/**
 * Privatescan- en Herniapoli-logo’s uit de HTML-weergave.
 * Onderin de sidebar en in de footer, zoals in het prototype.
 */

import { useThema } from './ThemaProvider'

interface Props {
  variant?: 'sidebar' | 'footer'
}

export function MerkLogos({ variant = 'sidebar' }: Props) {
  const { merk, setMerk } = useThema()

  return (
    <div className={`merk-logos merk-logos--${variant}`} aria-label="Merken">
      <button
        type="button"
        className={`merk-logos__btn${merk === 'privatescan' ? ' is-actief' : ''}`}
        onClick={() => setMerk('privatescan')}
        aria-pressed={merk === 'privatescan'}
        title="Privatescan"
      >
        <img
          src="/merken/privatescan-logo.png"
          alt="Privatescan"
          className="merk-logos__img merk-logos__img--ps"
        />
      </button>
      <span className="merk-logos__scheiding" aria-hidden />
      <button
        type="button"
        className={`merk-logos__btn${merk === 'herniapoli' ? ' is-actief' : ''}`}
        onClick={() => setMerk('herniapoli')}
        aria-pressed={merk === 'herniapoli'}
        title="Herniapoli"
      >
        <img
          src="/merken/herniapoli-logo.svg"
          alt="Herniapoli"
          className="merk-logos__img merk-logos__img--hp"
        />
      </button>
    </div>
  )
}
