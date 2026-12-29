/** Controleert de body van forgot-password en password-reset vóór de API-key-call. */

export function s2sBodyFout(pad, bodyTekst) {
  let data
  try {
    data = bodyTekst ? JSON.parse(bodyTekst) : null
  } catch {
    return true
  }
  if (!data || typeof data !== 'object' || Array.isArray(data)) return true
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
