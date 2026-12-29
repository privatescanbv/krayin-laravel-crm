/**
 * Lijn-iconen in de stijl van het design-prototype.
 */

export type IconName =
  | 'home'
  | 'clock'
  | 'plus'
  | 'list'
  | 'files'
  | 'mail'
  | 'user'
  | 'accessibility'
  | 'x'
  | 'chevron'
  | 'chevron-down'
  | 'chevron-left'
  | 'check'
  | 'checks'
  | 'clipboard'
  | 'upload'
  | 'share'
  | 'map-pin'
  | 'calendar'
  | 'send'
  | 'arrow-right'
  | 'attach'
  | 'info'
  | 'eye'
  | 'eye-off'
  | 'alert'
  | 'menu'
  | 'phone'
  | 'help'
  | 'pen'
  | 'card'
  | 'scan'
  | 'bell'
  | 'settings'
  | 'layout-dashboard'
  | 'heart-pulse'
  | 'history'
  | 'message-circle'
  | 'folder'
  | 'smile'
  | 'mic'
  | 'file-text'
  | 'download'
  | 'search'
  | 'chevron-right'
  | 'filter'

interface Props {
  name: IconName
  size?: number
  className?: string
}

export function Icon({ name, size = 20, className }: Props) {
  const common = {
    width: size,
    height: size,
    viewBox: '0 0 24 24',
    fill: 'none',
    stroke: 'currentColor',
    strokeWidth: 1.75,
    strokeLinecap: 'round' as const,
    strokeLinejoin: 'round' as const,
    className,
    'aria-hidden': true as const,
  }

  switch (name) {
    case 'home':
      return (
        <svg {...common}>
          <path d="M4 10.5 12 4l8 6.5V20a1 1 0 0 1-1 1h-5v-6H10v6H5a1 1 0 0 1-1-1v-9.5Z" />
        </svg>
      )
    case 'clock':
      return (
        <svg {...common}>
          <circle cx="12" cy="12" r="8" />
          <path d="M12 8v4.5l3 1.5" />
        </svg>
      )
    case 'plus':
      return (
        <svg {...common}>
          <circle cx="12" cy="12" r="8" />
          <path d="M12 8v8M8 12h8" />
        </svg>
      )
    case 'list':
      return (
        <svg {...common}>
          <path d="M8 7h11M8 12h11M8 17h11M5 7h.01M5 12h.01M5 17h.01" />
        </svg>
      )
    case 'files':
      return (
        <svg {...common}>
          <path d="M8 4h7l4 4v11a1 1 0 0 1-1 1H8a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1Z" />
          <path d="M15 4v4h4" />
        </svg>
      )
    case 'mail':
      return (
        <svg {...common}>
          <rect x="3.5" y="6" width="17" height="12" rx="2" />
          <path d="m4 8 8 5 8-5" />
        </svg>
      )
    case 'user':
      return (
        <svg {...common}>
          <circle cx="12" cy="9" r="3.2" />
          <path d="M6 19c1.6-3 4-4.5 6-4.5S16.4 16 18 19" />
        </svg>
      )
    case 'accessibility':
      return (
        <svg {...common}>
          <circle cx="12" cy="5" r="2" />
          <path d="M6 9h12M12 9v6M9 21l3-6 3 6" />
        </svg>
      )
    case 'x':
      return (
        <svg {...common}>
          <path d="M7 7l10 10M17 7 7 17" />
        </svg>
      )
    case 'chevron':
      return (
        <svg {...common}>
          <path d="m9 6 6 6-6 6" />
        </svg>
      )
    case 'chevron-down':
      return (
        <svg {...common}>
          <path d="m6 9 6 6 6-6" />
        </svg>
      )
    case 'chevron-left':
      return (
        <svg {...common}>
          <path d="m15 6-6 6 6 6" />
        </svg>
      )
    case 'check':
      return (
        <svg {...common}>
          <path d="m5 12 5 5 9-10" />
        </svg>
      )
    case 'checks':
      return (
        <svg {...common}>
          <path d="m2.5 12.5 3.5 3.5 6.5-7.5" />
          <path d="m8.5 12.5 3.5 3.5 9-10" />
        </svg>
      )
    case 'clipboard':
      return (
        <svg {...common}>
          <rect x="7" y="5" width="10" height="15" rx="2" />
          <path d="M9 5V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v1" />
          <path d="M10 11h4M10 15h4" />
        </svg>
      )
    case 'upload':
      return (
        <svg {...common}>
          <path d="M12 16V5M8 9l4-4 4 4" />
          <path d="M5 19h14" />
        </svg>
      )
    case 'share':
      return (
        <svg {...common}>
          <circle cx="18" cy="5" r="2.5" />
          <circle cx="6" cy="12" r="2.5" />
          <circle cx="18" cy="19" r="2.5" />
          <path d="m8.2 10.8 7.6-4.6M8.2 13.2l7.6 4.6" />
        </svg>
      )
    case 'map-pin':
      return (
        <svg {...common}>
          <path d="M12 21s-6-5.2-6-10a6 6 0 1 1 12 0c0 4.8-6 10-6 10Z" />
          <circle cx="12" cy="11" r="2.2" />
        </svg>
      )
    case 'calendar':
      return (
        <svg {...common}>
          <rect x="4" y="5" width="16" height="15" rx="2" />
          <path d="M8 3v4M16 3v4M4 10h16" />
        </svg>
      )
    case 'send':
      return (
        <svg {...common}>
          <path d="m5 12 14-7-7 14-2-5-5-2Z" />
        </svg>
      )
    case 'arrow-right':
      return (
        <svg {...common}>
          <path d="M5 12h14M13 6l6 6-6 6" />
        </svg>
      )
    case 'attach':
      return (
        <svg {...common}>
          <path d="m15.5 7.5-6.8 6.8a2.4 2.4 0 0 0 3.4 3.4l7.2-7.2a4 4 0 0 0-5.7-5.7L6.2 12.2a5.5 5.5 0 0 0 7.8 7.8l5.5-5.5" />
        </svg>
      )
    case 'info':
      return (
        <svg {...common}>
          <circle cx="12" cy="12" r="8" />
          <path d="M12 11v5M12 8h.01" />
        </svg>
      )
    case 'eye':
      return (
        <svg {...common}>
          <path d="M2.5 12s3.5-6.5 9.5-6.5S21.5 12 21.5 12s-3.5 6.5-9.5 6.5S2.5 12 2.5 12Z" />
          <circle cx="12" cy="12" r="2.5" />
        </svg>
      )
    case 'eye-off':
      return (
        <svg {...common}>
          <path d="M4 5l16 14M9.5 9.7A3 3 0 0 0 12 15a3 3 0 0 0 2.7-1.6" />
          <path d="M6.2 7.1C3.9 8.7 2.5 12 2.5 12s3.5 6.5 9.5 6.5c1.7 0 3.2-.4 4.5-1M12 5.5c2.2 0 4 .5 5.5 1.3L14.8 9" />
        </svg>
      )
    case 'alert':
      return (
        <svg {...common}>
          <circle cx="12" cy="12" r="8" />
          <path d="M12 8v5M12 16h.01" />
        </svg>
      )
    case 'menu':
      return (
        <svg {...common}>
          <path d="M5 7h14M5 12h14M5 17h14" />
        </svg>
      )
    case 'phone':
      return (
        <svg {...common}>
          <path d="M8.5 4.5h2.2l1.1 3.2-1.4 1.4a12 12 0 0 0 4.5 4.5l1.4-1.4 3.2 1.1v2.2a1.8 1.8 0 0 1-1.8 1.8A14.7 14.7 0 0 1 4.7 6.3a1.8 1.8 0 0 1 1.8-1.8Z" />
        </svg>
      )
    case 'help':
      return (
        <svg {...common}>
          <circle cx="12" cy="12" r="8" />
          <path d="M9.6 9.4a2.4 2.4 0 0 1 4.5.8c0 1.6-2.1 2.2-2.1 3.6M12 17h.01" />
        </svg>
      )
    case 'pen':
      return (
        <svg {...common}>
          <path d="M12 20h8M4.5 15.5 15 5l3.5 3.5L8 19l-3.5.5.5-3.5Z" />
        </svg>
      )
    case 'card':
      return (
        <svg {...common}>
          <rect x="3.5" y="6" width="17" height="12" rx="2" />
          <path d="M3.5 10h17M7 14h3" />
        </svg>
      )
    case 'scan':
      return (
        <svg {...common}>
          <path d="M7 4H5a1 1 0 0 0-1 1v2M17 4h2a1 1 0 0 1 1 1v2M7 20H5a1 1 0 0 1-1-1v-2M17 20h2a1 1 0 0 0 1-1v-2M8 12h8" />
        </svg>
      )
    case 'bell':
      return (
        <svg {...common}>
          <path d="M6.5 16.5h11M8 16.5V11a4 4 0 0 1 8 0v5.5M10.2 16.5a1.8 1.8 0 0 0 3.6 0" />
          <path d="M12 5.2V4.5" />
        </svg>
      )
    case 'settings':
      return (
        <svg {...common}>
          <circle cx="12" cy="12" r="3" />
          <path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V20a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H4a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3h.1a1.7 1.7 0 0 0 1-1.5V4a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8v.1a1.7 1.7 0 0 0 1.5 1H20a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1Z" />
        </svg>
      )
    case 'layout-dashboard':
      return (
        <svg {...common}>
          <rect x="3.5" y="3.5" width="7" height="7" rx="1.25" />
          <rect x="13.5" y="3.5" width="7" height="7" rx="1.25" />
          <rect x="3.5" y="13.5" width="7" height="7" rx="1.25" />
          <rect x="13.5" y="13.5" width="7" height="7" rx="1.25" />
        </svg>
      )
    case 'heart-pulse':
      return (
        <svg {...common}>
          <path d="M19 14c1.49-1.46 2.5-3.21 2.5-5.5A5.5 5.5 0 0 0 16 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2.5 8.5c0 2.3 1.01 4.04 2.5 5.5l7 7Z" />
          <path d="M3.22 12H9.5l.7-1.5L11.8 15l1.6-3H16.5" />
        </svg>
      )
    case 'history':
      return (
        <svg {...common}>
          <path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8" />
          <path d="M3 3v5h5M12 7v5l4 2" />
        </svg>
      )
    case 'message-circle':
      return (
        <svg {...common}>
          <path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z" />
        </svg>
      )
    case 'folder':
      return (
        <svg {...common}>
          <path d="M20 20a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-7.9a2 2 0 0 1-1.69-.9l-.81-1.2A2 2 0 0 0 7.93 3H4a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2Z" />
        </svg>
      )
    case 'smile':
      return (
        <svg {...common}>
          <circle cx="12" cy="12" r="8" />
          <path d="M8.5 13.5c.9 1.4 2.1 2.1 3.5 2.1s2.6-.7 3.5-2.1" />
          <path d="M9 10h.01M15 10h.01" />
        </svg>
      )
    case 'file-text':
      return (
        <svg {...common}>
          <path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8Z" />
          <path d="M14 3v5h5M9 13h6M9 17h4" />
        </svg>
      )
    case 'download':
      return (
        <svg {...common}>
          <path d="M12 4v11M8 11l4 4 4-4M5 19h14" />
        </svg>
      )
    case 'search':
      return (
        <svg {...common}>
          <circle cx="11" cy="11" r="6.5" />
          <path d="M16 16l4 4" />
        </svg>
      )
    case 'chevron-right':
      return (
        <svg {...common}>
          <path d="M9 6l6 6-6 6" />
        </svg>
      )
    case 'filter':
      return (
        <svg {...common}>
          <path d="M4 6h16M7 12h10M10 18h4" />
        </svg>
      )
    case 'mic':
      return (
        <svg {...common}>
          <rect x="9" y="4" width="6" height="10" rx="3" />
          <path d="M6.5 11.5a5.5 5.5 0 0 0 11 0M12 17v3" />
        </svg>
      )
    default:
      return null
  }
}
