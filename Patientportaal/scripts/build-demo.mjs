#!/usr/bin/env node
/**
 * Demo-build voor public_html: zelfde PHP-proxies en 2FA als apache.
 * Output: live-zetten/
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

run('npx', ['vite', 'build'], {
  VITE_CRM_API_URL: 'same-origin',
  VITE_AUTH_MODE: 'keycloak',
  VITE_DEMO_OMGEVING: 'true',
})
run('node', ['scripts/prepare-public-html.mjs'], { PORTAL_DEMO_BUILD: '1' })
run('node', ['scripts/smoke-build.mjs', 'demo'])
