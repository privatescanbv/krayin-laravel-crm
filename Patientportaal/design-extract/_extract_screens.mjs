import fs from 'fs'
import { inflateSync, gunzipSync } from 'zlib'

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

function decodeAsset(entry) {
  // entry.data is base64, optionally gzip-compressed
  const buf = Buffer.from(entry.data, 'base64')
  if (entry.compressed) {
    try {
      return gunzipSync(buf).toString('utf8')
    } catch {
      try {
        return inflateSync(buf).toString('utf8')
      } catch (e) {
        return buf.toString('utf8')
      }
    }
  }
  return buf.toString('utf8')
}

function parseManifest(man) {
  // Don't JSON.parse entire huge object if possible — but we need data fields for small assets
  return JSON.parse(man)
}

function sliceAround(text, needle, before = 200, after = 2500) {
  const i = text.indexOf(needle)
  if (i < 0) return null
  return text.slice(Math.max(0, i - before), Math.min(text.length, i + after))
}

const desktop = fs.readFileSync(String.raw`C:\Users\KMD\Downloads\patient_desktop.html`, 'utf8')
const tmpl = unescapeTemplate(extractScript(desktop, '__bundler/template'))
const outDir = String.raw`C:\cursor\ps-patientportaal\portal\design-extract`

// Save key screen snippets
const targets = [
  ['account-snip.html', 'Mijn account'],
  ['account-persoon.html', 'Persoonsgegevens'],
  ['account-onderdelen.html', 'Accountonderdelen'],
  ['afspraken-empty.html', 'geen afspraak gepland'],
  ['zorg-empty.html', 'geen openstaand zorgtraject'],
  ['berichten-snip.html', 'Chatberichten'],
  ['bestanden-empty.html', 'Geen bestanden gevonden'],
  ['taakbalk-snip.html', 'data-m="taak"'],
  ['header-bar.html', 'Vorige aanmelding'],
  ['nieuws-snip.html', 'Nieuw voor jou'],
  ['trajecten-snip.html', 'Mijn actieve zorgtrajecten'],
]

for (const [file, needle] of targets) {
  const snip = sliceAround(tmpl, needle, 300, 3500)
  if (snip) {
    fs.writeFileSync(`${outDir}\\${file}`, snip, 'utf8')
    console.log('wrote', file, snip.length)
  } else {
    console.log('MISSING', needle)
  }
}

// Visual pattern census from desktop template
const patterns = {
  'border-radius:28px': 0,
  'border-radius:22px': 0,
  'border-radius:20px': 0,
  'border-radius:18px': 0,
  'border-radius:16px': 0,
  'border-radius:14px': 0,
  'border-radius:12px': 0,
  'border-radius:11px': 0,
  'border-radius:9px': 0,
  'border-radius:8px': 0,
  'border-radius:999px': 0,
  'box-shadow:': 0,
  'background:#fff': 0,
  'background:#F3F3F0': 0,
  'background:#FAF9F5': 0,
  'font-size:40px': 0,
  'font-size:22px': 0,
  'font-size:17px': 0,
  'font-size:15px': 0,
  'font-size:14px': 0,
  'font-size:13.5px': 0,
  'font-size:12px': 0,
  'gap:48px': 0,
  'gap:28px': 0,
  'padding:20px 28px': 0,
  'height:42px': 0,
  'height:44px': 0,
  'height:48px': 0,
}
for (const k of Object.keys(patterns)) patterns[k] = tmpl.split(k).length - 1
console.log('\npattern census:', patterns)

// Extract account section more carefully via isProfiel
const acc = sliceAround(tmpl, 'isProfiel', 100, 8000)
if (acc) {
  fs.writeFileSync(`${outDir}\\profiel-snip.html`, acc, 'utf8')
  console.log('wrote profiel-snip.html', acc.length)
}

// Mobile: decode nested HTML page
const mobile = fs.readFileSync(String.raw`C:\Users\KMD\Downloads\patient_mobile.html`, 'utf8')
const man = parseManifest(extractScript(mobile, '__bundler/manifest'))
for (const [uuid, entry] of Object.entries(man)) {
  console.log('mobile asset', uuid, entry.mime, 'compressed=', entry.compressed, 'datalen=', entry.data?.length)
  if (entry.mime === 'text/html') {
    const html = decodeAsset(entry)
    fs.writeFileSync(`${outDir}\\mobile-inner.html`, html, 'utf8')
    console.log('wrote mobile-inner.html', html.length)
    // check if nested bundler again
    if (html.includes('__bundler/manifest')) {
      console.log('mobile-inner is ALSO a bundler!')
      const innerMan = parseManifest(extractScript(html, '__bundler/manifest'))
      const mimes = {}
      for (const [u, e] of Object.entries(innerMan)) {
        ;(mimes[e.mime] ||= []).push(u)
      }
      console.log('inner mimes:', Object.fromEntries(Object.entries(mimes).map(([k, v]) => [k, v.length])))
      for (const [mime, list] of Object.entries(mimes)) {
        if (mime.startsWith('image/')) console.log('  images', mime, list)
      }
      const innerTmpl = unescapeTemplate(extractScript(html, '__bundler/template'))
      fs.writeFileSync(`${outDir}\\mobile-template.html`, innerTmpl.slice(0, 200000), 'utf8')
      console.log('mobile template chars', innerTmpl.length)
      // compare to desktop?
      console.log('mobile has isOverzicht', innerTmpl.includes('isOverzicht'))
      console.log('mobile has Mijn account', innerTmpl.includes('Mijn account'))
      console.log('mobile body bg', (innerTmpl.match(/body\{[^}]+\}/) || [])[0])
      console.log('mobile F3F3F0 count', innerTmpl.split('#F3F3F0').length - 1)
    } else {
      console.log('mobile-inner head', html.slice(0, 500))
    }
  }
}

// Also check desktop nested HTML pages for photos
const dMan = parseManifest(extractScript(desktop, '__bundler/manifest'))
for (const [uuid, entry] of Object.entries(dMan)) {
  if (entry.mime === 'text/html' && entry.data?.length < 500000) {
    try {
      const html = decodeAsset(entry)
      const hasImg = /image\/(jpeg|png|webp)/.test(html) || /<img /i.test(html)
      const hasPhotoMime = /"mime":"image\/(jpeg|png|webp)"/.test(html)
      console.log(
        'desktop nested html',
        uuid,
        'len=',
        html.length,
        'hasImgTag=',
        /<img /i.test(html),
        'hasPhotoMime=',
        hasPhotoMime,
        'hero=',
        (html.match(/hero/gi) || []).length,
      )
    } catch (e) {
      console.log('decode fail', uuid, e.message)
    }
  }
}
