import fs from 'fs'

const d = fs.readFileSync(String.raw`C:\cursor\ps-patientportaal\portal\design-extract\_tmpl_desktop.html`, 'utf8')
const m = fs.readFileSync(String.raw`C:\cursor\ps-patientportaal\portal\design-extract\_tmpl_mobile.html`, 'utf8')
console.log('len d/m', d.length, m.length)
console.log('equal?', d === m)

function section(flag, after = 2500) {
  const needle = `<sc-if value="{{ ${flag}`
  const i = d.indexOf(needle)
  if (i < 0) return console.log('MISSING', flag)
  const chunk = d.slice(i, i + after).replace(/\s+/g, ' ')
  console.log('\n====', flag, '====')
  console.log(chunk.slice(0, after))
}

for (const f of ['isPay', 'isDossier', 'isBerichten', 'isDocs', 'isUitslag', 'isViewer', 'isProfiel']) {
  section(f, 1800)
}

// afspraak detail when ad selected
const adi = d.indexOf('{{ ad.title }}')
console.log('\n==== afspraak detail around ad.title ====')
console.log(d.slice(adi - 400, adi + 1200).replace(/\s+/g, ' '))

// empty states
console.log('\n==== empty states ====')
for (const m of d.matchAll(/.{0,60}(Je hebt nu geen|Je hebt nog geen|Geen [a-z]|Je bent er klaar|Alles wat we).{0,140}/gi)) {
  console.log('-', m[0].replace(/\s+/g, ' ').trim())
}

// chrome responsive bits
console.log('\n==== chrome ====')
const chromeKeys = [
  'narrow',
  'menuOpen',
  'sbCanCollapse',
  'asideX',
  'translateX(-100%)',
  'hamburger',
  'menuToggle',
  'padding:100px',
  'a11yPad',
]
for (const k of chromeKeys) console.log(k, d.includes(k))

// navItems construction
const ni = d.indexOf("label: 'Overzicht'")
console.log('\nnav near Overzicht:')
console.log(d.slice(ni - 200, ni + 900))

// account onderdelen list
const ao = d.indexOf('accOnderdelen')
console.log('\naccOnderdelen sample:')
const hits = [...d.matchAll(/accOnderdelen[\s\S]{0,1200}/g)].slice(0, 2)
for (const h of hits) console.log(h[0].slice(0, 900), '\n---')

// pay success / methods
const pay = d.indexOf('Kies je betaalmethode')
console.log('\npay methods:')
console.log(d.slice(pay - 100, pay + 1500).replace(/\s+/g, ' '))

// dossier cards
const dos = d.indexOf('isDossier')
console.log('\ndossier:')
console.log(d.slice(dos, dos + 2200).replace(/\s+/g, ' '))

// berichten nieuw
const bn = d.indexOf('Nieuw chatbericht')
console.log('\nnieuw chat:')
console.log(d.slice(bn - 200, bn + 1200).replace(/\s+/g, ' '))

// viewer
const vw = d.indexOf('isViewer')
console.log('\nviewer:')
console.log(d.slice(vw, vw + 2000).replace(/\s+/g, ' '))

// uitslag
const ui = d.indexOf('isUitslag')
console.log('\nuitslag:')
console.log(d.slice(ui, ui + 1800).replace(/\s+/g, ' '))
