/**
 * Patientpaden voor het nieuwe portaal.
 * Alleen `/api/patient/me/…`: de patiënt volgt uit het Bearer-token.
 * Als gemachtigde lopen dossieraanroepen via `/api/patient/me/mandates/{mandateId}/…`.
 */

import { leesAccessToken } from '@/auth/tokenOpslag'
import { ApiFout } from './httpClient'
import { isMachtigingDossierPad, leesDossierKeuze } from './dossierKeuze'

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

/** Pad onder `/api/patient/me`, of onder het gekozen mandaat. */
export function patientPad(rest: string): string {
  const suffix = suffixVan(rest)
  const keuze = leesDossierKeuze()
  if (keuze?.soort === 'gemachtigde' && isMachtigingDossierPad(suffix)) {
    return `/api/patient/me/mandates/${encodeURIComponent(keuze.mandateId)}${suffix}`
  }
  return `/api/patient/me${suffix}`
}

/** True voor een pad dat via `patient/me` loopt. */
export function isPatientMePad(pad: string): boolean {
  const schoon = pad.split('?')[0] ?? pad
  return schoon === '/api/patient/me' || schoon.startsWith('/api/patient/me/')
}

/** Eigen patientpad. Downloadlinks van het CRM met het subject blijven herkenbaar. */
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
  /* Geen sessie-terugval meer. */
}
