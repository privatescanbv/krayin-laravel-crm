/**
 * Controleert of een URL tot een toegestane origin behoort.
 * Redirects na login mogen alleen naar paden binnen de app.
 * Keycloak wordt alleen geopend wanneer de origin uit de env komt.
 */

import { leesKeycloakConfig } from './omgeving'

export function isInternePad(pad: string): boolean {
  if (typeof pad !== 'string' || pad.length === 0 || pad.length > 512) return false
  if (!pad.startsWith('/') || pad.startsWith('//') || pad.startsWith('/\\')) return false
  if (pad.includes('\\') || pad.includes('..') || pad.includes(':') || /[\u0000-\u001f\u007f]/.test(pad)) {
    return false
  }
  try {
    const doel = new URL(pad, 'https://portaal.invalid')
    return doel.origin === 'https://portaal.invalid' && doel.pathname.startsWith('/')
  } catch {
    return false
  }
}

export function isToegestaneKeycloakUrl(url: string): boolean {
  try {
    const doel = new URL(url)
    const config = leesKeycloakConfig()
    if (!config.url) return false
    const toegestaan = new URL(config.url)
    return doel.origin === toegestaan.origin
  } catch {
    return false
  }
}
