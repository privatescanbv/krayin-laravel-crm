import { existsSync, readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

/**
 * Native schil om dezelfde webapp.
 * Alleen toegestane origins; geen cleartext; geen remote debugging in release.
 * Met VITE_PORTAL_URL laadt de app de portal-origin, zodat login en API
 * dezelfde host gebruiken als de webweergave.
 */

function leesPortalUrl(): string {
  const uitEnv = String(process.env.VITE_PORTAL_URL ?? '')
    .trim()
    .replace(/\/$/, '')
  if (uitEnv.startsWith('https://')) return uitEnv
  const envPad = join(dirname(fileURLToPath(import.meta.url)), '.env')
  if (!existsSync(envPad)) return ''
  const regel = readFileSync(envPad, 'utf8')
    .split(/\r?\n/)
    .find((rij) => rij.startsWith('VITE_PORTAL_URL='))
  const waarde = regel ? regel.slice('VITE_PORTAL_URL='.length).trim().replace(/\/$/, '') : ''
  return waarde.startsWith('https://') ? waarde : ''
}

const portalUrl = leesPortalUrl()
let portalHost = ''
try {
  portalHost = portalUrl ? new URL(portalUrl).hostname : ''
} catch {
  portalHost = ''
}

const config = {
  appId: 'nl.privatescan.patientportaal',
  appName: 'Mijn Portaal',
  webDir: 'live-zetten',
  server: {
    androidScheme: 'https',
    cleartext: false,
    allowNavigation: ['*.privatescan.nl', ...(portalHost ? [portalHost] : [])],
    ...(portalUrl ? { url: portalUrl } : {}),
  },
  plugins: {
    CapacitorHttp: {
      enabled: true,
    },
  },
  android: {
    allowMixedContent: false,
    /** Remote WebView-debugging mag nooit aan in store/release builds. */
    webContentsDebuggingEnabled: false,
  },
  ios: {
    limitsNavigationsToAppBoundDomains: true,
  },
}

export default config
