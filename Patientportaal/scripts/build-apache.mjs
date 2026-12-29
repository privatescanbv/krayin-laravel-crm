#!/usr/bin/env node
/**
 * Apache/public_html-build: SPA + PHP-proxies, same-origin /api (geen CRM-CORS).
 */

import { spawnSync } from 'node:child_process'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = join(dirname(fileURLToPath(import.meta.url)), '..')

function run(cmd, args, env = {}) {
  console.log(`\n> ${cmd} ${args.join(' ')}`)
  const r = spawnSync(cmd, args, {
    cwd: root,
    stdio: 'inherit',
    shell: true,
    env: { ...process.env, ...env },
  })
  if (r.status !== 0) process.exit(r.status || 1)
}

// Same-origin CRM via Apache php/api-proxy.php — Keycloak blijft absoluut.
run('npx', ['vite', 'build'], {
  VITE_CRM_API_URL: 'same-origin',
  VITE_AUTH_MODE: 'keycloak',
})
run('node', ['scripts/prepare-public-html.mjs'])
run('node', ['scripts/smoke-build.mjs', 'apache'])
