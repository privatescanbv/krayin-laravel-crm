/**
 * Hoofdnavigatie volgens FO §3.1 / patient_desktop+mobile mockup.
 */

import type { IconName } from './Icon'

export interface NavItem {
  id: string
  label: string
  pad: string
  icoon: IconName
  badge?: number
}

/**
 * Iconen (patient_mobile mockup):
 * layout-dashboard · calendar · heart-pulse · history ·
 * message-circle · folder · user · (+ Help: help)
 */
export const HOOFDNAV: NavItem[] = [
  { id: 'overzicht', label: 'Overzicht', pad: '/', icoon: 'layout-dashboard' },
  { id: 'afspraken', label: 'Afspraken', pad: '/afspraken', icoon: 'calendar' },
  { id: 'zorg', label: 'Mijn zorgtraject', pad: '/zorg', icoon: 'heart-pulse' },
  { id: 'dossier', label: 'Mijn dossier', pad: '/dossier', icoon: 'history' },
  { id: 'berichten', label: 'Chatberichten', pad: '/berichten', icoon: 'message-circle' },
  { id: 'bestanden', label: 'Bestanden', pad: '/bestanden', icoon: 'folder' },
  { id: 'account', label: 'Mijn account', pad: '/account', icoon: 'user' },
]

/** Bottom-nav: zelfde iconen + Help (patient_mobile). */
export const MOBNAV: NavItem[] = [
  ...HOOFDNAV,
  { id: 'help', label: 'Help', pad: '/help', icoon: 'help' },
]

export const BADGES_VERVERS_EVENT = 'pp:badges-ververs'

export function verversNavigatieBadges(): void {
  document.dispatchEvent(new CustomEvent(BADGES_VERVERS_EVENT))
}

export function badgeTekst(aantal: number): string {
  return aantal > 99 ? '99+' : String(aantal)
}

/** Korte labels voor bottom-nav (patient_mobile). */
export function mobNavLabel(item: NavItem): string {
  switch (item.id) {
    case 'zorg':
      return 'Zorg'
    case 'dossier':
      return 'Dossier'
    case 'berichten':
      return 'Berichten'
    case 'bestanden':
      return 'Bestanden'
    case 'account':
      return 'Account'
    case 'help':
      return 'Help'
    default:
      return item.label
  }
}

export function isActiefPad(huidig: string, itemPad: string): boolean {
  if (itemPad === '/') return huidig === '/'
  return huidig === itemPad || huidig.startsWith(`${itemPad}/`)
}

/** Paginatitel voor de mobiele header (zoals patient_mobile HTML). */
export function paginaTitel(
  pad: string,
  labels: {
    overzicht: string
    afspraken: string
    zorg: string
    dossier: string
    bestanden: string
    berichten: string
    notificaties: string
    account: string
    vragenlijst: string
    help: string
    toegankelijkheid: string
    machtigingen: string
    toestemmingen: string
    adresboek: string
    juridisch: string
    portaal: string
  } = {
    overzicht: 'Overzicht',
    afspraken: 'Afspraken',
    zorg: 'Mijn zorgtraject',
    dossier: 'Mijn dossier',
    bestanden: 'Bestanden',
    berichten: 'Chatberichten',
    notificaties: 'Notificaties',
    account: 'Mijn account',
    vragenlijst: 'Vragenlijst',
    help: 'Help',
    toegankelijkheid: 'Toegankelijkheid',
    machtigingen: 'Machtigingen',
    toestemmingen: 'Toestemmingen',
    adresboek: 'Adresboek',
    juridisch: 'Juridisch',
    portaal: 'Mijn Portaal',
  },
): string {
  if (pad === '/') return labels.overzicht
  if (pad.startsWith('/afspraken')) return labels.afspraken
  if (pad.startsWith('/zorg')) return labels.zorg
  if (pad.startsWith('/dossier')) return labels.dossier
  if (pad.startsWith('/bestanden')) return labels.bestanden
  if (pad.startsWith('/berichten')) return labels.berichten
  if (pad.startsWith('/account/notificaties')) return labels.notificaties
  if (pad.startsWith('/account')) return labels.account
  if (pad.startsWith('/vragenlijsten')) return labels.vragenlijst
  if (pad.startsWith('/help')) return labels.help
  if (pad.startsWith('/toegankelijkheid')) return labels.toegankelijkheid
  if (pad.startsWith('/machtigingen')) return labels.machtigingen
  if (pad.startsWith('/toestemmingen')) return labels.toestemmingen
  if (pad.startsWith('/adresboek')) return labels.adresboek
  if (pad.startsWith('/juridisch')) return labels.juridisch
  return labels.portaal
}
