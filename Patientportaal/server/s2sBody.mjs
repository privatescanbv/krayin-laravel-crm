/** Controleert de body van forgot-password en password-reset vóór de API-key-call. */

export function s2sBodyFout(pad, bodyTekst) {
  let data
  try {
    data = bodyTekst ? JSON.parse(bodyTekst) : null
  } catch {
    return true
  }
  if (!data || typeof data !== 'object' || Array.isArray(data)) return true
  if (pad === '/share-links/code') {
    const token = typeof data.token === 'string' ? data.token.trim() : ''
    return !token || token.length > 255
  }
  if (pad === '/share-links/verify') {
    const token = typeof data.token === 'string' ? data.token.trim() : ''
    const code = typeof data.code === 'string' ? data.code.trim() : ''
    return !token || token.length > 255 || !code || code.length > 20
  }
  if (pad === '/share-links/documents' || /^\/share-links\/documents\/\d+\/(view|download)$/.test(pad)) {
    const access = typeof data.access_token === 'string' ? data.access_token.trim() : ''
    return !access || access.length > 255
  }
  const email = typeof data.email === 'string' ? data.email.trim() : ''
  if (!email || email.length > 254 || !email.includes('@')) return true
  if (pad === '/patient/forgot-password') return false
  const token = typeof data.reset_token === 'string' ? data.reset_token.trim() : ''
  const wachtwoord = typeof data.password === 'string' ? data.password : ''
  const bevestiging = typeof data.password_confirmation === 'string' ? data.password_confirmation : ''
  if (!token || token.length > 512) return true
  if (!wachtwoord || wachtwoord.length > 256 || wachtwoord !== bevestiging) return true
  return false
}
