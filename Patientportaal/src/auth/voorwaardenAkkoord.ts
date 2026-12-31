/**
 * AUTH-005/006: akkoord op de actuele voorwaarden-versie.
 * Bron: lokale opslag, CRM-preferences, of de portalserver per account.
 */

import { krijgCrm } from '@/api'
import { leesKeycloakSubject } from '@/api/patientId'
import { leesAccessToken } from '@/auth/tokenOpslag'
import { JURIDISCH_VERSIE } from '@/schermen/juridisch/inhoud'

type Cache = { userId: string; akkoord: boolean }
let cache: Cache | null = null

export function leesLokaalVoorwaardenAkkoord(_userId: string | null): boolean {
  return false
}

export function schrijfLokaalVoorwaardenAkkoord(_userId: string | null): void {
  /* Akkoord blijft in geheugen en op de portalserver, niet in localStorage. */
}

export function wisVoorwaardenCache(): void {
  cache = null
  serverSyncBezig = false
}

function huidigUserId(userId: string | null): string | null {
  if (userId) return userId
  try {
    return leesKeycloakSubject()
  } catch {
    return null
  }
}

let serverSyncBezig = false

async function leesServerVoorwaardenAkkoord(): Promise<boolean> {
  const token = leesAccessToken()
  if (!token) return false
  try {
    const res = await fetch('/auth/sessie/voorwaarden', {
      headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' },
      cache: 'no-store',
    })
    if (!res.ok) return false
    const data = (await res.json()) as { versie?: string | null }
    return data.versie === JURIDISCH_VERSIE
  } catch {
    return false
  }
}

async function schrijfServerVoorwaardenAkkoord(): Promise<void> {
  const token = leesAccessToken()
  if (!token || serverSyncBezig) return
  serverSyncBezig = true
  try {
    const res = await fetch('/auth/sessie/voorwaarden', {
      method: 'PUT',
      headers: {
        Authorization: `Bearer ${token}`,
        Accept: 'application/json',
        'Content-Type': 'application/json',
      },
      cache: 'no-store',
      body: JSON.stringify({ versie: JURIDISCH_VERSIE }),
    })
    if (!res.ok) serverSyncBezig = false
  } catch {
    serverSyncBezig = false
  }
}

function onthoudAkkoord(userId: string): void {
  schrijfLokaalVoorwaardenAkkoord(userId)
  cache = { userId, akkoord: true }
  void schrijfServerVoorwaardenAkkoord()
}

export async function heeftVoorwaardenAkkoord(userId: string | null): Promise<boolean> {
  const id = huidigUserId(userId)
  if (id && cache?.userId === id) return cache.akkoord
  if (leesLokaalVoorwaardenAkkoord(id)) {
    if (id) onthoudAkkoord(id)
    return true
  }
  if (!id) return false
  try {
    const prefs = await krijgCrm().haalVoorkeuren()
    if (prefs.termsAcceptedVersion === JURIDISCH_VERSIE) {
      onthoudAkkoord(id)
      return true
    }
  } catch {
    /* CRM-voorkeur kan ontbreken; serveropslag blijft de bron. */
  }
  if (await leesServerVoorwaardenAkkoord()) {
    onthoudAkkoord(id)
    return true
  }
  return false
}

export async function legVoorwaardenAkkoordVast(userId: string | null): Promise<void> {
  const id = huidigUserId(userId)
  if (!id) return
  schrijfLokaalVoorwaardenAkkoord(id)
  if (id) cache = { userId: id, akkoord: true }
  serverSyncBezig = false
  await schrijfServerVoorwaardenAkkoord()
}
