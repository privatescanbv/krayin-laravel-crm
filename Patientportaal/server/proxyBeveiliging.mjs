/**
 * Gedeelde proxycontroles voor auth-sessie en CRM-verkeer.
 * Geen bodies, tokens of patiëntgegevens loggen.
 */

const LUS = new Set(['127.0.0.1', '::1', '::ffff:127.0.0.1'])

export function peerIsLokaal(req) {
  const peer = String(req.socket?.remoteAddress || '')
  return LUS.has(peer)
}

/** Vertrouw X-Forwarded-* alleen als de directe peer loopback is (nginx/Apache). */
export function clientSleutel(req) {
  if (peerIsLokaal(req)) {
    const forwarded = req.headers['x-forwarded-for']
    if (typeof forwarded === 'string' && forwarded.trim()) {
      const delen = forwarded.split(',').map((deel) => deel.trim()).filter(Boolean)
      const laatste = delen[delen.length - 1]
      if (laatste) return laatste.slice(0, 128)
    }
  }
  return req.socket?.remoteAddress || 'onbekend'
}

export function isSecureRequest(req, env = process.env) {
  if (env.FORCE_SECURE_COOKIE === '1') return true
  const host = String(req.headers.host || '')
    .trim()
    .toLowerCase()
  if (host && !host.startsWith('localhost') && !host.startsWith('127.0.0.1')) return true
  if (req.socket?.encrypted) return true
  if (peerIsLokaal(req)) {
    const proto = String(req.headers['x-forwarded-proto'] || '')
      .split(',')[0]
      .trim()
      .toLowerCase()
    if (proto === 'https') return true
    if (proto === 'http') {
      const host = String(req.headers.host || '')
      return !(host.startsWith('localhost') || host.startsWith('127.0.0.1'))
    }
  }
  return env.NODE_ENV === 'production'
}

function hostVan(req) {
  return String(req.headers.host || '')
    .trim()
    .toLowerCase()
}

function hostUitUrl(waarde) {
  try {
    return new URL(waarde).host.toLowerCase()
  } catch {
    return ''
  }
}

/**
 * Browser-POST moet van dezelfde host komen.
 * SameSite=Strict is de eerste linie; Origin/Referer vangt login-CSRF af.
 */
export function herkomstToegestaan(req) {
  const host = hostVan(req)
  if (!host) return false
  const origin = req.headers.origin
  if (typeof origin === 'string' && origin.trim()) {
    return hostUitUrl(origin.trim()) === host
  }
  const referer = req.headers.referer
  if (typeof referer === 'string' && referer.trim()) {
    return hostUitUrl(referer.trim()) === host
  }
  return false
}

export function leesBearer(req) {
  const raw = req.headers.authorization
  if (typeof raw !== 'string') return ''
  const match = raw.match(/^Bearer\s+(\S+)/i)
  return match?.[1] ?? ''
}

export function jwtSubject(token) {
  if (!token || typeof token !== 'string') return ''
  const deel = token.split('.')[1]
  if (!deel) return ''
  try {
    const json = Buffer.from(deel.replace(/-/g, '+').replace(/_/g, '/'), 'base64').toString('utf8')
    const parsed = JSON.parse(json)
    return typeof parsed.sub === 'string' ? parsed.sub : ''
  } catch {
    return ''
  }
}

const API_PAD = /^\/api\/[A-Za-z0-9/_-]+$/
const SUBJECT = /^[A-Za-z0-9._-]{1,128}$/

export function isVeiligApiPad(pad) {
  if (typeof pad !== 'string' || pad.length > 512) return false
  if (pad.includes('..') || pad.includes('\\') || pad.includes('%') || pad.includes('//')) return false
  if (pad.split('/').some((deel) => deel === '.' || deel === '..')) return false
  return API_PAD.test(pad)
}

/** Alleen eigen patiëntroutes en de eigen Keycloak-personkoppeling. */
export function isToegestaanPatientApiPad(pad, subject) {
  if (!isVeiligApiPad(pad) || typeof subject !== 'string' || !SUBJECT.test(subject)) return false
  if (subject === '.' || subject === '..') return false
  if (pad === `/api/keycloak/persons/${subject}`) return true
  const delen = pad.split('/')
  if (delen[1] !== 'api' || delen[2] !== 'patient') return false
  const id = delen[3] || ''
  if (id !== 'me' && id !== subject) return false
  if (pad === '/api/patient/forgot-password' || pad.endsWith('/forgot-password') || pad.endsWith('/password/reset')) {
    return false
  }
  return true
}

export function isVeiligeQuery(query) {
  if (!query) return true
  if (query.length > 1024) return false
  if (query.includes('..') || query.includes('\\') || query.includes('%') || /[\r\n]/.test(query)) return false
  return /^[A-Za-z0-9_\-=&.]*$/.test(query)
}

/** Server-fetch zonder redirects, zodat tokens niet naar een andere host gaan. */
export async function veiligeFetch(url, opties = {}) {
  const { timeoutMs = 15_000, ...rest } = opties
  const response = await fetch(url, {
    ...rest,
    redirect: 'manual',
    cache: 'no-store',
    signal: rest.signal || AbortSignal.timeout(timeoutMs),
  })
  if (response.status >= 300 && response.status < 400) {
    throw new Error('redirect-geweigerd')
  }
  return response
}

const TOEGESTANE_METHODEN = new Set(['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE'])

export function isToegestaneApiMethode(methode) {
  return TOEGESTANE_METHODEN.has(String(methode || '').toUpperCase())
}

const TOEGESTANE_TYPES = [
  'application/json',
  'application/pdf',
  'application/octet-stream',
  'application/zip',
  'application/vnd.',
  'text/plain',
  'text/csv',
  'image/jpeg',
  'image/png',
  'image/webp',
  'image/gif',
  'image/tiff',
  'audio/',
  'video/',
]

export function veiligContentType(raw) {
  const waarde = String(raw || '')
    .split(';')[0]
    .trim()
    .toLowerCase()
  if (!waarde) return 'application/octet-stream'
  if (waarde.includes('html') || waarde.includes('svg') || waarde.includes('javascript') || waarde.includes('xml')) {
    return ''
  }
  const ok = TOEGESTANE_TYPES.some((type) => waarde === type || waarde.startsWith(type))
  return ok ? waarde : ''
}

export function veiligVerzoekContentType(raw) {
  const waarde = String(raw || '')
    .split(';')[0]
    .trim()
    .toLowerCase()
  if (!waarde) return 'application/json'
  if (waarde === 'application/json' || waarde === 'multipart/form-data' || waarde === 'application/x-www-form-urlencoded') {
    return String(raw).split('\n')[0].trim().slice(0, 180)
  }
  return ''
}
