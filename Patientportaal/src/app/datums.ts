/** Datumhelpers — neutrale weergave zonder diagnose-inhoud. */

import { leesVertalingen, localeVoorTaal } from '@/i18n'

function locale(): string {
  return localeVoorTaal()
}

function twee(n: number): string {
  return String(n).padStart(2, '0')
}

function parseWeergave(waarde: string): { datum: Date; heeftTijd: boolean } | null {
  const trim = waarde.trim()
  if (!trim) return null
  const alleenDatum = /^(\d{4})-(\d{2})-(\d{2})$/.exec(trim)
  if (alleenDatum) {
    const jaar = Number(alleenDatum[1])
    const maand = Number(alleenDatum[2])
    const dag = Number(alleenDatum[3])
    const datum = new Date(jaar, maand - 1, dag)
    if (datum.getFullYear() !== jaar || datum.getMonth() !== maand - 1 || datum.getDate() !== dag) {
      return null
    }
    return { datum, heeftTijd: false }
  }
  const alWeergave = /^(\d{2})-(\d{2})-(\d{4})(?:[ T](\d{2}):(\d{2})(?::\d{2})?)?$/.exec(trim)
  if (alWeergave) {
    const dag = Number(alWeergave[1])
    const maand = Number(alWeergave[2])
    const jaar = Number(alWeergave[3])
    const uur = alWeergave[4] ? Number(alWeergave[4]) : 0
    const minuut = alWeergave[5] ? Number(alWeergave[5]) : 0
    const datum = new Date(jaar, maand - 1, dag, uur, minuut)
    if (datum.getFullYear() !== jaar || datum.getMonth() !== maand - 1 || datum.getDate() !== dag) {
      return null
    }
    return { datum, heeftTijd: Boolean(alWeergave[4]) }
  }
  const datum = new Date(trim)
  if (Number.isNaN(datum.getTime())) return null
  return { datum, heeftTijd: /T\d{2}:\d{2}|\d{2}:\d{2}/.test(trim) }
}

/** Vaste portaalweergave: DD-MM-YYYY HH:MM, of DD-MM-YYYY als er geen tijd is. */
export function formatDatumTijd(waarde: string | undefined | null): string {
  if (!waarde) return ''
  const parsed = parseWeergave(waarde)
  if (!parsed) return waarde
  const { datum, heeftTijd } = parsed
  const dag = `${twee(datum.getDate())}-${twee(datum.getMonth() + 1)}-${datum.getFullYear()}`
  if (!heeftTijd) return dag
  return `${dag} ${twee(datum.getHours())}:${twee(datum.getMinutes())}`
}

export function formatDatum(iso: string): string {
  return formatDatumTijd(iso)
}

export function formatDatumKort(iso: string): string {
  return formatDatumTijd(iso)
}

export function formatTijd(iso: string): string {
  const parsed = parseWeergave(iso)
  const t = leesVertalingen().datum
  if (!parsed) return iso
  if (!parsed.heeftTijd) return ''
  if (parsed.datum.getHours() === 0 && parsed.datum.getMinutes() === 0) {
    return t.tijdVolgt
  }
  return `${twee(parsed.datum.getHours())}:${twee(parsed.datum.getMinutes())}`
}

/** Relatieve chip: "Vandaag", "Morgen", "Over 9 dagen". */
export function formatOverDagen(iso: string, nu = new Date()): string {
  const doel = new Date(iso)
  const startDag = new Date(nu.getFullYear(), nu.getMonth(), nu.getDate())
  const doelDag = new Date(doel.getFullYear(), doel.getMonth(), doel.getDate())
  const dagen = Math.round((doelDag.getTime() - startDag.getTime()) / 86_400_000)
  const t = leesVertalingen().datum
  if (dagen <= 0) return t.vandaag
  if (dagen === 1) return t.morgen
  return t.overDagen(dagen)
}

export function formatWeekdagKort(iso: string): string {
  return new Date(iso).toLocaleDateString(locale(), { weekday: 'short' })
}

export function formatMaandKort(iso: string): string {
  return new Date(iso).toLocaleDateString(locale(), { month: 'short' }).replace('.', '')
}

export function formatAankomst(iso: string): string {
  const parsed = parseWeergave(iso)
  const t = leesVertalingen().datum
  if (!parsed) return iso
  if (!parsed.heeftTijd || (parsed.datum.getHours() === 0 && parsed.datum.getMinutes() === 0)) {
    return t.tijdVolgt
  }
  return formatDatumTijd(iso)
}

/** Neutraal iCalendar-bestand (APPT-003): geen diagnose in de titel. */
export function maakIcs(afspraak: {
  id: string
  titel: string
  start: string
  eind?: string
  locatie: string
}): string {
  const stamp = (iso: string) =>
    new Date(iso).toISOString().replace(/[-:]/g, '').replace(/\.\d{3}/, '')
  const eind = afspraak.eind ?? afspraak.start
  return [
    'BEGIN:VCALENDAR',
    'VERSION:2.0',
    'PRODID:-//Privatescan//Patiëntportaal//NL',
    'BEGIN:VEVENT',
    `UID:${afspraak.id}@patientportaal`,
    `DTSTAMP:${stamp(new Date().toISOString())}`,
    `DTSTART:${stamp(afspraak.start)}`,
    `DTEND:${stamp(eind)}`,
    `SUMMARY:Afspraak — ${escapeIcs(afspraak.titel)}`,
    `LOCATION:${escapeIcs(afspraak.locatie)}`,
    'END:VEVENT',
    'END:VCALENDAR',
  ].join('\r\n')
}

function escapeIcs(waarde: string): string {
  return waarde.replace(/\\/g, '\\\\').replace(/;/g, '\\;').replace(/,/g, '\\,').replace(/\n/g, '\\n')
}

export function downloadTekstbestand(bestandsnaam: string, inhoud: string, mime: string): void {
  const blob = new Blob([inhoud], { type: mime })
  const url = URL.createObjectURL(blob)
  const a = document.createElement('a')
  a.href = url
  a.download = bestandsnaam
  a.click()
  URL.revokeObjectURL(url)
}
