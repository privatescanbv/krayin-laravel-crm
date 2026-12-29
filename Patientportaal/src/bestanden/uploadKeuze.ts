import type { DocumentTypeOptie } from '@/api/poorten'

function norm(waarde: string | undefined): string {
  return (waarde ?? '').trim().toLowerCase()
}

function zoekType(types: DocumentTypeOptie[], test: (label: string) => boolean): string | undefined {
  return types.find((item) => test(norm(item.label)))?.id
}

/** Kiest het CRM-documenttype dat bij een uploadtaak hoort. */
export function kiesUploadTypeId(
  types: DocumentTypeOptie[],
  voorkeur?: { typeId?: string; typeLabel?: string; titel?: string },
): string {
  if (!voorkeur) return ''
  if (voorkeur.typeId && types.some((item) => item.id === voorkeur.typeId)) {
    return voorkeur.typeId
  }

  const labels = [voorkeur.typeLabel, voorkeur.titel].map(norm).filter(Boolean)
  const exact = types.find((item) => labels.includes(norm(item.label)))
  if (exact) return exact.id

  const bevat = types.find((item) => {
    const label = norm(item.label)
    return Boolean(label && labels.some((zoek) => zoek.includes(label) || label.includes(zoek)))
  })
  if (bevat) return bevat.id

  const tekst = labels.join(' ')
  if (/verwijs|huisarts|brief|aanlever|extern/.test(tekst)) {
    return zoekType(types, (label) => label.includes('extern')) ?? ''
  }
  if (/factuur|financ|declar/.test(tekst)) {
    return zoekType(types, (label) => label.includes('financ')) ?? ''
  }
  if (/recept/.test(tekst)) {
    return zoekType(types, (label) => label.includes('recept')) ?? ''
  }
  if (/verslag/.test(tekst)) {
    return zoekType(types, (label) => label.includes('verslag')) ?? ''
  }
  if (/beeld|mri|scan/.test(tekst)) {
    return zoekType(types, (label) => label.includes('beeld')) ?? ''
  }
  if (/vragenlijst/.test(tekst)) {
    return zoekType(types, (label) => label.includes('vragenlijst')) ?? ''
  }
  return ''
}
