#!/usr/bin/env node
/**
 * Post-build smoke guards voor het patiëntenportaal.
 *
 * Verwacht een bestaande `live-zetten/` (`build:docker`, `build:apache` of `build:demo`).
 * Target: `node scripts/smoke-build.mjs docker|apache|demo` (default: docker).
 */

import { existsSync, readdirSync, readFileSync, statSync } from 'node:fs'
import { dirname, join, relative } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = join(dirname(fileURLToPath(import.meta.url)), '..')
const distDir = join(root, 'live-zetten')
const failures = []

const argTarget = (process.argv[2] || process.env.SMOKE_TARGET || 'docker')
  .toLowerCase()
  .replace(/^--target=/, '')
const target = argTarget === 'apache' || argTarget === 'demo' ? argTarget : 'docker'


function fail(msg) {
  failures.push(msg)
}

function ok(msg) {
  console.log(`  ✓ ${msg}`)
}

function leesTekst(pad) {
  return readFileSync(pad, 'utf8')
}

function verzamelBestanden(dir, pred) {
  const out = []
  if (!existsSync(dir)) return out
  for (const naam of readdirSync(dir)) {
    const pad = join(dir, naam)
    const st = statSync(pad)
    if (st.isDirectory()) out.push(...verzamelBestanden(pad, pred))
    else if (pred(pad, naam)) out.push(pad)
  }
  return out
}

function assertBevat(tekst, naald, label) {
  if (!tekst.includes(naald)) fail(`${label}: verwacht «${naald}»`)
  else ok(label)
}

function assertNietBevat(tekst, naald, label) {
  if (tekst.includes(naald)) fail(`${label}: verboden «${naald}» gevonden`)
  else ok(label)
}

/** Verboden substrings in de productiebundle (test/debug/secrets). */
const VERBODEN_IN_BUNDLE = [
  { naald: 'debugger', label: 'bundle zonder debugger' },
  { naald: 'sourceMappingURL', label: 'bundle zonder sourceMappingURL' },
  { naald: 'CRM_API_KEY', label: 'bundle zonder CRM_API_KEY' },
  { naald: 'X-API-KEY', label: 'bundle zonder X-API-KEY literal' },
  // Testtools / runners
  { naald: 'vitest', label: 'bundle zonder vitest' },
  { naald: '@vitest', label: 'bundle zonder @vitest' },
  { naald: '@testing-library', label: 'bundle zonder @testing-library' },
  { naald: 'testing-library', label: 'bundle zonder testing-library' },
  { naald: 'jest-dom', label: 'bundle zonder jest-dom' },
  { naald: 'happy-dom', label: 'bundle zonder happy-dom' },
  { naald: '@playwright', label: 'bundle zonder playwright' },
  { naald: 'cypress', label: 'bundle zonder cypress' },
  { naald: '__VITEST__', label: 'bundle zonder __VITEST__' },
  { naald: 'vi.mock', label: 'bundle zonder vi.mock' },
  // Debug-instrumentatie / agent-ingest
  { naald: 'debugAgentLog', label: 'bundle zonder debugAgentLog' },
  { naald: '127.0.0.1:7441', label: 'bundle zonder debug-ingest host' },
  { naald: 'X-Debug-Session-Id', label: 'bundle zonder X-Debug-Session-Id' },
  { naald: '#region agent log', label: 'bundle zonder agent-log regions' },
]

const VERBODEN_BESTANDSNAMEN = [
  { test: (n) => /\.test\./i.test(n), label: 'geen *.test.* in live-zetten' },
  { test: (n) => /\.spec\./i.test(n), label: 'geen *.spec.* in live-zetten' },
  { test: (n) => n === 'setup.ts' || n === 'setup.js', label: 'geen test-setup in live-zetten' },
  { test: (n) => n === 'coverage' || n.startsWith('coverage-'), label: 'geen coverage-artefacten' },
]

console.log(`Smoke-build [${target}]: productie-artefacten (live-zetten)\n`)

if (!existsSync(distDir)) {
  console.error('Geen live-zetten/ — draai eerst: npm run build:docker of build:apache')
  process.exit(1)
}

