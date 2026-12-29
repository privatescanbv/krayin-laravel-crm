const MAANDEN = [
  'januari',
  'februari',
  'maart',
  'april',
  'mei',
  'juni',
  'juli',
  'augustus',
  'september',
  'oktober',
  'november',
  'december',
]

export const WEEKDAGEN = ['ma', 'di', 'wo', 'do', 'vr', 'za', 'zo']

export function maandNaam(maand: number): string {
  const naam = MAANDEN[maand] ?? ''
  return naam ? naam.charAt(0).toUpperCase() + naam.slice(1) : ''
}

export function naarIso(jaar: number, maand: number, dag: number): string {
  return `${jaar}-${String(maand + 1).padStart(2, '0')}-${String(dag).padStart(2, '0')}`
}

export function vandaagIso(nu = new Date()): string {
  return naarIso(nu.getFullYear(), nu.getMonth(), nu.getDate())
}

export function jarenTerugIso(jaren: number, nu = new Date()): string {
  const datum = new Date(nu.getFullYear(), nu.getMonth(), nu.getDate())
  datum.setFullYear(datum.getFullYear() - jaren)
  return naarIso(datum.getFullYear(), datum.getMonth(), datum.getDate())
}

export function leesIso(waarde: string): { jaar: number; maand: number; dag: number } | null {
  const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(waarde.trim())
  if (!match) return null
  const jaar = Number(match[1])
  const maand = Number(match[2]) - 1
  const dag = Number(match[3])
  const datum = new Date(jaar, maand, dag)
  if (datum.getFullYear() !== jaar || datum.getMonth() !== maand || datum.getDate() !== dag) return null
  return { jaar, maand, dag }
}

export function toonDatum(waarde: string): string {
  const delen = leesIso(waarde)
  if (!delen) return ''
  return `${String(delen.dag).padStart(2, '0')}-${String(delen.maand + 1).padStart(2, '0')}-${delen.jaar}`
}

export function parseInvoer(waarde: string): string | null {
  const tekst = waarde.trim()
  if (!tekst) return ''
  const iso = leesIso(tekst)
  if (iso) return naarIso(iso.jaar, iso.maand, iso.dag)
  const nl = /^(\d{1,2})[-/.](\d{1,2})[-/.](\d{4})$/.exec(tekst)
  if (!nl) return null
  const dag = Number(nl[1])
  const maand = Number(nl[2]) - 1
  const jaar = Number(nl[3])
  const datum = new Date(jaar, maand, dag)
  if (datum.getFullYear() !== jaar || datum.getMonth() !== maand || datum.getDate() !== dag) return null
  return naarIso(jaar, maand, dag)
}

export function binnenBereik(iso: string, min?: string, max?: string): boolean {
  if (min && iso < min) return false
  if (max && iso > max) return false
  return true
}

export function kalenderDagen(jaar: number, maand: number): { iso: string; dag: number; buiten: boolean }[] {
  const eerste = new Date(jaar, maand, 1)
  const startOffset = (eerste.getDay() + 6) % 7
  const start = new Date(jaar, maand, 1 - startOffset)
  return Array.from({ length: 42 }, (_, index) => {
    const datum = new Date(start.getFullYear(), start.getMonth(), start.getDate() + index)
    return {
      iso: naarIso(datum.getFullYear(), datum.getMonth(), datum.getDate()),
      dag: datum.getDate(),
      buiten: datum.getMonth() !== maand,
    }
  })
}
