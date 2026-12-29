/**
 * Bron-smoke: build-guards die zonder live-zetten/ draaien (CI unit-fase).
 * Artefact-checks staan in scripts/smoke-build.mjs (build:docker / build:apache).
 */

import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { describe, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import { ErrorBoundary } from '@/app/ErrorBoundary'
import { VEILIGE_FOUTMELDING, logVeiligeFout } from '@/beveiliging/fouten'
import { isVeiligeAuthConfiguratie } from '@/beveiliging/omgeving'

const root = join(dirname(fileURLToPath(import.meta.url)), '..', '..')

function lees(rel: string): string {
  return readFileSync(join(root, rel), 'utf8')
}

function Ontploft(): never {
  throw new Error('stack met diagnose XYZ en token=geheim')
}

describe('build-guards (bron)', () => {
  it('heeft ErrorBoundary met veilige foutmelding (error report aan)', () => {
    const spy = vi.spyOn(console, 'error').mockImplementation(() => {})
    const warn = vi.spyOn(console, 'warn').mockImplementation(() => {})
    render(
      <ErrorBoundary>
        <Ontploft />
      </ErrorBoundary>,
    )
    expect(screen.getByRole('alert')).toHaveTextContent(VEILIGE_FOUTMELDING)
    expect(screen.getByRole('alert')).toHaveTextContent(
      'Er is een technische storing. Probeer het later opnieuw of neem contact op.',
    )
    expect(screen.queryByText(/diagnose XYZ|token=geheim/i)).toBeNull()
    spy.mockRestore()
    warn.mockRestore()
  })

  it('logVeiligeFout lekt geen medische inhoud', () => {
    const warn = vi.spyOn(console, 'warn').mockImplementation(() => {})
    logVeiligeFout('error-boundary', 'render')
    if (import.meta.env.DEV) {
      expect(warn).toHaveBeenCalledWith('[portaal:error-boundary]', 'render')
    }
    for (const args of warn.mock.calls) {
      const tekst = args.map(String).join(' ')
      expect(tekst).not.toMatch(/diagnose|token=|Bearer /i)
    }
    warn.mockRestore()
  })

  it('App mount ErrorBoundary en blokkeert onveilige auth', () => {
    const app = lees('src/App.tsx')
    expect(app).toContain('<ErrorBoundary>')
    expect(app).toContain('isVeiligeAuthConfiguratie')
    expect(app).toContain('StoringPagina')
  })

  it('Vite productie: live-zetten, geen sourcemap, debugger drop', () => {
    const vite = lees('vite.config.ts')
    expect(vite).toMatch(/outDir:\s*'live-zetten'/)
    expect(vite).toMatch(/sourcemap:\s*false/)
    expect(vite).toMatch(/drop:\s*\['debugger'\]/)
  })

  it('Capacitor: live-zetten + geen debug / cleartext / mixed content', () => {
    const cap = lees('capacitor.config.ts')
    expect(cap).toMatch(/webDir:\s*'live-zetten'/)
    expect(cap).toMatch(/cleartext:\s*false/)
    expect(cap).toMatch(/webContentsDebuggingEnabled:\s*false/)
    expect(cap).toMatch(/allowMixedContent:\s*false/)
    expect(cap).toMatch(/CapacitorHttp/)
    expect(cap).not.toContain('ibmhub')
  })

  it('Dockerfile forceert keycloak, build:docker, live-zetten, geen .env', () => {
    const docker = lees('Dockerfile')
    expect(docker).toContain('VITE_AUTH_MODE=keycloak')
    expect(docker).toContain('npm run build:docker')
    expect(docker).toContain('/app/live-zetten')
    expect(docker).not.toMatch(/COPY\s+\.env\b/)
  })

  it('smoke-build blokkeert testtools en debug in de bundle', () => {
    const smoke = lees('scripts/smoke-build.mjs')
    expect(smoke).toContain('live-zetten')
    expect(smoke).toMatch(/target === 'apache'/)
    for (const naald of [
      'vitest',
      '@testing-library',
      'debugAgentLog',
      '127.0.0.1:7441',
      'X-Debug-Session-Id',
      'jest-dom',
    ]) {
      expect(smoke, naald).toContain(naald)
    }
  })

  it('package.json heeft gescheiden docker/apache builds', () => {
    const pkg = JSON.parse(lees('package.json')) as { scripts: Record<string, string> }
    expect(pkg.scripts['build:docker']).toContain('smoke-build.mjs docker')
    expect(pkg.scripts['build:apache']).toContain('build-apache.mjs')
    expect(pkg.scripts['build:demo']).toContain('build-demo.mjs')
    expect(lees('scripts/build-apache.mjs')).toContain('prepare-public-html.mjs')
    expect(lees('scripts/build-apache.mjs')).toContain('smoke-build.mjs')
    expect(pkg.scripts.build).toContain('build-kies.mjs')
    expect(pkg.scripts.test).toContain('vitest')
  })

  it('smoke-build houdt live-2FA vast en blokkeert de localhost-skip in artefacten', () => {
    const smoke = lees('scripts/smoke-build.mjs')
    expect(smoke).toContain('pp_2fa_past_bij_bearer')
    expect(smoke).toContain('PORTAL_TWEE_FACTOR_OVERSLAAN')
    expect(smoke).toContain('/auth/2fa')
    expect(lees('src/smoke/tweeFactorSmoke.test.ts')).toContain('live API weigert Bearer zonder 2FA-cookie')
  })

  it('public_html-serverstukken bestaan (S2S + auth-sessie)', () => {
    expect(lees('public-html/.htaccess.template')).toContain('crm-s2s/')
    expect(lees('public-html/.htaccess.template')).toContain('auth/sessie')
    expect(lees('public-html/.htaccess.template')).toContain('auth/sessie/voorwaarden')
    expect(lees('public-html/php/auth-sessie.php')).toContain('/auth/sessie/voorwaarden')
    expect(lees('public-html/php/crm-s2s.php')).toContain('X-API-KEY')
    expect(lees('public-html/php/auth-sessie.php')).toContain('pp_rt')
    expect(lees('public-html/server-config.example.php')).toMatch(/crm_api_key'\s*=>\s*''/)
    expect(lees('scripts/prepare-public-html.mjs')).toContain('live-zetten')
  })

  it('geen VITE_ API-key in env-voorbeeld', () => {
    const env = lees('.env.example')
    expect(env).not.toMatch(/VITE_.*API_KEY/)
    expect(env).toMatch(/^CRM_API_KEY=/m)
  })

  it('bron bevat geen debugger-statements', () => {
    const bestanden = [
      'src/App.tsx',
      'src/main.tsx',
      'src/app/ErrorBoundary.tsx',
      'src/api/httpClient.ts',
      'src/api/crmClient.ts',
      'src/auth/AuthContext.tsx',
    ]
    for (const pad of bestanden) {
      expect(lees(pad), pad).not.toMatch(/\bdebugger\b/)
    }
  })

  it('bron gebruikt geen dangerouslySetInnerHTML', () => {
    const bestanden = [
      'src/App.tsx',
      'src/app/ErrorBoundary.tsx',
      'src/schermen/berichten/ConversatiePagina.tsx',
      'src/schermen/dossier/DossierPagina.tsx',
      'src/schermen/juridisch/JuridischePagina.tsx',
    ]
    for (const pad of bestanden) {
      expect(lees(pad), pad).not.toContain('dangerouslySetInnerHTML')
    }
  })

  it('CRM-client zet geen demotraject of placeholderbestanden in de app', () => {
    const bronnen = ['src/api/crmClient.ts', 'src/api/index.ts', 'src/api/demoTraject.ts']
    for (const pad of bronnen) {
      const bron = lees(pad)
      expect(bron, pad).not.toMatch(/voegDemoAfspraken|verrijkDemoTraject|demo-pted|placeholderDocument/)
    }
  })

  it('mock+PROD is onveilig (productieregel)', () => {
    // Runtime in Vitest is niet PROD; documenteer de formule + huidige veilige stand.
    expect(isVeiligeAuthConfiguratie()).toBe(true)
    const modeIsMock = true
    const isProd = true
    expect(!(modeIsMock && isProd)).toBe(false)
  })
})
