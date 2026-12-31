/**
 * Allowlist voor unauthenticated S2S-calls (API-key alleen op deze paden).
 * Pad is zonder `/crm-s2s`-prefix en zonder querystring.
 */

const ALLOWED = [
  { method: 'POST', pattern: /^\/patient\/forgot-password$/ },
  { method: 'POST', pattern: /^\/patient\/[A-Za-z0-9._-]+\/password\/reset$/ },
  { method: 'POST', pattern: /^\/patient\/password\/reset$/ },
  { method: 'POST', pattern: /^\/share-links\/code$/ },
  { method: 'POST', pattern: /^\/share-links\/verify$/ },
  { method: 'POST', pattern: /^\/share-links\/documents$/ },
  { method: 'POST', pattern: /^\/share-links\/documents\/\d+\/(view|download)$/ },
]

/**
 * @param {string} method
 * @param {string} padBijv `/patient/forgot-password`
 */
export function isS2sPadToegestaan(method, pad) {
  const methode = (method || 'GET').toUpperCase()
  let padSchoon = pad.startsWith('/') ? pad : `/${pad}`
  if (padSchoon.includes('%') || padSchoon.includes('\\') || padSchoon.includes('..') || padSchoon.includes('//')) {
    return false
  }
  if (padSchoon.split('/').some((deel) => deel === '.' || deel === '..')) {
    return false
  }
  // Strip optionele /api-prefix als die nog in het pad zit.
  if (padSchoon.startsWith('/api/')) padSchoon = padSchoon.slice(4)
  return ALLOWED.some((regel) => regel.method === methode && regel.pattern.test(padSchoon))
}
