/** Lichte formuliervalidatie voor auth-velden. */

import { leesVertalingen } from '@/i18n'

const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/

export function isGeldigEmail(waarde: string): boolean {
  return EMAIL_RE.test(waarde.trim())
}

export function valideerEmail(waarde: string): string | undefined {
  const v = waarde.trim()
  const t = leesVertalingen().validatie
  if (!v) return t.emailLeeg
  if (!isGeldigEmail(v)) return t.emailOngeldig
  return undefined
}

export function valideerWachtwoord(waarde: string, opties?: { minLengte?: number }): string | undefined {
  const t = leesVertalingen().validatie
  if (!waarde) return t.wachtwoordLeeg
  const min = opties?.minLengte
  if (min && waarde.length < min) {
    return t.wachtwoordMin(min)
  }
  return undefined
}

export type WachtwoordSterkteNiveau = 0 | 1 | 2 | 3 | 4

export interface WachtwoordSterkte {
  niveau: WachtwoordSterkteNiveau
  label: string
  score: number
}

/** Schat wachtwoordsterkte voor UI-feedback (geen harde policy). */
export function meetWachtwoordSterkte(waarde: string): WachtwoordSterkte {
  if (!waarde) {
    return { niveau: 0, label: '', score: 0 }
  }

  let score = 1
  if (waarde.length >= 8) score += 1
  if (waarde.length >= 12) score += 1
  if (/[a-z]/.test(waarde) && /[A-Z]/.test(waarde)) score += 1
  if (/\d/.test(waarde)) score += 1
  if (/[^A-Za-z0-9]/.test(waarde)) score += 1

  const niveau = Math.min(4, score) as WachtwoordSterkteNiveau
  const teksten = leesVertalingen().validatie
  const labels: Record<WachtwoordSterkteNiveau, string> = {
    0: '',
    1: teksten.zwak,
    2: teksten.matig,
    3: teksten.sterk,
    4: teksten.zeerSterk,
  }

  return { niveau, label: labels[niveau], score }
}