const indexHtml = join(distDir, 'index.html')
if (!existsSync(indexHtml)) {
  fail('live-zetten/index.html ontbreekt')
} else {
  ok('live-zetten/index.html aanwezig')
  const html = leesTekst(indexHtml)
  assertNietBevat(html, 'sourceMappingURL', 'index.html zonder sourceMappingURL')
  assertNietBevat(html, 'vitest', 'index.html zonder vitest')
  assertNietBevat(html, '@testing-library', 'index.html zonder testing-library')
}

if (target === 'apache' || target === 'demo') {
  // public_html-test/demo: Apache/PHP zelfde S2S + sessie + headers als Docker.
  const htaccess = join(distDir, '.htaccess')
  if (!existsSync(htaccess)) {
    fail('live-zetten/.htaccess ontbreekt (prepare-public-html)')
  } else {
    const ht = leesTekst(htaccess)
    assertBevat(ht, 'Content-Security-Policy', '.htaccess CSP')
    assertBevat(ht, 'AddType application/javascript .mjs', '.htaccess serveert .mjs als JavaScript')
    assertBevat(ht, "frame-src 'self' blob: https://", '.htaccess staat Keycloak-iframe toe')
    assertNietBevat(ht, '__CSP_FRAME_SRC__', '.htaccess frame-src is ingevuld')
    assertBevat(ht, 'X-Content-Type-Options', '.htaccess nosniff')
    assertBevat(ht, 'Strict-Transport-Security', '.htaccess HSTS')
    assertBevat(ht, 'crm-s2s/', '.htaccess S2S-rewrite')
    assertBevat(ht, 'auth/sessie', '.htaccess auth-sessie-rewrite')
    assertBevat(ht, 'auth/sessie/voorwaarden', '.htaccess voorwaarden-rewrite')
    assertBevat(ht, 'server-config.php', '.htaccess blokkeert server-config')
    assertBevat(ht, 'Require all denied', '.htaccess deny-regels')
  }

  for (const rel of [
    'php/crm-s2s.php',
    'php/api-proxy.php',
    'php/auth-sessie.php',
    'php/bootstrap.php',
    'php/twee-factor.php',
    'php/demo-omgeving.php',
    'server-config.example.php',
  ]) {
    if (!existsSync(join(distDir, rel))) fail(`live-zetten/${rel} ontbreekt`)
    else ok(`live-zetten/${rel} aanwezig`)
  }

  assertBevat(leesTekst(join(distDir, '.htaccess')), 'api/', '.htaccess CRM /api-proxy')
  assertBevat(leesTekst(join(distDir, '.htaccess')), 'RewriteRule ^assets/ - [R=404,L]', '.htaccess geeft ontbrekende assets 404')
  const apiPhp = leesTekst(join(distDir, 'php/api-proxy.php'))
  assertBevat(apiPhp, 'Authorization', 'API-proxy geeft Bearer door')
  assertNietBevat(apiPhp, 'X-API-KEY', 'API-proxy gebruikt geen S2S API-key')
  assertBevat(apiPhp, 'pp_2fa_past_bij_bearer', 'PHP API-proxy kent 2FA-cookiecontrole')
  assertNietBevat(apiPhp, 'PORTAL_TWEE_FACTOR_OVERSLAAN', 'PHP API-proxy gebruikt geen localhost-skipvlag')
  const tweeFactorPhp = leesTekst(join(distDir, 'php/twee-factor.php'))
  assertBevat(tweeFactorPhp, 'pp_2fa_past_bij_bearer', 'PHP 2FA-poort aanwezig')
  assertNietBevat(tweeFactorPhp, 'PORTAL_TWEE_FACTOR_OVERSLAAN', 'PHP 2FA slaat localhost niet over')
  const demoPhp = leesTekst(join(distDir, 'php/demo-omgeving.php'))
  assertBevat(apiPhp, 'pp_2fa_past_bij_bearer()', 'PHP API-proxy eist de 2FA-cookie')
  assertNietBevat(apiPhp, '$demoOmgeving', 'PHP API-proxy slaat 2FA niet over voor demo')
  if (target === 'demo') {
    assertBevat(demoPhp, 'PP_DEMO_OMGEVING = true', 'demo-build markeert de demo-omgeving')
  } else {
    assertBevat(demoPhp, 'PP_DEMO_OMGEVING = false', 'live apache houdt de demo-vlag uit')
    assertNietBevat(demoPhp, 'PP_DEMO_OMGEVING = true', 'live apache zet de demo-vlag niet')
  }

  // Mag lokaal in live-zetten voor upload; mag nooit in git (zie .gitignore).
  if (existsSync(join(distDir, 'server-config.php'))) {
    ok('server-config.php aanwezig in live-zetten (upload; niet committen)')
  } else {
    ok('geen server-config.php — na upload example → server-config.php op de server')
  }

  const s2sPhp = leesTekst(join(distDir, 'php/crm-s2s.php'))
  assertBevat(s2sPhp, 'forgot-password', 'S2S PHP allowlist forgot-password')
  assertBevat(s2sPhp, 'X-API-KEY', 'S2S PHP zet API-key server-side')
  assertNietBevat(s2sPhp, "crm_api_key' => '", 'S2S PHP hardcode geen API-key')

  const voorbeeldCfg = leesTekst(join(distDir, 'server-config.example.php'))
  assertBevat(voorbeeldCfg, "'crm_api_key' => ''", 'voorbeeld-config heeft lege API-key')
} else {
  // Docker-image: geen Apache/PHP-restanten in live-zetten.
  for (const rel of ['.htaccess', 'php', 'server-config.example.php', 'server-config.php']) {
    if (existsSync(join(distDir, rel))) {
      fail(`docker-build mag geen ${rel} in live-zetten hebben (gebruik build:apache)`)
    } else {
      ok(`docker-build zonder ${rel}`)
    }
  }
}

