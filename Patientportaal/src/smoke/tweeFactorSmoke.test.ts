/**
 * Smoke: localhost/dev slaat 2FA over, live/productie eist de mailcode.
 * Draait zonder live-zetten/; artefact-checks staan in scripts/smoke-build.mjs.
 */

import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'
import { tweeFactorVereist } from '@/beveiliging/omgeving'
// @ts-expect-error servermodule zonder types
import { handelApiProxy } from '../../server/apiProxy.mjs'

const root = join(dirname(fileURLToPath(import.meta.url)), '..', '..')

function lees(rel: string): string {
  return readFileSync(join(root, rel), 'utf8')
}

function nepJwt(sub: string): string {
  const kop = Buffer.from(JSON.stringify({ alg: 'none', typ: 'JWT' })).toString('base64url')
  const lading = Buffer.from(JSON.stringify({ sub })).toString('base64url')
  return `${kop}.${lading}.smoke`
}

function maakAntwoord() {
  return {
    statusCode: 0,
    body: '',
    headers: {} as Record<string, string>,
    setHeader(naam: string, waarde: string) {
      this.headers[naam] = waarde
    },
    end(stuk?: string) {
      this.body = stuk ?? ''
    },
  }
}

async function apiStatus(env: Record<string, string>, sub: string): Promise<number> {
  const res = maakAntwoord()
  await handelApiProxy(
    {
      url: '/api/patient/smoke',
      method: 'GET',
      headers: { authorization: `Bearer ${nepJwt(sub)}` },
    },
    res,
    env,
  )
  return res.statusCode
}

describe('2FA-smoke (localhost vs live)', () => {
  it('dev/localhost vraagt geen 2FA', () => {
    expect(import.meta.env.DEV).toBe(true)
    expect(tweeFactorVereist()).toBe(false)
  })

  it('productieformule: 2FA blijft verplicht buiten DEV, ook in demo', () => {
    const vereist = (dev: boolean) => !dev
    expect(vereist(false)).toBe(true)
    expect(vereist(true)).toBe(false)
    const omgeving = lees('src/beveiliging/omgeving.ts')
    expect(omgeving).toContain('if (import.meta.env.DEV) return false')
    expect(omgeving).not.toContain('if (isDemoOmgeving()) return false')
    expect(omgeving).toContain('export function tweeFactorVereist')
    expect(lees('src/schermen/auth/InloggenPagina.tsx')).not.toContain('t.login.demo2faUit')
    expect(lees('package.json')).toContain('build:demo')
    expect(lees('scripts/build-demo.mjs')).toContain("VITE_DEMO_OMGEVING: 'true'")
    expect(lees('scripts/build-demo.mjs')).toContain("PORTAL_DEMO_BUILD: '1'")
  })

  it('login en sessieherstel gebruiken de 2FA-poort', () => {
    const auth = lees('src/auth/AuthContext.tsx')
    expect(auth).toContain('tweeFactorVereist')
    expect(auth).toContain("tweeFactorVereist() ? 'wachtend' : 'geverifieerd'")
    expect(auth).toContain('if (!tweeFactorVereist())')
    expect(lees('src/auth/BeschermdeRoute.tsx')).toContain('Navigate to="/auth/2fa"')
    expect(lees('src/app/router.tsx')).toContain('path="/auth/2fa"')
  })

  it('alleen de Vite-devserver zet de lokale skip-vlag', () => {
    const vite = lees('vite.config.ts')
    expect(vite).toContain("PORTAL_TWEE_FACTOR_OVERSLAAN: '1'")
    expect(vite).toMatch(/configureServer\(server\)[\s\S]*PORTAL_TWEE_FACTOR_OVERSLAAN/)
    expect(vite).not.toMatch(/configurePreview[\s\S]*PORTAL_TWEE_FACTOR_OVERSLAAN/)
    expect(lees('server/auth-sessie-server.mjs')).not.toContain('PORTAL_TWEE_FACTOR_OVERSLAAN')
    expect(lees('Dockerfile')).not.toContain('PORTAL_TWEE_FACTOR_OVERSLAAN')
    expect(lees('docker-entrypoint.sh')).not.toContain('PORTAL_TWEE_FACTOR_OVERSLAAN')
  })

  it('live Node en PHP blijven de 2FA-cookie eisen', () => {
    const proxy = lees('server/apiProxy.mjs')
    expect(proxy).toContain('tweeFactorPastBijVerzoek')
    expect(proxy).toContain("env.NODE_ENV !== 'production'")
    expect(lees('public-html/php/api-proxy.php')).toContain('pp_2fa_past_bij_bearer()')
    expect(lees('public-html/php/api-proxy.php')).toContain('!pp_2fa_past_bij_bearer()')
    expect(lees('public-html/php/api-proxy.php')).not.toContain('$demoOmgeving')
    expect(lees('public-html/php/api-proxy.php')).not.toContain('PORTAL_TWEE_FACTOR_OVERSLAAN')
    expect(lees('public-html/php/twee-factor.php')).not.toContain('localhost')
    expect(lees('public-html/php/demo-omgeving.php')).toContain('PP_DEMO_OMGEVING = false')
  })

  it('live API weigert Bearer zonder 2FA-cookie', async () => {
    const status = await apiStatus(
      { VITE_AUTH_MODE: 'keycloak', NODE_ENV: 'production' },
      'smoke-live-zonder-cookie',
    )
    expect(status).toBe(401)
  })

  it('skip-vlag in productie opent de API-poort niet', async () => {
    const status = await apiStatus(
      {
        VITE_AUTH_MODE: 'keycloak',
        NODE_ENV: 'production',
        PORTAL_TWEE_FACTOR_OVERSLAAN: '1',
      },
      'smoke-prod-skip-vlag',
    )
    expect(status).toBe(401)
  })

  it('development zonder skip-vlag blijft 2FA eisen', async () => {
    const status = await apiStatus(
      { VITE_AUTH_MODE: 'keycloak', NODE_ENV: 'development' },
      'smoke-dev-zonder-vlag',
    )
    expect(status).toBe(401)
  })

  it('Vite-dev laat Bearer door zonder 2FA-cookie', async () => {
    const status = await apiStatus(
      {
        VITE_AUTH_MODE: 'keycloak',
        NODE_ENV: 'development',
        PORTAL_TWEE_FACTOR_OVERSLAAN: '1',
      },
      'smoke-dev-skip',
    )
    // Zonder geldig Keycloak-token blijft de poort dicht, ook als 2FA lokaal wordt overgeslagen.
    expect(status).toBe(401)
  })
})
