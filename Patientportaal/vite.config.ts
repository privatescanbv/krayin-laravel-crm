/// <reference types="vitest/config" />
import react from '@vitejs/plugin-react'
import { defineConfig, loadEnv, type Plugin } from 'vite'
import { VitePWA } from 'vite-plugin-pwa'
import { fileURLToPath, URL } from 'node:url'
// eslint-disable-next-line @typescript-eslint/ban-ts-comment
// @ts-expect-error JS middleware without project moduleResolution for .mjs
import { maakAuthSessieViteMiddleware } from './server/authSessieMiddleware.mjs'
// eslint-disable-next-line @typescript-eslint/ban-ts-comment
// @ts-expect-error JS middleware without project moduleResolution for .mjs
import { maakApiProxyViteMiddleware } from './server/apiProxy.mjs'
// eslint-disable-next-line @typescript-eslint/ban-ts-comment
// @ts-expect-error JS middleware without project moduleResolution for .mjs
import { maakS2sProxyViteMiddleware } from './server/s2sProxy.mjs'

const BEVEILIGINGSHEADERS = {
  'X-Content-Type-Options': 'nosniff',
  'Referrer-Policy': 'no-referrer',
  'X-Frame-Options': 'DENY',
  'Permissions-Policy': 'camera=(), microphone=(self), geolocation=(), payment=()',
  'Cross-Origin-Opener-Policy': 'same-origin',
  'Cross-Origin-Resource-Policy': 'same-origin',
  'X-Permitted-Cross-Domain-Policies': 'none',
  'Cache-Control': 'no-store',
}

/**
 * Vite-configuratie voor het patiëntenportaal.
 * De PWA-cache bevat alleen de app-schil; API-antwoorden gaan network-only
 * zodat medische inhoud niet offline bewaard blijft.
 *
 * S2S-proxy `/crm-s2s` → CRM `/api` + `X-API-KEY` uit server-env `CRM_API_KEY`
 * (nooit in VITE_* / browser-bundle).
 * Auth-sessie `/auth/sessie` → httpOnly refresh-cookie (F5-herstel).
 */
function authSessiePlugin(env: Record<string, string>): Plugin {
  return {
    name: 'auth-sessie',
    configureServer(server) {
      // Localhost-dev: geen 2FA-poort. Live Node/PHP zetten deze vlag niet.
      const lokaalEnv = { ...env, PORTAL_TWEE_FACTOR_OVERSLAAN: '1' }
      server.middlewares.use(maakAuthSessieViteMiddleware(lokaalEnv))
      server.middlewares.use(maakApiProxyViteMiddleware(lokaalEnv))
      server.middlewares.use(maakS2sProxyViteMiddleware(lokaalEnv))
    },
  }
}

export default defineConfig(({ mode }) => {
  const env = loadEnv(mode, process.cwd(), '')

  return {
    plugins: [
      react(),
      authSessiePlugin(env),
      VitePWA({
        registerType: 'autoUpdate',
        includeAssets: ['favicon.svg', 'favicon-32.png', 'icons/*.png'],
        manifest: {
          name: 'Privatescan Patiëntenportaal',
          short_name: 'Mijn Portaal',
          description: 'Patiëntenportaal voor Privatescan en Herniapoli',
          theme_color: '#033b4a',
          background_color: '#ffffff',
          display: 'standalone',
          start_url: '/',
          lang: 'nl',
          icons: [
            {
              src: '/icons/icon-192.png',
              sizes: '192x192',
              type: 'image/png',
              purpose: 'any',
            },
            {
              src: '/icons/icon-512.png',
              sizes: '512x512',
              type: 'image/png',
              purpose: 'any',
            },
            {
              src: '/icons/maskable-512.png',
              sizes: '512x512',
              type: 'image/png',
              purpose: 'maskable',
            },
          ],
        },
        workbox: {
          navigateFallback: '/index.html',
          runtimeCaching: [
            {
              // CRM-, auth- en API-verkeer nooit cachen (medische inhoud / tokens).
              urlPattern: ({ url }) =>
                url.pathname.startsWith('/api') ||
                url.pathname.startsWith('/crm-s2s') ||
                url.pathname.startsWith('/auth/sessie') ||
                url.hostname.includes('privatescan') ||
                url.hostname.includes('keycloak'),
              handler: 'NetworkOnly',
            },
          ],
        },
      }),
    ],
    resolve: {
      alias: {
        '@': fileURLToPath(new URL('./src', import.meta.url)),
      },
    },
    build: {
      // Klaar om 1-op-1 naar public_html te kopiëren.
      outDir: 'live-zetten',
      emptyOutDir: true,
      // Productie: geen sourcemaps (PII/stack lek), debugger eruit.
      sourcemap: false,
      esbuild: {
        drop: ['debugger'],
      },
    },
    server: {
      headers: BEVEILIGINGSHEADERS,
    },
    preview: {
      headers: BEVEILIGINGSHEADERS,
    },
    test: {
      environment: 'jsdom',
      setupFiles: ['./src/test/setup.ts'],
      globals: true,
    },
  }
})

