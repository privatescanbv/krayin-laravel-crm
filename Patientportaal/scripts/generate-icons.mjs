#!/usr/bin/env node
/**
 * Genereert PWA-, favicon- en Capacitor-iconen uit resources/icon-source.png
 * (Privatescan Clientportaal-merk). Bron wordt fors verkleind/gecomprimeerd.
 */

import { mkdirSync, writeFileSync, copyFileSync, existsSync, statSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import sharp from 'sharp'

const root = join(dirname(fileURLToPath(import.meta.url)), '..')
const res = join(root, 'resources')
const publicIcons = join(root, 'public', 'icons')
const bron = join(res, 'icon-source.png')

const MERK_NAVY = { r: 29, g: 46, b: 84, alpha: 1 } // ~#1D2E54

mkdirSync(publicIcons, { recursive: true })
mkdirSync(res, { recursive: true })

if (!existsSync(bron)) {
  console.error('resources/icon-source.png ontbreekt')
  process.exit(1)
}

const kb = (pad) => `${(statSync(pad).size / 1024).toFixed(1)} KB`

/**
 * Flatten + palette-PNG (logo heeft weinig kleuren → vaak &lt;50 KB i.p.v. MB’s).
 */
function naarCompactPng(pipeline, { kleuren = 64, kwaliteit = 85 } = {}) {
  return pipeline
    .flatten({ background: MERK_NAVY })
    .removeAlpha()
    .png({
      compressionLevel: 9,
      adaptiveFiltering: true,
      effort: 10,
      palette: true,
      colors: kleuren,
      quality: kwaliteit,
      dither: 0.5,
    })
}

let uitgesnedenLogo = null

/** Snijdt de lege navy-rand weg, zodat het woordmerk het icoon vult. */
async function logoUitsnede() {
  if (uitgesnedenLogo) return uitgesnedenLogo
  const { data, info } = await sharp(bron).ensureAlpha().raw().toBuffer({ resolveWithObject: true })
  let minX = info.width
  let minY = info.height
  let maxX = 0
  let maxY = 0
  for (let y = 0; y < info.height; y += 1) {
    for (let x = 0; x < info.width; x += 1) {
      const i = (y * info.width + x) * info.channels
      const verschil =
        Math.abs(data[i] - MERK_NAVY.r) +
        Math.abs(data[i + 1] - MERK_NAVY.g) +
        Math.abs(data[i + 2] - MERK_NAVY.b)
      if (data[i + 3] > 20 && verschil > 36) {
        if (x < minX) minX = x
        if (y < minY) minY = y
        if (x > maxX) maxX = x
        if (y > maxY) maxY = y
      }
    }
  }
  if (maxX < minX || maxY < minY) {
    uitgesnedenLogo = await sharp(bron).png().toBuffer()
    return uitgesnedenLogo
  }
  const marge = Math.round(Math.max(maxX - minX + 1, maxY - minY + 1) * 0.04)
  const left = Math.max(0, minX - marge)
  const top = Math.max(0, minY - marge)
  const width = Math.min(info.width - left, maxX - minX + 1 + marge * 2)
  const height = Math.min(info.height - top, maxY - minY + 1 + marge * 2)
  uitgesnedenLogo = await sharp(bron).extract({ left, top, width, height }).png().toBuffer()
  return uitgesnedenLogo
}

/** Vierkante canvas met het woordmerk over de breedte gecentreerd. */
async function logoOpCanvas(size, logoSchaal = 0.92) {
  const logo = await sharp(await logoUitsnede())
    .resize({
      width: Math.round(size * logoSchaal),
      height: Math.round(size * logoSchaal),
      fit: 'inside',
      background: MERK_NAVY,
    })
    .flatten({ background: MERK_NAVY })
    .removeAlpha()
    .png()
    .toBuffer()
  return naarCompactPng(
    sharp({
      create: {
        width: size,
        height: size,
        channels: 3,
        background: MERK_NAVY,
      },
    }).composite([{ input: logo, gravity: 'centre' }]),
  ).toBuffer()
}

console.log(`Bron: ${bron} (${kb(bron)})`)

// Master 1024 voor Capacitor / stores
const master1024 = await logoOpCanvas(1024, 0.92)
await sharp(master1024).toFile(join(res, 'icon.png'))
console.log(`  resources/icon.png → ${kb(join(res, 'icon.png'))}`)

// Adaptive: navy achtergrond + logo in veilige zone (~66%)
await naarCompactPng(
  sharp({
    create: { width: 1024, height: 1024, channels: 3, background: MERK_NAVY },
  }),
).toFile(join(res, 'icon-background.png'))

/** Woordmerk zonder navy-vlak, voor de Android adaptive foreground. */
async function logoTransparant() {
  const { data, info } = await sharp(await logoUitsnede())
    .ensureAlpha()
    .raw()
    .toBuffer({ resolveWithObject: true })
  for (let i = 0; i < data.length; i += info.channels) {
    const afstand =
      Math.abs(data[i] - MERK_NAVY.r) +
      Math.abs(data[i + 1] - MERK_NAVY.g) +
      Math.abs(data[i + 2] - MERK_NAVY.b)
    if (afstand < 42) data[i + 3] = 0
    else if (afstand < 90) data[i + 3] = Math.round(((afstand - 42) / 48) * data[i + 3])
  }
  return sharp(data, { raw: { width: info.width, height: info.height, channels: 4 } })
    .png()
    .toBuffer()
}

// Adaptive foreground: uitgesneden woordmerk binnen de zichtbare 66%-zone.
const fgLogo = await sharp(await logoTransparant())
  .resize({ width: Math.round(1024 * 0.62), fit: 'inside' })
  .png()
  .toBuffer()
await sharp({
  create: {
    width: 1024,
    height: 1024,
    channels: 4,
    background: { r: 0, g: 0, b: 0, alpha: 0 },
  },
})
  .composite([{ input: fgLogo, gravity: 'centre' }])
  .png({ compressionLevel: 9, effort: 10 })
  .toFile(join(res, 'icon-foreground.png'))
console.log(`  adaptive fg/bg → ${kb(join(res, 'icon-foreground.png'))} / ${kb(join(res, 'icon-background.png'))}`)

// Splash (klein genoeg voor APK; 2732 full-bleed is zwaar — 1280 volstaat)
const splashLogo = await sharp(bron)
  .resize(720, 720, { fit: 'contain', background: MERK_NAVY })
  .flatten({ background: MERK_NAVY })
  .removeAlpha()
  .png()
  .toBuffer()
await naarCompactPng(
  sharp({
    create: { width: 1280, height: 1280, channels: 3, background: MERK_NAVY },
  }).composite([{ input: splashLogo, gravity: 'centre' }]),
).toFile(join(res, 'splash.png'))
copyFileSync(join(res, 'splash.png'), join(res, 'splash-dark.png'))
console.log(`  splash → ${kb(join(res, 'splash.png'))}`)

// Web / PWA
const web = [
  [32, join(root, 'public', 'favicon-32.png')],
  [48, join(publicIcons, 'icon-48.png')],
  [180, join(publicIcons, 'apple-touch-icon.png')],
  [192, join(publicIcons, 'icon-192.png')],
  [512, join(publicIcons, 'icon-512.png')],
  [512, join(publicIcons, 'maskable-512.png')],
]
for (const [size, pad] of web) {
  const maskable = pad.endsWith('maskable-512.png')
  const buf = await logoOpCanvas(size, maskable ? 0.68 : size <= 48 ? 0.96 : 0.92)
  await sharp(buf).toFile(pad)
  console.log(`  ${pad.replace(root + '\\', '').replace(root + '/', '')} → ${kb(pad)}`)
}

// Favicon.svg gebruikt hetzelfde uitgesneden woordmerk als de PNG-iconen.
const faviconSvgPng = await logoOpCanvas(192, 0.94)
writeFileSync(
  join(root, 'public', 'favicon.svg'),
  `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 192 192">
  <image width="192" height="192" href="data:image/png;base64,${faviconSvgPng.toString('base64')}"/>
</svg>
`,
)

// Optimaliseer bron via temp (sharp mag in≠uit niet hetzelfde pad zijn)
const bronTmp = join(res, 'icon-source.tmp.png')
await naarCompactPng(
  sharp(bron).resize(1024, 1024, { fit: 'inside', withoutEnlargement: true }),
).toFile(bronTmp)
copyFileSync(bronTmp, bron)
const { unlinkSync } = await import('node:fs')
unlinkSync(bronTmp)
console.log(`Bron geoptimaliseerd: ${kb(bron)}`)
console.log('Iconen klaar.')