const mapFiles = verzamelBestanden(distDir, (_p, n) => n.endsWith('.map'))
if (mapFiles.length > 0) {
  fail(`sourcemaps in live-zetten: ${mapFiles.map((p) => relative(distDir, p)).join(', ')}`)
} else {
  ok('geen .map-bestanden in live-zetten')
}

const alleBestanden = verzamelBestanden(distDir, () => true)
for (const regel of VERBODEN_BESTANDSNAMEN) {
  const hit = alleBestanden.filter((p) => regel.test(p.split(/[/\\]/).pop() || ''))
  if (hit.length) {
    fail(`${regel.label}: ${hit.map((p) => relative(distDir, p)).join(', ')}`)
  } else {
    ok(regel.label)
  }
}

const jsFiles = verzamelBestanden(distDir, (_p, n) => n.endsWith('.js'))
if (jsFiles.length === 0) {
  fail('geen JS-bundles in live-zetten')
} else {
  ok(`${jsFiles.length} JS-bundle(s)`)
}

const cssFiles = verzamelBestanden(distDir, (_p, n) => n.endsWith('.css'))
const bundle = [...jsFiles, ...cssFiles].map((p) => leesTekst(p)).join('\n')

for (const { naald, label } of VERBODEN_IN_BUNDLE) {
  assertNietBevat(bundle, naald, label)
}

// Error report / foutgrens moet in de productiebundle zitten.
assertBevat(bundle, 'Opnieuw proberen', 'ErrorBoundary UI-tekst in bundle')
assertBevat(
  bundle,
  'Er is een technische storing',
  'veilige foutmelding (error report) in bundle',
)

// Live-bundle houdt de 2FA-route; de localhost-skip hoort niet in productie-JS.
assertBevat(bundle, '/auth/2fa', 'productiebundle houdt 2FA-route')
assertNietBevat(bundle, 'PORTAL_TWEE_FACTOR_OVERSLAAN', 'productiebundle zonder localhost-2FA-skip')
if (target === 'demo') {
  assertBevat(bundle, '2FA staat uit voor deze demo-omgeving.', 'demo-login toont 2FA-uit-melding')
}

