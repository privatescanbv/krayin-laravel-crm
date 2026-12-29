/**
 * Patientpaden voor het nieuwe portaal.
 * Eerst `/api/patient/me/…`: de patiënt volgt uit het Bearer-token.
 * Zolang die route ontbreekt, valt de sessie terug op `/api/patient/{subject}/…`.
 */

import { leesAccessToken } from '@/auth/tokenOpslag'
import { ApiFout } from './httpClient'

let patientMeTerugval = false
let patientMeTerugvalSubject = ''

export function leesKeycloakSubject(): string {
  const token = leesAccessToken()
  if (!token) {
    throw new ApiFout(401, 'niet-ingelogd', 'Uw sessie is verlopen. Log opnieuw in.')
  }

  const delen = token.split('.')
  if (delen.length < 2 || !delen[1]) {
    throw new ApiFout(401, 'niet-ingelogd', 'Uw sessie is verlopen. Log opnieuw in.')
  }

  try {
    const json = atob(delen[1].replace(/-/g, '+').replace(/_/g, '/'))
    const payload = JSON.parse(json) as { sub?: string }
    if (!payload.sub || typeof payload.sub !== 'string') {
      throw new Error('geen-sub')
    }
    return payload.sub
  } catch {
    throw new ApiFout(401, 'niet-ingelogd', 'Uw sessie is verlopen. Log opnieuw in.')
  }
}

function suffixVan(rest: string): string {
  return rest.startsWith('/') ? rest : `/${rest}`
}

function subjectPad(rest: string): string {
  const subject = encodeURIComponent(leesKeycloakSubject())
  return `/api/patient/${subject}${suffixVan(rest)}`
}

function huidigeSubject(): string {
  try {
    return leesKeycloakSubject()
  } catch {
    return ''
  }
}

/** Pad onder `/api/patient/me`, of onder het subject na een terugval in deze sessie. */
export function patientPad(rest: string): string {
  const subject = huidigeSubject()
  if (patientMeTerugval && subject && subject === patientMeTerugvalSubject) {
    return subjectPad(rest)
  }
  if (patientMeTerugval && subject !== patientMeTerugvalSubject) {
    patientMeTerugval = false
    patientMeTerugvalSubject = ''
  }
  return `/api/patient/me${suffixVan(rest)}`
}

/** True voor een pad dat nog via `patient/me` loopt. */
export function isPatientMePad(pad: string): boolean {
  const schoon = pad.split('?')[0] ?? pad
  return schoon === '/api/patient/me' || schoon.startsWith('/api/patient/me/')
}

/**
 * Zelfde pad, maar met het Keycloak-subject in de URL.
 * Alleen gebruiken als `patient/me` 403 of 404 geeft.
 */
export function patientPadTerugval(pad: string): string | null {
  if (!isPatientMePad(pad)) return null
  const subject = encodeURIComponent(leesKeycloakSubject())
  return pad.replace('/api/patient/me', `/api/patient/${subject}`)
}

/** Onthoud dat `patient/me` in deze sessie niet beschikbaar is. */
export function onthoudPatientMeTerugval(): void {
  patientMeTerugval = true
  patientMeTerugvalSubject = huidigeSubject()
}

/** Eigen patientpad, zowel `me` als het subject uit een CRM-downloadlink. */
export function isEigenPatientPad(pad: string): boolean {
  if (!pad.startsWith('/api/patient/') || pad.includes('..') || pad.includes('%')) return false
  if (isPatientMePad(pad)) return true
  try {
    const subject = encodeURIComponent(leesKeycloakSubject())
    return pad.startsWith(`/api/patient/${subject}/`) || pad === `/api/patient/${subject}`
  } catch {
    return false
  }
}

export function keycloakPersonPad(): string {
  const subject = encodeURIComponent(leesKeycloakSubject())
  return `/api/keycloak/persons/${subject}`
}

/** @internal Alleen voor unit-tests. */
export function resetPatientPadVoorTests(): void {
  patientMeTerugval = false
  patientMeTerugvalSubject = ''
}
