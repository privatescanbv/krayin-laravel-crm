import fs from 'fs'

const UUID1 = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'

function extractScript(text, type) {
  const needle = `type="${type}"`
  const idx = text.lastIndexOf(needle) // content scripts are at the end
  if (idx < 0) return ''
  const gt = text.indexOf('>', idx)
  const end = text.indexOf('</script>', gt)
  return text.slice(gt + 1, end).trim()
}

function unescapeTemplate(raw) {
  // strip surrounding quotes if present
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

function mimeFor(byMime, uuid) {
  for (const [m, list] of Object.entries(byMime)) {
    if (list.includes(uuid)) return m
  }
  return null
}

function analyze(path) {
  const text = fs.readFileSync(path, 'utf8')
  console.log(`\n=== ${path.split(/[/\\]/).pop()} size=${text.length} ===`)

  const man = extractScript(text, '__bundler/manifest')
  console.log('manifest start:', man.slice(0, 80))
  const entries = [...man.matchAll(new RegExp(`"(${UUID1})":\\{"mime":"([^"]+)"`, 'g'))]
  const byMime = {}
  for (const [, uuid, mime] of entries) {
    ;(byMime[mime] ||= []).push(uuid)
  }
  console.log('assets:', entries.length)
  for (const mime of Object.keys(byMime).sort((a, b) => byMime[b].length - byMime[a].length)) {
    const uuids = byMime[mime]
    console.log(`  ${mime}: ${uuids.length}`)
    if (mime.startsWith('image/') || mime.includes('woff') || mime.includes('font')) {
      for (const u of uuids) console.log(`    ${u}`)
    }
  }

  const po = extractScript(text, '__bundler/page_order')
  console.log('page_order:', po.slice(0, 200))

  const tmplRaw = extractScript(text, '__bundler/template')
  const tmpl = unescapeTemplate(tmplRaw)
  console.log('template chars:', tmpl.length)
  console.log('template head:', tmpl.slice(0, 120).replace(/\n/g, ' '))

  // img tags
  const imgRe = new RegExp(`<img\\b[^>]*src="(${UUID1})"[^>]*>`, 'gi')
  const seenImg = new Set()
  for (const m of tmpl.matchAll(imgRe)) {
    const tag = m[0]
    const uuid = m[1]
    if (seenImg.has(uuid + tag.slice(0, 40))) continue
    seenImg.add(uuid + tag.slice(0, 40))
    const alt = (tag.match(/alt="([^"]*)"/) || [])[1] || ''
    console.log(`  IMG ${uuid} mime=${mimeFor(byMime, uuid)} alt=${JSON.stringify(alt)}`)
  }

  // url(uuid)
  const urls = [
    ...new Set([...tmpl.matchAll(new RegExp(`url\\((?:"|')?(${UUID1})`, 'g'))].map((m) => m[1])),
  ]
  console.log('url(uuid) refs:', urls.length)
  for (const u of urls) {
    const m = mimeFor(byMime, u)
    const kind =
      m?.startsWith('image/') && m !== 'image/svg+xml'
        ? 'BG-PHOTO'
        : m?.startsWith('image/')
          ? 'BG-SVG'
          : m?.includes('woff') || m?.includes('font')
            ? 'FONT'
            : 'URL'
    console.log(`  ${kind} ${u} ${m}`)
  }

  // photo context: any non-svg image uuid appearing in template
  const photoUuids = Object.entries(byMime)
    .filter(([m]) => m.startsWith('image/') && m !== 'image/svg+xml')
    .flatMap(([, list]) => list)
  console.log('raster image assets:', photoUuids.length)
  for (const u of photoUuids) {
    const idxs = []
    let from = 0
    while (true) {
      const i = tmpl.indexOf(u, from)
      if (i < 0) break
      idxs.push(i)
      from = i + 1
      if (idxs.length > 5) break
    }
    console.log(`  PHOTO ${u} mime=${mimeFor(byMime, u)} occurrences=${idxs.length}`)
    for (const i of idxs.slice(0, 3)) {
      const ctx = tmpl.slice(Math.max(0, i - 140), i + u.length + 140).replace(/\s+/g, ' ')
      console.log(`    ctx: ${ctx}`)
    }
  }

  const tours = [...new Set([...tmpl.matchAll(/data-tour="([a-z0-9-]+)"/g)].map((m) => m[1]))].sort()
  console.log('data-tour:', tours)

  const flags = [
    ...new Set(
      [...tmpl.matchAll(/\b(is[A-Z][A-Za-z]{2,40})\b/g)]
        .map((m) => m[1])
        .filter((f) => !/is[A-Z0-9]{20,}/.test(f)),
    ),
  ].sort()
  console.log('is* flags:', flags)

  // screen section headers in template
  const h1s = [...tmpl.matchAll(/<h1[^>]*>([^<{]{0,80})/g)].map((m) => m[1].trim()).filter(Boolean)
  console.log('h1 samples:', [...new Set(h1s)].slice(0, 30))

  const h2s = [...tmpl.matchAll(/<h2[^>]*style="[^"]*"[^>]*>([^<{]{2,60})/g)].map((m) =>
    m[1].trim(),
  )
  console.log('h2 text samples:', [...new Set(h2s)].slice(0, 40))

  // empty states
  for (const m of tmpl.matchAll(/.{0,80}(Geen [a-z]|Nog geen|niets te|Alles wat we|Je bent er klaar).{0,120}/gi)) {
    const s = m[0].replace(/\s+/g, ' ').trim()
    console.log('  empty/ready:', s.slice(0, 240))
  }

  // account screen markers
  for (const key of [
    'isAccount',
    'Mijn account',
    'Persoonlijke',
    'Contactgegevens',
    'Machtigingen',
    'Toegankelijkheid',
    'Vorige aanmelding',
    'Nu te doen',
    'Nieuw voor jou',
    'Actieve trajecten',
    'Eerstvolgende',
    'background-image',
    'object-fit',
    'scrim-hero',
  ]) {
    const n = tmpl.split(key).length - 1
    if (n) console.log(`  hit ${JSON.stringify(key)}: ${n}`)
  }
}

for (const p of [
  String.raw`C:\Users\KMD\Downloads\patient_desktop.html`,
  String.raw`C:\Users\KMD\Downloads\patient_mobile.html`,
]) {
  analyze(p)
}
