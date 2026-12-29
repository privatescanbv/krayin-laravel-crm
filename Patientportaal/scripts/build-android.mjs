#!/usr/bin/env node
/**
 * Bouwt Android APK of AAB via Capacitor + Gradle.
 * Gebruik: node scripts/build-android.mjs apk|aab
 */

import { existsSync, mkdirSync, copyFileSync, readdirSync, writeFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { spawnSync } from 'node:child_process'

const root = join(dirname(fileURLToPath(import.meta.url)), '..')
const soort = (process.argv[2] || '').toLowerCase()
if (soort !== 'apk' && soort !== 'aab') {
  console.error('Gebruik: node scripts/build-android.mjs apk|aab')
  process.exit(1)
}

function run(cmd, args, opts = {}) {
  console.log(`\n> ${cmd} ${args.join(' ')}`)
  const r = spawnSync(cmd, args, {
    cwd: opts.cwd || root,
    stdio: 'inherit',
    shell: true,
    env: { ...process.env, ...opts.env },
  })
  if (r.status !== 0) process.exit(r.status || 1)
}

function vindSdk() {
  if (process.env.ANDROID_HOME && existsSync(process.env.ANDROID_HOME)) {
    return process.env.ANDROID_HOME
  }
  if (process.env.ANDROID_SDK_ROOT && existsSync(process.env.ANDROID_SDK_ROOT)) {
    return process.env.ANDROID_SDK_ROOT
  }
  const kandidaten = [
    join(process.env.LOCALAPPDATA || '', 'Android', 'Sdk'),
    join(process.env.USERPROFILE || '', 'AppData', 'Local', 'Android', 'Sdk'),
    'C:\\Android\\Sdk',
  ]
  return kandidaten.find((p) => p && existsSync(p)) || ''
}

const sdk = vindSdk()
if (!sdk) {
  console.error(
    'Android SDK niet gevonden. Installeer Android Studio of zet ANDROID_HOME.',
  )
  process.exit(1)
}
console.log(`Android SDK: ${sdk}`)

// 1) Iconen + web build (docker-artefact: geen Apache/PHP)
run('node', ['scripts/generate-icons.mjs'])
run('npx', ['tsc', '-b'])
run('npx', ['vite', 'build'], { env: { VITE_AUTH_MODE: 'keycloak' } })
run('node', ['scripts/smoke-build.mjs', 'docker'])

const androidDir = join(root, 'android')
if (!existsSync(androidDir)) {
  run('npx', ['cap', 'add', 'android'])
}

// Native iconen (Android mipmaps + iOS AppIcon indien ios/ bestaat)
run('npx', [
  '@capacitor/assets',
  'generate',
  '--android',
  ...(existsSync(join(root, 'ios')) ? ['--ios'] : []),
  '--assetPath',
  'resources',
])
run('npx', ['cap', 'sync', 'android'])

// Capacitor zet standaard 16.7% inset. Het woordmerk zit al in de veilige zone.
const adaptiveIcon = `<?xml version="1.0" encoding="utf-8"?>
<adaptive-icon xmlns:android="http://schemas.android.com/apk/res/android">
    <background android:drawable="@mipmap/ic_launcher_background" />
    <foreground android:drawable="@mipmap/ic_launcher_foreground" />
</adaptive-icon>
`
for (const naam of ['ic_launcher.xml', 'ic_launcher_round.xml']) {
  const pad = join(androidDir, 'app', 'src', 'main', 'res', 'mipmap-anydpi-v26', naam)
  if (existsSync(pad)) writeFileSync(pad, adaptiveIcon)
}

const gradle = process.platform === 'win32' ? 'gradlew.bat' : './gradlew'
const gradlePad = join(androidDir, gradle)
if (!existsSync(gradlePad)) {
  console.error('Gradle wrapper ontbreekt in android/. Voer opnieuw uit na cap add android.')
  process.exit(1)
}

const envSdk = {
  ANDROID_HOME: sdk,
  ANDROID_SDK_ROOT: sdk,
}

function gradleRun(taken) {
  return spawnSync(gradle, [...taken, '--quiet'], {
    cwd: androidDir,
    stdio: 'inherit',
    shell: true,
    env: { ...process.env, ...envSdk },
  })
}

const uitDir = join(root, 'android-builds')
mkdirSync(uitDir, { recursive: true })

if (soort === 'apk') {
  let r = gradleRun(['assembleRelease'])
  let label = 'release'
  if (r.status !== 0) {
    console.error('assembleRelease mislukt. Er wordt geen debug-APK als release uitgeleverd.')
    process.exit(r.status || 1)
  }

  const apkDirs = [
    join(androidDir, 'app', 'build', 'outputs', 'apk', 'release'),
    join(androidDir, 'app', 'build', 'outputs', 'apk', 'debug'),
  ]
  let gevonden = null
  for (const dir of apkDirs) {
    if (!existsSync(dir)) continue
    const file = readdirSync(dir).find((f) => f.endsWith('.apk'))
    if (file) {
      gevonden = join(dir, file)
      break
    }
  }
  if (!gevonden) {
    console.error('Geen APK gevonden in android/app/build/outputs/')
    process.exit(1)
  }
  const doel = join(uitDir, `mijn-portaal-${label}.apk`)
  copyFileSync(gevonden, doel)
  console.log(`\x1b[32mAPK klaar: ${doel}\x1b[0m`)
} else {
  const r = gradleRun(['bundleRelease'])
  if (r.status !== 0) {
    console.error(
      'AAB (bundleRelease) mislukt. Zet release-signing in android/app (keystore) of bouw eerst een APK.',
    )
    process.exit(r.status || 1)
  }
  const aabDir = join(androidDir, 'app', 'build', 'outputs', 'bundle', 'release')
  const file = existsSync(aabDir)
    ? readdirSync(aabDir).find((f) => f.endsWith('.aab'))
    : null
  if (!file) {
    console.error('Geen AAB gevonden in outputs/bundle/release/')
    process.exit(1)
  }
  const doel = join(uitDir, 'mijn-portaal-release.aab')
  copyFileSync(join(aabDir, file), doel)
  console.log(`\x1b[32mAAB klaar: ${doel}\x1b[0m`)
}
