/**
 * Keycloak-factory + opschonen van browser-storage.
 * Applicatietokens blijven uitsluitend in tokenOpslag (geheugen).
 */

import type Keycloak from 'keycloak-js'

/**
 * Maakt een Keycloak-instance (centraliseer constructie; tokens via tokenOpslag).
 */
export function maakKeycloakZonderWebstorage(
  KeycloakCtor: typeof Keycloak,
  config: { url: string; realm: string; clientId: string },
): Keycloak {
  return new KeycloakCtor(config)
}

/**
 * Verwijdert Keycloak-/OIDC-restanten uit webstorage na inloggen,
 * zodat tokens niet persistent in de browser achterblijven.
 */
export function wisKeycloakWebstorage(): void {
  for (const opslag of [window.localStorage, window.sessionStorage]) {
    const teVerwijderen: string[] = []
    for (let i = 0; i < opslag.length; i++) {
      const key = opslag.key(i)
      if (!key) continue
      const lower = key.toLowerCase()
      if (
        lower.includes('kc-') ||
        lower.includes('keycloak') ||
        lower.includes('oidc') ||
        lower.startsWith('kc')
      ) {
        teVerwijderen.push(key)
      }
    }
    for (const key of teVerwijderen) {
      opslag.removeItem(key)
    }
  }
}
