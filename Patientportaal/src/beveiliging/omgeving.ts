/**
 * Omgevingscontroles voor het patiëntenportaal.
 *
 * Medische inhoud mag nooit zichtbaar worden wanneer de auth-stand
 * onveilig is. Mock-authenticatie is uitsluitend bedoeld voor lokale
 * ontwikkeling en wordt in een productiebuild geweigerd.
 */

export type AuthMode = 'mock' | 'keycloak'

export function leesAuthMode(): AuthMode {
  const mode = import.meta.env.VITE_AUTH_MODE
  return mode === 'keycloak' ? 'keycloak' : 'mock'
}

/** Demo-build (`npm run build:demo`): geen mailcode, wel Keycloak-login. */
export function isDemoOmgeving(): boolean {
  const vlag = String(import.meta.env.VITE_DEMO_OMGEVING ?? '')
    .trim()
    .toLowerCase()
  return vlag === '1' || vlag === 'true'
}

export function isNativeSchil(): boolean {
  if (typeof window === 'undefined') return false
  const cap = (window as Window & { Capacitor?: { isNativePlatform?: () => boolean } }).Capacitor
  return Boolean(cap?.isNativePlatform?.())
}

/** HTTPS-origin van het live portaal. Leeg als de APK de gebundelde schil gebruikt. */
export function leesPortalUrl(): string {
  const raw = String(import.meta.env.VITE_PORTAL_URL ?? '')
    .trim()
    .replace(/\/$/, '')
  if (!raw) return ''
  try {
    const url = new URL(raw)
    return url.protocol === 'https:' ? url.origin : ''
  } catch {
    return ''
  }
}

/** True als de huidige pagina op de portal-origin draait, ook binnen de Android-schil. */
export function paginaOpPortalOrigin(): boolean {
  const portal = leesPortalUrl()
  if (!portal || typeof window === 'undefined') return false
  return window.location.origin === portal
}

/**
 * Native APK zonder portal-origin logt rechtstreeks bij Keycloak in.
 * Op de portal-origin volgt de app dezelfde sessie als de webweergave.
 */
export function gebruiktDirecteKeycloak(): boolean {
  return isNativeSchil() && !paginaOpPortalOrigin()
}

/** Localhost/dev vraagt geen portal-mailcode. Demo, live web en de app blijven 2FA eisen. */
export function tweeFactorVereist(): boolean {
  if (import.meta.env.DEV) return false
  return true
}

/**
 * Retourneert true wanneer de huidige build veilig mag starten.
 * Een productiebuild met mock-auth is een blokkerende fout.
 */
export function isVeiligeAuthConfiguratie(): boolean {
  const mode = leesAuthMode()
  if (mode === 'mock' && import.meta.env.PROD) {
    return false
  }
  // Een productie-APK buiten de portal-origin zou 2FA en de proxy omzeilen.
  if (import.meta.env.PROD && isNativeSchil() && !paginaOpPortalOrigin()) {
    return false
  }
  return true
}

export function leesKeycloakConfig() {
  return {
    url: import.meta.env.VITE_KEYCLOAK_URL ?? '',
    realm: import.meta.env.VITE_KEYCLOAK_REALM ?? '',
    clientId: import.meta.env.VITE_KEYCLOAK_CLIENT_ID ?? '',
  }
}

export function leesSessieTimeoutMs(): number {
  const minuten = Number(import.meta.env.VITE_SESSION_TIMEOUT_MINUTES ?? 15)
  return Math.max(1, minuten) * 60_000
}

export function leesSessieWaarschuwingMs(): number {
  const minuten = Number(import.meta.env.VITE_SESSION_WARNING_MINUTES ?? 2)
  return Math.max(0, minuten) * 60_000
}
