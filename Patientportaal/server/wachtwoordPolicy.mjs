/**
 * Leest de Keycloak-wachtwoordpolicy server-side.
 * Geeft alleen de regels terug, nooit admin-gegevens.
 */

import { veiligeFetch } from './proxyBeveiliging.mjs'

const cache = { tot: 0, waarde: null }

function veiligeBasis(env) {
  const ruw = String(env.VITE_KEYCLOAK_URL || env.KEYCLOAK_URL || '').replace(/\/$/, '')
  try {
    const url = new URL(ruw)
    if (url.protocol === 'https:') return ruw
  } catch {
    return ''
  }
  return ''
}

export function parsePasswordPolicy(policy) {
  const tekst = String(policy || '')
  const regels = []
  const uit = {
    beschikbaar: Boolean(tekst.trim()),
    minLengte: null,
    minHoofdletters: null,
    minKleineLetters: null,
    minCijfers: null,
    minSpecialeTekens: null,
    nietGebruikersnaam: false,
    nietEmail: false,
    regels,
  }
  const lengte = tekst.match(/length\((\d+)\)/)
  if (lengte) {
    uit.minLengte = Number(lengte[1])
    regels.push(`Minimaal ${uit.minLengte} tekens`)
  }
  const hoofd = tekst.match(/upperCase\((\d+)\)/)
  if (hoofd) {
    uit.minHoofdletters = Number(hoofd[1])
    regels.push(`Minimaal ${uit.minHoofdletters} hoofdletter${uit.minHoofdletters === 1 ? '' : 's'}`)
  }
  const klein = tekst.match(/lowerCase\((\d+)\)/)
  if (klein) {
    uit.minKleineLetters = Number(klein[1])
    regels.push(`Minimaal ${uit.minKleineLetters} kleine letter${uit.minKleineLetters === 1 ? '' : 's'}`)
  }
  const cijfer = tekst.match(/digits\((\d+)\)/)
  if (cijfer) {
    uit.minCijfers = Number(cijfer[1])
    regels.push(`Minimaal ${uit.minCijfers} cijfer${uit.minCijfers === 1 ? '' : 's'}`)
  }
  const speciaal = tekst.match(/specialChars\((\d+)\)/)
  if (speciaal) {
    uit.minSpecialeTekens = Number(speciaal[1])
    regels.push(`Minimaal ${uit.minSpecialeTekens} specia${uit.minSpecialeTekens === 1 ? 'al teken' : 'le tekens'}`)
  }
  if (/\bnotUsername\b/.test(tekst)) {
    uit.nietGebruikersnaam = true
    regels.push('Niet gelijk aan de gebruikersnaam')
  }
  if (/\bnotEmail\b/.test(tekst)) {
    uit.nietEmail = true
    regels.push('Niet gelijk aan het e-mailadres')
  }
  return uit
}

export async function leesWachtwoordPolicy(env) {
  if (cache.waarde && Date.now() < cache.tot) return cache.waarde
  const basis = veiligeBasis(env)
  const realm = String(env.VITE_KEYCLOAK_REALM || env.KEYCLOAK_REALM || 'crm')
  const admin = String(env.KEYCLOAK_ADMIN || '')
  const wachtwoord = String(env.KEYCLOAK_ADMIN_PASSWORD || '')
  if (!basis || !admin || !wachtwoord || !/^[A-Za-z0-9._-]{1,64}$/.test(realm)) {
    return { beschikbaar: false, regels: [] }
  }

  const tokenRes = await veiligeFetch(`${basis}/realms/master/protocol/openid-connect/token`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: new URLSearchParams({
      grant_type: 'password',
      client_id: 'admin-cli',
      username: admin,
      password: wachtwoord,
    }),
    timeoutMs: 10_000,
  })
  const tokenJson = await tokenRes.json().catch(() => ({}))
  if (!tokenRes.ok || !tokenJson.access_token) {
    return { beschikbaar: false, regels: [] }
  }

  const realmRes = await veiligeFetch(`${basis}/admin/realms/${encodeURIComponent(realm)}`, {
    headers: { Authorization: `Bearer ${tokenJson.access_token}` },
    timeoutMs: 10_000,
  })
  const realmJson = await realmRes.json().catch(() => ({}))
  if (!realmRes.ok) return { beschikbaar: false, regels: [] }

  const waarde = parsePasswordPolicy(realmJson.passwordPolicy || '')
  if (!waarde.beschikbaar) {
    waarde.beschikbaar = true
    waarde.regels = ['Keycloak heeft geen extra wachtwoordeisen ingesteld']
  }
  cache.waarde = waarde
  cache.tot = Date.now() + 5 * 60_000
  return waarde
}
