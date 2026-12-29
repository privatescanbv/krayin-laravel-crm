# Privatescan / Herniapoli Patiëntenportaal

React / TypeScript / Vite-presentatielaag voor het patiëntenportaal. Het CRM blijft de bron van waarheid; deze app schrijft of wijzigt niets in `CODE-CRM/privateforms-main`. Ophalen en inzenden gebeurt uitsluitend via de CRM-API (fase 7), tot die tijd via een ontwikkel-mock.

## Starten

```bash
cd portal              # of vanuit de repo-root (scripts worden doorgestuurd)
cp .env.example .env   # indien nodig
npm install            # altijd in portal/ (dependencies)
npm run dev            # http://localhost:5173 — VITE_AUTH_MODE=mock
npm test
npm run build:docker        # → portal/live-zetten/ voor Docker/nginx + smoke
npm run build:apache        # → portal/live-zetten/ + .htaccess/php voor public_html + smoke
npm run build:demo          # → portal/live-zetten/ demo zonder 2FA + loginmelding
npm run build:android-apk   # → portal/android-builds/*.apk (Capacitor)
npm run build:android-aab   # → portal/android-builds/*.aab (Play Store)
npm run icons               # hergenereer PWA/Android/iOS-iconen
npm run smoke:docker        # artefact-guards herdraaien (docker)
npm run smoke:apache        # artefact-guards herdraaien (apache)
npm run smoke:demo          # artefact-guards herdraaien (demo)
npm run test:ci             # vitest + web builds
```

`npm run build` zonder target toont alleen de keuze.

### public_html (testfase)

```bash
npm run build:apache
```

Vult `live-zetten/` met de SPA **plus** `.htaccess`, `php/` (S2S + httpOnly-sessie) en `server-config.example.php`.

1. Kopieer de **inhoud** van `live-zetten/` 1-op-1 naar `public_html`
2. Secrets: lokaal `portal/server-config.php` (gitignore) wordt bij `build:apache` naar `live-zetten/` gekopieerd. Zonder dat bestand: op de server `server-config.example.php` → `server-config.php` invullen
3. Apache: `mod_rewrite` + `mod_headers` aan; PHP met cURL
4. HTTPS aanbevolen (Secure-cookie)

`server-config.php` is geblokkeerd via `.htaccess` en staat **niet** in git.

### Docker (productie)

```bash
npm run build:docker   # optioneel lokaal
docker compose up --build
# http://localhost:8080
```

De Docker-image draait `build:docker` en forceert `VITE_AUTH_MODE=keycloak`. Zonder geldige Keycloak-configuratie toont de app de storingspagina (geen mock-data in productie).

### Capacitor (Android APK / AAB)

Vereist Android SDK (Android Studio) en Java. Iconen komen uit `resources/icon.svg` (`npm run icons`).

```bash
npm run build:android-apk   # output: android-builds/mijn-portaal-*.apk
npm run build:android-aab   # output: android-builds/mijn-portaal-release.aab (release-signing nodig)
```

Eerste run voegt `android/` toe via Capacitor. Voor Play Store: release-keystore in `android/app`.
iOS: `npx cap add ios` op macOS, daarna `npm run cap:assets` + Xcode.

## Omgevingsvariabelen

| Variabele | Betekenis |
|-----------|-----------|
| `VITE_AUTH_MODE` | `mock` (alleen development) of `keycloak` |
| `VITE_KEYCLOAK_URL` | Keycloak-basis-URL |
| `VITE_KEYCLOAK_REALM` | Realm |
| `VITE_KEYCLOAK_CLIENT_ID` | Public client-id (geen secret) |
| `VITE_CRM_API_URL` | Alleen server-side upstream voor de portalproxy. De browser roept het CRM niet rechtstreeks aan. |
| `VITE_SESSION_TIMEOUT_MINUTES` | Inactiviteitstime-out |

Er hoort **geen** CRM-API-sleutel in `VITE_`-variabelen.

## Architectuur

- `src/ontwerp` — schil, tokens, statussen
- `src/auth` — Keycloak PKCE, geheugen-tokens, 2FA-poort, sessie-timeout
- `src/api` — poorten + CRM-client via same-origin proxy
- `src/beveiliging` — productiecheck, opslagbewaking, foutredactie
- `src/schermen` — FO-schermen

## Security (kort dreigingsmodel)

| Dreiging | Maatregel |
|----------|-----------|
| XSS steelt sessie | Tokens alleen in geheugen; CSP zonder inline scripts; geen `dangerouslySetInnerHTML` |
| Gedeeld apparaat | Sessie-timeout; logout wist tokens + SW-caches; bfcache-bescherming |
| Object-id in URL | 403 en 404 tonen hetzelfde “geen toegang”-scherm |
| Mock aan in productie | Build weigert mock-auth en toont storing |
| Medische data in logs/cache | Geen body-logging; PWA network-only voor API; localStorage alleen a11y/cookies |

## Fasering

1. Fundament (schil, auth, Docker, PWA) — gedaan
2. Kernschermen — gedaan
3. Vragenlijsten — gedaan
4. Machtigingen / activatie — gedaan
5. Delen / adresboek / externe link — gedaan
6. MRI-viewer-poort — gedaan (leverancier open B-09)
7. CRM-API — gekoppeld via `src/api/crmClient.ts`

Open FO-besluiten B-01 t/m B-10 worden niet stilzwijgend ingevuld. Afspraak wijzigen/annuleren en online betalen vallen buiten de MVP.
