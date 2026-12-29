import type { DocumentItem } from './types'

function norm(waarde: string): string {
  return waarde.toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim()
}

/** Koppelt een CRM-document aan een verwacht trajectbestand op titel. */
export function vindTrajectDocument(
  documenten: DocumentItem[],
  label: string,
  trajectId: string,
): DocumentItem | undefined {
  const doel = norm(label)
  const woorden = doel.split(' ').filter((woord) => woord.length > 3)
  return documenten.find((doc) => {
    if (doc.trajectId && doc.trajectId !== trajectId) return false
    const titel = norm(doc.titel)
    if (titel.includes(doel) || doel.includes(titel)) return true
    return woorden.length > 0 && woorden.every((woord) => titel.includes(woord))
  })
}