// Capacitor: geen remote debug / cleartext.
const capPad = join(root, 'capacitor.config.ts')
if (!existsSync(capPad)) {
  fail('capacitor.config.ts ontbreekt')
} else {
  const cap = leesTekst(capPad)
  assertBevat(cap, "webDir: 'live-zetten'", 'Capacitor webDir = live-zetten')
  assertBevat(cap, 'cleartext: false', 'Capacitor cleartext uit')
  assertBevat(
    cap,
    'webContentsDebuggingEnabled: false',
    'Capacitor remote debugging uit',
  )
  assertBevat(cap, 'allowMixedContent: false', 'Capacitor mixed content uit')
  assertBevat(cap, 'CapacitorHttp', 'Capacitor native HTTP aan')
  assertNietBevat(cap, 'ibmhub', 'Capacitor gebruikt geen ibmhub-tussenstation')
}

// Vite: outDir + sourcemap/debugger-drop.
const vitePad = join(root, 'vite.config.ts')
const vite = leesTekst(vitePad)
assertBevat(vite, "outDir: 'live-zetten'", 'Vite outDir = live-zetten')
assertBevat(vite, 'sourcemap: false', 'Vite sourcemap uit')
assertBevat(vite, "drop: ['debugger']", 'Vite drop debugger')

// Dockerfile forceert keycloak (geen mock in image).
const dockerPad = join(root, 'Dockerfile')
const docker = leesTekst(dockerPad)
assertBevat(docker, 'VITE_AUTH_MODE=keycloak', 'Docker forceert keycloak-auth')
assertBevat(docker, '/app/live-zetten', 'Dockerfile kopieert live-zetten')
assertNietBevat(docker, 'COPY .env', 'Dockerfile kopieert geen .env')
assertNietBevat(docker, 'PORTAL_TWEE_FACTOR_OVERSLAAN', 'Docker zet geen 2FA-skip')

// Live Node/PHP en Vite: 2FA blijft verplicht.
assertNietBevat(vite, 'PORTAL_TWEE_FACTOR_OVERSLAAN', 'Vite-dev slaat 2FA niet over')
const apiProxyBron = leesTekst(join(root, 'server', 'apiProxy.mjs'))
assertBevat(apiProxyBron, 'tweeFactorPastBijVerzoek', 'live Node API-proxy eist 2FA-cookie')
assertNietBevat(apiProxyBron, 'PORTAL_TWEE_FACTOR_OVERSLAAN', 'Node API-proxy slaat 2FA niet over')
const authServerBron = leesTekst(join(root, 'server', 'auth-sessie-server.mjs'))
assertNietBevat(authServerBron, 'PORTAL_TWEE_FACTOR_OVERSLAAN', 'live auth-server zet geen 2FA-skip')
const phpProxyBron = leesTekst(join(root, 'public-html', 'php', 'api-proxy.php'))
assertBevat(phpProxyBron, 'pp_2fa_past_bij_bearer', 'bron PHP API-proxy eist 2FA-cookie')
assertNietBevat(phpProxyBron, 'PORTAL_TWEE_FACTOR_OVERSLAAN', 'bron PHP API-proxy slaat 2FA niet over')
const demoBron = leesTekst(join(root, 'public-html', 'php', 'demo-omgeving.php'))
assertBevat(demoBron, 'PP_DEMO_OMGEVING = false', 'bron PHP demo-vlag staat standaard uit')

// nginx security headers + S2S-proxy aanwezig in template.
const nginxTpl = join(root, 'nginx.conf.template')
if (!existsSync(nginxTpl)) {
  fail('nginx.conf.template ontbreekt')
} else {
  const ngx = leesTekst(nginxTpl)
  assertBevat(ngx, 'Content-Security-Policy', 'nginx CSP header')
  assertBevat(ngx, '__CSP_FRAME_SRC__', 'nginx CSP laat Keycloak-iframe toe')
  assertBevat(ngx, 'X-Content-Type-Options', 'nginx nosniff header')
  assertBevat(ngx, 'Referrer-Policy', 'nginx referrer-policy')
  assertBevat(ngx, 'Strict-Transport-Security', 'nginx HSTS header')
  assertBevat(ngx, 'location /crm-s2s/', 'nginx S2S naar de Node-allowlist')
  assertBevat(ngx, 'proxy_pass http://127.0.0.1:8081', 'nginx S2S blijft op loopback')
  assertNietBevat(ngx, 'X-API-KEY', 'nginx-config bevat geen API-key')
  assertNietBevat(ngx, '__CRM_API_KEY__', 'nginx-template bevat geen API-key-placeholder')
  assertBevat(ngx, 'location /api/', 'nginx same-origin CRM-proxy')
  assertNietBevat(ngx, '/crm-s2s/two-factor/code', 'nginx geen publieke 2FA-mailproxy')
  assertBevat(leesTekst(join(root, 'server', 's2sProxy.mjs')), 'isS2sPadToegestaan', 'Node S2S houdt de allowlist')
  assertBevat(leesTekst(join(root, 'server', 's2sProxy.mjs')), 'X-API-KEY', 'Node S2S zet API-key server-side')
}

