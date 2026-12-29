import { Link } from 'react-router-dom'
import type { BerichtConversatie } from '@/api/types'
import { Icon } from '@/ontwerp/Icon'
import { formatGesprekTijd } from '@/berichten/gesprekTijd'

function MerkLogo({ merk }: { merk?: BerichtConversatie['merk'] }) {
  if (merk === 'herniapoli') {
    return <img src="/merken/herniapoli-logo.svg" alt="Herniapoli" className="merk-mini merk-mini--hp" />
  }
  if (merk === 'privatescan') {
    return <img src="/merken/privatescan-logo.png" alt="Privatescan" className="merk-mini merk-mini--ps" />
  }
  return null
}

export function GesprekRij({
  gesprek,
  actief = false,
  zoek = '',
  snippet,
}: {
  gesprek: BerichtConversatie
  actief?: boolean
  zoek?: string
  snippet?: string
}) {
  const aantal = gesprek.ongelezenAantal ?? (gesprek.ongelezen ? 1 : 0)
  const nieuwTekst = aantal === 1 ? '1 nieuw' : `${aantal} nieuw`
  const doel = `/berichten/${gesprek.id}`

  return (
    <Link
      to={doel}
      state={zoek.trim() ? { zoek: zoek.trim() } : undefined}
      className={`thread-rij${actief ? ' is-actief' : ''}${aantal > 0 ? ' is-ongelezen' : ''}`}
    >
      <span className="thread-rij__avatar">
        <Icon name="message-circle" size={17} />
      </span>
      <span className="thread-rij__tekst">
        <span className="thread-rij__titel">{gesprek.titel}</span>
        {snippet ? <span className="thread-rij__snippet">{snippet}</span> : null}
        <span className="thread-rij__onder">
          <MerkLogo merk={gesprek.merk} />
          <span className="thread-rij__rechts">
            {aantal > 0 ? (
              <span className="thread-rij__nieuw" aria-label={aantal === 1 ? '1 nieuw bericht' : `${aantal} nieuwe berichten`}>
                {nieuwTekst}
              </span>
            ) : null}
            <span className="thread-rij__tijd">{formatGesprekTijd(gesprek.laatsteOp)}</span>
          </span>
        </span>
      </span>
    </Link>
  )
}
