/**
 * Bewaart het voorwaardenakkoord per Keycloak-subject.
 * Het CRM bewaart `terms_accepted_version` nog niet; zonder deze opslag
 * vraagt het portaal het akkoord opnieuw zodra lokale opslag ontbreekt.
 */

import { mkdir, readFile, rename, unlink, writeFile } from 'node:fs/promises'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const VERSIE_PATROON = /^[0-9]{4}\.[0-9]+$/
const STANDAARD_PAD = join(dirname(fileURLToPath(import.meta.url)), '.data', 'voorwaarden.json')

function opslagPad(env = process.env) {
  const gekozen = typeof env.VOORWAARDEN_STORE === 'string' ? env.VOORWAARDEN_STORE.trim() : ''
  return gekozen || STANDAARD_PAD
}

export function isGeldigeVoorwaardenVersie(versie) {
  return typeof versie === 'string' && VERSIE_PATROON.test(versie)
}

async function leesAlles(env) {
  try {
    const raw = await readFile(opslagPad(env), 'utf8')
    const data = JSON.parse(raw)
    if (!data || typeof data !== 'object' || !data.users || typeof data.users !== 'object') {
      return { users: {} }
    }
    return { users: data.users }
  } catch {
    return { users: {} }
  }
}

export async function leesVoorwaardenVersie(userId, env = process.env) {
  if (!userId) return null
  const data = await leesAlles(env)
  const versie = data.users[userId]
  return isGeldigeVoorwaardenVersie(versie) ? versie : null
}

export async function schrijfVoorwaardenVersie(userId, versie, env = process.env) {
  if (!userId || !isGeldigeVoorwaardenVersie(versie)) {
    throw new Error('ongeldig-voorwaarden-akkoord')
  }
  const pad = opslagPad(env)
  await mkdir(dirname(pad), { recursive: true })
  const data = await leesAlles(env)
  data.users[userId] = versie
  const tijdelijk = `${pad}.${process.pid}.tmp`
  await writeFile(tijdelijk, JSON.stringify(data), 'utf8')
  try {
    await rename(tijdelijk, pad)
  } catch {
    // Windows kan een bestaand doelbestand niet overschrijven via rename.
    await writeFile(pad, JSON.stringify(data), 'utf8')
    await unlink(tijdelijk).catch(() => undefined)
  }
}
