/**
 * Server-side idle-timeout. Cookie-Max-Age alleen is niet genoeg.
 */

const laatste = new Map()

function idleMs(env = process.env) {
  const minuten = Number(env.SESSION_TIMEOUT_MINUTES || env.VITE_SESSION_TIMEOUT_MINUTES || 15)
  return Math.max(1, Number.isFinite(minuten) ? minuten : 15) * 60_000
}

export function wisActiviteit(sub) {
  if (sub) laatste.delete(sub)
}

export function eisActiviteit(sub, env = process.env) {
  if (!sub) return false
  const nu = Date.now()
  const vorig = laatste.get(sub)
  if (typeof vorig === 'number' && nu - vorig > idleMs(env)) {
    laatste.delete(sub)
    return false
  }
  laatste.set(sub, nu)
  if (laatste.size > 5000) {
    for (const [id, tijd] of laatste) {
      if (nu - tijd > idleMs(env)) laatste.delete(id)
    }
  }
  return true
}
