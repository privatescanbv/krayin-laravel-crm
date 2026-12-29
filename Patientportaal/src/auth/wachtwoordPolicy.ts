/**
 * Wachtwoordeisen komen van de portalserver, die de Keycloak-policy leest.
 * Zonder policy verzint de UI geen eigen eisen.
 */

export interface WachtwoordPolicy {
  beschikbaar: boolean
  minLengte?: number | null
  minHoofdletters?: number | null
  minKleineLetters?: number | null
  minCijfers?: number | null
  minSpecialeTekens?: number | null
  nietGebruikersnaam?: boolean
  nietEmail?: boolean
  regels: string[]
}

let cache: WachtwoordPolicy | null = null

export async function haalWachtwoordPolicy(): Promise<WachtwoordPolicy> {
  if (cache) return cache
  try {
    const res = await fetch('/auth/sessie/wachtwoord-policy', {
      method: 'GET',
      headers: { Accept: 'application/json' },
      credentials: 'same-origin',
      cache: 'no-store',
    })
    if (!res.ok) return { beschikbaar: false, regels: [] }
    const data = (await res.json()) as WachtwoordPolicy
    cache = {
      beschikbaar: data.beschikbaar === true,
      minLengte: data.minLengte ?? null,
      minHoofdletters: data.minHoofdletters ?? null,
      minKleineLetters: data.minKleineLetters ?? null,
      minCijfers: data.minCijfers ?? null,
      minSpecialeTekens: data.minSpecialeTekens ?? null,
      nietGebruikersnaam: data.nietGebruikersnaam === true,
      nietEmail: data.nietEmail === true,
      regels: Array.isArray(data.regels) ? data.regels.filter((regel) => typeof regel === 'string') : [],
    }
    return cache
  } catch {
    return { beschikbaar: false, regels: [] }
  }
}

function aantal(waarde: string, patroon: RegExp): number {
  return waarde.match(patroon)?.length ?? 0
}

export function valideerTegenPolicy(
  waarde: string,
  policy: WachtwoordPolicy,
  context?: { email?: string; gebruikersnaam?: string },
): string | undefined {
  if (!waarde) return 'Vul je wachtwoord in.'
  if (!policy.beschikbaar) return undefined
  if (policy.minLengte && waarde.length < policy.minLengte) {
    return `Gebruik minimaal ${policy.minLengte} tekens.`
  }
  if (policy.minHoofdletters && aantal(waarde, /[A-Z]/g) < policy.minHoofdletters) {
    return `Gebruik minimaal ${policy.minHoofdletters} hoofdletter${policy.minHoofdletters === 1 ? '' : 's'}.`
  }
  if (policy.minKleineLetters && aantal(waarde, /[a-z]/g) < policy.minKleineLetters) {
    return `Gebruik minimaal ${policy.minKleineLetters} kleine letter${policy.minKleineLetters === 1 ? '' : 's'}.`
  }
  if (policy.minCijfers && aantal(waarde, /\d/g) < policy.minCijfers) {
    return `Gebruik minimaal ${policy.minCijfers} cijfer${policy.minCijfers === 1 ? '' : 's'}.`
  }
  if (policy.minSpecialeTekens && aantal(waarde, /[^A-Za-z0-9]/g) < policy.minSpecialeTekens) {
    return `Gebruik minimaal ${policy.minSpecialeTekens} specia${policy.minSpecialeTekens === 1 ? 'al teken' : 'le tekens'}.`
  }
  const email = context?.email?.trim().toLowerCase()
  if (policy.nietEmail && email && waarde.toLowerCase() === email) {
    return 'Het wachtwoord mag niet gelijk zijn aan het e-mailadres.'
  }
  const naam = context?.gebruikersnaam?.trim().toLowerCase()
  if (policy.nietGebruikersnaam && naam && waarde.toLowerCase() === naam) {
    return 'Het wachtwoord mag niet gelijk zijn aan de gebruikersnaam.'
  }
  return undefined
}
