/**
 * Tokenhouder in geheugen.
 *
 * Access-tokens mogen niet in localStorage/sessionStorage.
 * Refresh-tokens horen in de httpOnly-cookie — niet in dit geheugen
 * (voorkomt diefstal via XSS + /auth/sessie/vernieuw).
 */

export interface Sessietokens {
  accessToken: string
  /** Alleen mock/legacy; Keycloak-refresh leeft in httpOnly-cookie. */
  refreshToken?: string
  idToken?: string
  expiresAt?: number
  /** True wanneer een httpOnly refresh-cookie is gezet (geen token-waarde). */
  heeftRefreshCookie?: boolean
}

const houder = globalThis as typeof globalThis & { __ppSessieGeheugen?: Sessietokens | null }

function huidigeTokens(): Sessietokens | null {
  return houder.__ppSessieGeheugen ?? null
}

export function bewaarTokens(nieuwe: Sessietokens): void {
  const bestaand = huidigeTokens()
  houder.__ppSessieGeheugen = {
    ...nieuwe,
    heeftRefreshCookie: nieuwe.heeftRefreshCookie ?? bestaand?.heeftRefreshCookie,
  }
}

export function markeerRefreshCookie(aan: boolean): void {
  const tokens = huidigeTokens()
  if (!tokens) return
  houder.__ppSessieGeheugen = { ...tokens, heeftRefreshCookie: aan }
}

export function leesTokens(): Sessietokens | null {
  const tokens = huidigeTokens()
  return tokens ? { ...tokens } : null
}

export function leesAccessToken(): string | null {
  const token = huidigeTokens()?.accessToken
  return token ? token : null
}

export function leesRefreshToken(): string | null {
  return huidigeTokens()?.refreshToken ?? null
}

export function heeftRefreshCookieVlag(): boolean {
  return Boolean(huidigeTokens()?.heeftRefreshCookie)
}

export function wisTokens(): void {
  houder.__ppSessieGeheugen = null
}

export function accessTokenBijnaVerlopen(margeMs = 30_000): boolean {
  const tokens = huidigeTokens()
  if (!tokens?.accessToken) return true
  if (!tokens.expiresAt) return false
  return Date.now() >= tokens.expiresAt - margeMs
}

export function heeftGeldigeSessie(): boolean {
  const tokens = huidigeTokens()
  if (!tokens?.accessToken) return false
  if (!tokens.expiresAt || Date.now() < tokens.expiresAt) return true
  // Access verlopen: sessie blijft geldig via cookie- of geheugen-refresh.
  return Boolean(tokens.refreshToken || tokens.heeftRefreshCookie)
}
