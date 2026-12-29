import type { Vraag } from '@/api/types'
import { leesVertalingen } from '@/i18n'

const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/
const TELEFOON = /^\+[0-9]{8,15}$/

function schoonTelefoon(waarde: string): string {
  return waarde.replace(/[\s()-]/g, '')
}

function leeftijdOp(geboortedatum: string, vandaag = new Date()): number | null {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(geboortedatum)) return null
  const [jaar, maand, dag] = geboortedatum.split('-').map(Number)
  const geboren = new Date(jaar!, maand! - 1, dag!)
  if (
    geboren.getFullYear() !== jaar ||
    geboren.getMonth() !== maand! - 1 ||
    geboren.getDate() !== dag
  ) {
    return null
  }
  let leeftijd = vandaag.getFullYear() - jaar!
  const maandVerschil = vandaag.getMonth() - (maand! - 1)
  if (maandVerschil < 0 || (maandVerschil === 0 && vandaag.getDate() < dag!)) leeftijd -= 1
  return leeftijd
}

export function valideerVraag(vraag: Vraag, ruweWaarde: string): string | null {
  const waarde = ruweWaarde.trim()

  if (vraag.type === 'checkbox') return null

  const m = leesVertalingen().meldingen

  if (!waarde) {
    if (!vraag.verplicht) return null
    if (vraag.type === 'ja-nee' || vraag.type === 'keuze' || vraag.type === 'toggle') {
      return m.kiesAntwoord
    }
    return m.veldVerplicht
  }

  if (vraag.id.startsWith('step4_') && vraag.type === 'ja-nee' && waarde !== 'ja') {
    return m.toestemmingJa
  }

  if (vraag.id === 'geboortedatum') {
    const leeftijd = leeftijdOp(waarde)
    if (leeftijd == null) return m.geboortedatumOngeldig
    if (leeftijd < 12) return m.minimaalTwaalf
    return null
  }

  if (vraag.id === 'lengte') {
    const getal = Number(waarde)
    if (!Number.isFinite(getal) || getal < 50 || getal > 250) {
      return m.lengteBereik
    }
  }

  if (vraag.id === 'gewicht') {
    const getal = Number(waarde)
    if (!Number.isFinite(getal) || getal < 20 || getal > 300) {
      return m.gewichtBereik
    }
  }

  if (vraag.id === 'email' && !EMAIL.test(waarde)) {
    return m.emailOngeldigLang
  }

  if ((vraag.id === 'telefoon' || vraag.id === 'mobiel') && !TELEFOON.test(schoonTelefoon(waarde))) {
    return m.telefoonLandcode
  }

  if (vraag.id === 'postcode' && waarde.length > 10) {
    return m.postcodeLang
  }

  return null
}

export function valideerVragen(
  vragen: Vraag[],
  antwoorden: Record<string, string>,
): Record<string, string> {
  const fouten: Record<string, string> = {}
  for (const vraag of vragen) {
    const fout = valideerVraag(vraag, antwoorden[vraag.id] ?? '')
    if (fout) fouten[vraag.id] = fout
  }
  return fouten
}
