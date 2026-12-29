import fs from 'fs'
const s = fs.readFileSync(
  String.raw`C:\cursor\ps-patientportaal\portal\design-extract\mobile-template.html`,
  'utf8',
)
const i = s.indexOf('ak.bg')
console.log('ak.bg contexts:')
let from = 0
for (let n = 0; n < 8; n++) {
  const j = s.indexOf('ak:', from)
  if (j < 0) break
  console.log(s.slice(j, j + 200).replace(/\s+/g, ' '))
  from = j + 3
}
const k = s.indexOf('ak =')
console.log('\nak assign', s.slice(k, k + 400).replace(/\s+/g, ' '))
const m = s.match(/bg:\s*(['"`])(#[0-9A-Fa-f]{3,8}|linear-gradient\([^)]+\))\1/g)
console.log('\nbg assigns', [...new Set(m || [])].slice(0, 40))

// sidebar width
for (const pat of ['sbWidth', 'asideWidth', 'width:248', 'width:260', 'width:272', 'width:240']) {
  console.log(pat, s.split(pat).length - 1)
}
console.log('max-width content', [...new Set(s.match(/max-width:\d+px/g) || [])].slice(0, 20))
