import { formatDatumTijd } from '@/app/datums'

export function formatBerichtKlok(iso: string): string {
  return formatDatumTijd(iso)
}

export function formatChatDag(iso: string): string {
  return formatDatumTijd(iso).slice(0, 10)
}

export function formatGesprekTijd(iso: string): string {
  return formatDatumTijd(iso)
}
