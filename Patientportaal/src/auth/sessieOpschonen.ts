/**
 * Ruimt caches en tokens op bij uitloggen (FO AUTH-010).
 * Medische inhoud mag niet via bfcache of service worker terugkomen.
 */

import { wisCrmClientCaches, wisGedeeldeToegang } from '@/api/crmClient'
import { wisDossierKeuze } from '@/api/dossierKeuze'

export async function wisServiceWorkerCaches(): Promise<void> {
  if (!('caches' in window)) return
  try {
    const namen = await caches.keys()
    await Promise.all(namen.map((naam) => caches.delete(naam)))
  } catch {
    /* stil falen — logout mag niet blokkeren */
  }
}

/** Wis geheugen-caches met patiëntgegevens (berichten, concepten, details). */
export function wisSessieGeheugenCaches(): void {
  try {
    wisCrmClientCaches()
    wisDossierKeuze()
    wisGedeeldeToegang()
  } catch {
    /* stil falen */
  }
}

/**
 * Blokkeert weergave vanuit de browser back-forward cache.
 */
export function activeerBfcacheBescherming(onShow: () => void): () => void {
  const handler = (event: PageTransitionEvent) => {
    if (event.persisted) {
      onShow()
    }
  }
  window.addEventListener('pageshow', handler)
  return () => window.removeEventListener('pageshow', handler)
}