// Bron: ErrorBoundary moet App wrappen + storing bij onveilige auth.
const appPad = join(root, 'src', 'App.tsx')
const app = leesTekst(appPad)
assertBevat(app, '<ErrorBoundary>', 'App mount ErrorBoundary (error report aan)')
assertBevat(app, 'isVeiligeAuthConfiguratie', 'App blokkeert onveilige auth')
assertBevat(app, 'StoringPagina', 'App toont storing bij mock-in-prod')

const ebPad = join(root, 'src', 'app', 'ErrorBoundary.tsx')
const eb = leesTekst(ebPad)
assertBevat(eb, 'componentDidCatch', 'ErrorBoundary rapporteert via componentDidCatch')
assertBevat(eb, 'logVeiligeFout', 'ErrorBoundary logt veilig (geen stack naar UI)')

// Bron: geen dangerouslySetInnerHTML / geen debug-helper.
const srcFiles = verzamelBestanden(join(root, 'src'), (_p, n) => {
  if (n.includes('.test.')) return false
  return n.endsWith('.ts') || n.endsWith('.tsx')
})
const srcMetHtml = srcFiles.filter((p) => leesTekst(p).includes('dangerouslySetInnerHTML'))
const htmlZonderFilter = srcMetHtml.filter((p) => !leesTekst(p).includes('veiligeInfokaartHtml'))
if (htmlZonderFilter.length) {
  fail(`bron gebruikt dangerouslySetInnerHTML zonder filter: ${htmlZonderFilter.map((p) => relative(root, p)).join(', ')}`)
} else {
  ok('infokaart-HTML gaat alleen door de allowlist-filter')
}

const srcMetDebugLog = srcFiles.filter((p) => {
  const t = leesTekst(p)
  return t.includes('debugAgentLog') || t.includes('127.0.0.1:7441') || t.includes('#region agent log')
})
if (srcMetDebugLog.length) {
  fail(`bron bevat debug-instrumentatie: ${srcMetDebugLog.map((p) => relative(root, p)).join(', ')}`)
} else {
  ok('bron zonder debug-instrumentatie')
}

if (existsSync(join(root, 'src', 'debugAgentLog.ts'))) {
  fail('src/debugAgentLog.ts mag niet in de repo staan voor productie')
} else {
  ok('geen debugAgentLog.ts in src')
}

// Geen VITE_ secrets-patroon in .env.example
const envEx = leesTekst(join(root, '.env.example'))
assertNietBevat(envEx, 'VITE_CRM_API_KEY', '.env.example zonder VITE_CRM_API_KEY')
assertBevat(envEx, 'CRM_API_KEY=', '.env.example documenteert server-only CRM_API_KEY')

console.log('')
if (failures.length) {
  console.error(`Smoke-build MISLUKT (${failures.length}):`)
  for (const f of failures) console.error(`  ✗ ${f}`)
  process.exit(1)
}

const groen = '\x1b[32m'
const reset = '\x1b[0m'
const klaarTekst =
  target === 'demo'
    ? 'Demo uploaden maar! :-)'
    : target === 'apache'
      ? 'Uploaden maar! :-)'
      : 'Docker maar! :-)'
console.log(`${groen}${klaarTekst}${reset}`)
process.exit(0)
