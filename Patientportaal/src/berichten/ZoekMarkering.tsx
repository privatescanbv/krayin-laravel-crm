export function ZoekMarkering({ tekst, zoek }: { tekst: string; zoek: string }) {
  const naald = zoek.trim()
  if (!naald) return tekst

  const bron = tekst.toLowerCase()
  const doel = naald.toLowerCase()
  const delen: Array<string | { mark: string; key: number }> = []
  let index = 0
  let sleutel = 0

  while (index < tekst.length) {
    const hit = bron.indexOf(doel, index)
    if (hit < 0) {
      delen.push(tekst.slice(index))
      break
    }
    if (hit > index) delen.push(tekst.slice(index, hit))
    delen.push({ mark: tekst.slice(hit, hit + naald.length), key: sleutel })
    sleutel += 1
    index = hit + naald.length
  }

  return (
    <>
      {delen.map((deel) =>
        typeof deel === 'string' ? deel : <mark key={deel.key}>{deel.mark}</mark>,
      )}
    </>
  )
}
