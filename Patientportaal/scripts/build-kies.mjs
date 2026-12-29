#!/usr/bin/env node
/**
 * `npm run build` zonder target → duidelijke keuze.
 */

console.error(`
Kies een build-target:

  npm run build:docker        → live-zetten/ voor Docker/nginx (productie)
  npm run build:apache        → live-zetten/ + .htaccess/php voor public_html (test)
  npm run build:demo          → live-zetten/ demo met 2FA
  npm run build:android-apk   → android-builds/*.apk
  npm run build:android-aab   → android-builds/*.aab (Play Store)

`)
process.exit(1)
