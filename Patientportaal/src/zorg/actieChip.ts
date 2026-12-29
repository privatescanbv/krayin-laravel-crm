import type { ActieChipToon, Merk, OpenActie, Zorgtraject } from '@/api/types'
import { formatDatumTijd } from '@/app/datums'

function kalenderDagen(deadline: string, nu: Date): number {
  const doel = new Date(deadline)
  const start = new Date(nu.getFullYear(), nu.getMonth(), nu.getDate())
  const eind = new Date(doel.getFullYear(), doel.getMonth(), doel.getDate())
  return Math.round((eind.getTime() - start.getTime()) / 86_400_000)
}

export function chipVoorActie(
  deadline: string | undefined,
  opties: { ondertekenen?: boolean; nu?: Date } = {},
): { chip: string; chipToon: ActieChipToon; urgent: boolean } {
  const nu = opties.nu ?? new Date()
  if (opties.ondertekenen && !deadline) {
    return { chip: 'Nog te ondertekenen', chipToon: 'urgent', urgent: true }
  }
  if (!deadline) {
    return { chip: 'Nog te doen', chipToon: 'neutraal', urgent: false }
  }
  const verlopen = new Date(deadline).getTime() < nu.getTime()
  const dagen = kalenderDagen(deadline, nu)
  if (verlopen || dagen < 0) {
    return {
      chip: opties.ondertekenen ? 'Nog te ondertekenen' : 'Nog te doen',
      chipToon: 'urgent',
      urgent: true,
    }
  }
  if (opties.ondertekenen) {
    return { chip: 'Nog te ondertekenen', chipToon: 'urgent', urgent: true }
  }
  if (dagen === 0) return { chip: 'Vandaag nodig', chipToon: 'morgen', urgent: true }
  if (dagen === 1) return { chip: 'Morgen nodig', chipToon: 'morgen', urgent: false }
  if (dagen <= 3) return { chip: `Nog ${dagen} dagen`, chipToon: 'dagen', urgent: false }
  return { chip: `Vóór ${formatDatumTijd(deadline)}`, chipToon: 'deadline', urgent: false }
}

export function nodigVoorTraject(traject?: Pick<Zorgtraject, 'merk' | 'afspraken' | 'titel'>): string {
  const tekst = `${traject?.titel ?? ''} ${(traject?.afspraken ?? []).map((a) => a.titel).join(' ')}`.toLowerCase()
  if (tekst.includes('mri')) return 'Nodig voor je MRI-scan'
  if (tekst.includes('operatie')) return 'Nodig voor je operatie'
  if (traject?.merk === 'herniapoli') return 'Nodig voor je behandeling'
  if (tekst.includes('scan') || traject?.merk === 'privatescan') return 'Nodig voor je onderzoek'
  return 'Nodig voor je afspraak'
}

export function metActieChip(actie: OpenActie, deadline?: string, traject?: Zorgtraject): OpenActie {
  const chip = chipVoorActie(deadline ?? actie.deadline, { ondertekenen: actie.type === 'ondertekenen' })
  return {
    ...actie,
    deadline: deadline ?? actie.deadline,
    chip: chip.chip,
    chipToon: chip.chipToon,
    urgent: chip.urgent || actie.urgent,
    nodigVoor: traject ? nodigVoorTraject(traject) : actie.nodigVoor,
    merk: actie.merk ?? traject?.merk,
  }
}

export function belMerkVoorActies(acties: OpenActie[], trajecten: Array<{ merk?: Merk }> = []): Merk {
  if (acties.some((actie) => actie.merk === 'herniapoli') || trajecten.some((traject) => traject.merk === 'herniapoli')) {
    return 'herniapoli'
  }
  return 'privatescan'
}
