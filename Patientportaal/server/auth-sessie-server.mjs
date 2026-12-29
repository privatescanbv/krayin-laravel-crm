/**
 * Lichte same-origin auth-proxy voor Docker/nginx.
 * Luistert op 127.0.0.1:8081; nginx proxyt /auth/sessie/* hierheen.
 */

import { createServer } from 'node:http'
import { handelAuthSessie } from './authSessieMiddleware.mjs'
import { handelApiProxy } from './apiProxy.mjs'
import { handelS2sProxy } from './s2sProxy.mjs'

const poort = Number(process.env.AUTH_SESSIE_PORT || 8081)
const host = process.env.AUTH_SESSIE_HOST || '127.0.0.1'

const server = createServer(async (req, res) => {
  const afgehandeld = await handelAuthSessie(req, res, process.env)
  if (afgehandeld) return
  const s2s = await handelS2sProxy(req, res, process.env)
  if (s2s) return
  const api = await handelApiProxy(req, res, process.env)
  if (!api) {
    res.statusCode = 404
    res.end('not found')
  }
})

server.listen(poort, host, () => {
  process.stdout.write(`auth-sessie listening on ${host}:${poort}\n`)
})
