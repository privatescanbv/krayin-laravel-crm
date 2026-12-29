#!/usr/bin/env node
/**
 * Kopieert Apache/PHP-serverstukken naar live-zetten/
 * zodat public_html-test dezelfde S2S + httpOnly-sessie + headers heeft als Docker.
 */

import { cpSync, existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { loadEnv } from 'vite'

const root = join(dirname(fileURLToPath(import.meta.url)), '..')
const distDir = join(root, 'live-zetten')
const bronDir = join(root, 'public-html')

if (!existsSync(distDir)) {
  console.error('Geen live-zetten/ — draai eerst vite build')
  process.exit(1)
}
if (!existsSync(bronDir)) {
  console.error('Geen public-html/ bronmap')
  process.exit(1)
}

const env = loadEnv(process.env.MODE || 'production', root, '')
const origins = new Set()
for (const v of [env.VITE_KEYCLOAK_URL]) {
  if (!v) continue
  try {
    origins.add(new URL(v).origin)
  } catch {
    /* negeer ongeldige URL */
  }
}
origins.add('https://nominatim.openstreetmap.org')
const cspConnect = [...origins].join(' ')
// Alleen Keycloak mag in een iframe (silent check-sso). CRM blijft same-origin via de proxy.
let cspFrame = ''
if (env.VITE_KEYCLOAK_URL) {
  try {
    cspFrame = new URL(env.VITE_KEYCLOAK_URL).origin
  } catch {
    /* negeer ongeldige URL */
  }
}

const tpl = readFileSync(join(bronDir, '.htaccess.template'), 'utf8')
writeFileSync(
  join(distDir, '.htaccess'),
  tpl.replaceAll('__CSP_CONNECT_SRC__', cspConnect).replaceAll('__CSP_FRAME_SRC__', cspFrame),
  'utf8',
)

mkdirSync(join(distDir, 'php'), { recursive: true })
cpSync(join(bronDir, 'php'), join(distDir, 'php'), { recursive: true })

const demoBuild = process.env.PORTAL_DEMO_BUILD === '1'
writeFileSync(
  join(distDir, 'php', 'demo-omgeving.php'),
  [
    '<?php',
    'declare(strict_types=1);',
    '/** Gegenereerd door prepare-public-html. Alleen build:demo zet true. */',
    `const PP_DEMO_OMGEVING = ${demoBuild ? 'true' : 'false'};`,
    '',
  ].join('\n'),
  'utf8',
)
cpSync(
  join(bronDir, 'server-config.example.php'),
  join(distDir, 'server-config.example.php'),
)

// Optioneel lokaal secret (gitignored): portal/server-config.php → live-zetten/
const lokaleConfig = join(root, 'server-config.php')
if (existsSync(lokaleConfig)) {
  cpSync(lokaleConfig, join(distDir, 'server-config.php'))
  console.log('server-config.php meegenomen naar live-zetten/ (lokaal, niet in git)')
} else {
  console.log('Geen portal/server-config.php — alleen example meegenomen')
}

console.log(
  `public_html-klaar: .htaccess + php/ + config (CSP connect-src: ${cspConnect || '(leeg — vul VITE_* URLs)'} )`,
)
