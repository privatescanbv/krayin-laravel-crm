import fs from 'fs'

const UUID1 = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'

function extractScript(text, type) {
  const needle = `type="${type}"`
  const idx = text.lastIndexOf(needle)
  if (idx < 0) return ''
  const gt = text.indexOf('>', idx)
  const end = text.indexOf('</script>', gt)
  return text.slice(gt + 1, end).trim()
}

function unescapeTemplate(raw) {
  let s = raw.trim()
  if (s.startsWith('"') && s.endsWith('"')) s = s.slice(1, -1)
  return s
    .replace(/\\u002[Ff]/g, '/')
    .replace(/\\n/g, '\n')
    .replace(/\\r/g, '')
    .replace(/\\"/g, '"')
    .replace(/\\\//g, '/')
    .replace(/\\\\/g, '\\')
}

import { gunzipSync } from 'zlib'

function analyzeSync(label, path) {
  console.log(`\n======== ${label} ========`)
  const text = fs.readFileSync(path, 'utf8')
  let tmpl = unescapeTemplate(extractScript(text, '__bundler/template'))
  console.log('outer template len', tmpl.length)

  if (tmpl.length < 50000) {
    const manRaw = extractScript(text, '__bundler/manifest')
    const man = JSON.parse(manRaw)
    for (const [uuid, entry] of Object.entries(man)) {
      if (entry.mime === 'text/html' && entry.data) {
        const buf = Buffer.from(entry.data, 'base64')
        let inner
        try {
          inner = entry.compressed ? gunzipSync(buf).toString('utf8') : buf.toString('utf8')
        } catch {
          inner = buf.toString('utf8')
        }
        if (inner.includes('__bundler/template')) {
          // yet another nest?
          const nested = unescapeTemplate(extractScript(inner, '__bundler/template'))
          if (nested.length > 10000) {
            tmpl = nested
            console.log('nested template via', uuid, 'len', tmpl.length)
            continue
          }
          // parse nested manifest for real template
          const man2 = JSON.parse(extractScript(inner, '__bundler/manifest'))
          for (const [u2, e2] of Object.entries(man2)) {
            if (e2.mime === 'text/html' && e2.data) {
              const b2 = Buffer.from(e2.data, 'base64')
              let i2
              try {
                i2 = e2.compressed ? gunzipSync(b2).toString('utf8') : b2.toString('utf8')
              } catch {
                i2 = b2.toString('utf8')
              }
              if (i2.includes('isOverzicht') || i2.includes('__bundler/template')) {
                const t2 = i2.includes('__bundler/template')
                  ? unescapeTemplate(extractScript(i2, '__bundler/template'))
                  : i2
                if (t2.length > tmpl.length) {
                  tmpl = t2
                  console.log('deep template via', u2, 'len', tmpl.length)
                }
              }
            }
          }
        } else if (inner.includes('isOverzicht') && inner.length > tmpl.length) {
          tmpl = inner
          console.log('inner html via', uuid, 'len', tmpl.length)
        }
      }
    }
  }

  const flags = [...new Set([...tmpl.matchAll(/\b(is[A-Z][A-Za-z]{2,40})\b/g)].map((m) => m[1]))].sort()
  console.log('is* flags:', flags.join(', '))

  const scifs = [
    ...new Set([...tmpl.matchAll(/<sc-if value="\{\{ (is[A-Z][A-Za-z]+)/g)].map((m) => m[1])),
  ]
  console.log('sc-if is*:', scifs.join(', '))

  const labels = [...new Set([...tmpl.matchAll(/data-screen-label="([^"]+)"/g)].map((m) => m[1]))]
  console.log('data-screen-label:', labels)

  const h1s = [...tmpl.matchAll(/<h1[^>]*>([^<{]{0,120})/g)].map((m) => m[1].trim()).filter(Boolean)
  console.log('h1 unique:', JSON.stringify([...new Set(h1s)], null, 2))

  const h2s = [...tmpl.matchAll(/<h2[^>]*>([^<{]{2,80})/g)].map((m) => m[1].trim())
  console.log('h2 unique:', JSON.stringify([...new Set(h2s)], null, 2))

  const accIfs = [
    ...new Set([...tmpl.matchAll(/<sc-if value="\{\{ (acc[A-Z][A-Za-z]+)/g)].map((m) => m[1])),
  ]
  console.log('acc sc-if:', accIfs)

  const keys = [
    'Overzicht',
    'Afspraken',
    'Mijn zorgtraject',
    'Mijn dossier',
    'Berichten',
    'Bestanden',
    'Help',
    'Mijn account',
    'menuOpen',
    'sbCanCollapse',
    'bottomNav',
    'Tussentijds opslaan',
    'Definitief verzenden',
    'formProgress',
    'rookOpties',
    'Veiligheid in de MRI',
    'Algemene gezondheid',
    'Ondertekenen',
    'Kies je betaalmethode',
    'Betaling ontvangen',
    'Nieuw chatbericht',
    'Radiologieverslag',
    'MRI knie rechts',
    'Machtigingen',
    'Toegankelijkheid',
    'Delen van gegevens',
    'Notificaties',
    'Wie heeft mijn gegevens',
    'Persoon machtigen',
    'Historie delen',
    'Rechten beheren',
    'Toestemming bevestigen',
    'Toestemming intrekken',
    'isViewer',
    'isBeelden',
    'isDossier',
    'isBerichten',
    'isBestand',
    'isHelp',
    'isProfiel',
    'isDay',
    'isDocs',
    'isUitslag',
    'Je bent er klaar voor',
    'Geen bestanden gevonden',
    'Geen onderwerpen gevonden',
    'Geen vragen gevonden',
  ]
  for (const key of keys) console.log(`has "${key}":`, tmpl.includes(key))

  // Find nav labels from JS state if present in companion scripts — scan for label arrays
  const navLabelHits = [...tmpl.matchAll(/label:\s*'([^']{2,40})'/g)].map((m) => m[1])
  console.log('label: string samples:', [...new Set(navLabelHits)].slice(0, 80))

  const out = String.raw`C:\cursor\ps-patientportaal\portal\design-extract\_tmpl_${label}.html`
  fs.writeFileSync(out, tmpl, 'utf8')
  console.log('wrote', out, tmpl.length)
}

analyzeSync('desktop', String.raw`C:\Users\KMD\Downloads\patient_desktop (3).html`)
analyzeSync('mobile', String.raw`C:\Users\KMD\Downloads\patient_mobile (2).html`)
