#!/bin/sh
set -eu

TEMPLATE=/etc/nginx/templates/default.conf.template
CONF=/etc/nginx/conf.d/default.conf

if [ -z "${CRM_UPSTREAM:-}" ]; then
  case "${VITE_CRM_API_URL:-}" in
    http://*|https://*) CRM_UPSTREAM="${VITE_CRM_API_URL}" ;;
    *) CRM_UPSTREAM="" ;;
  esac
fi
CRM_API_KEY="${CRM_API_KEY:-}"

# Strip trailing slash from upstream.
CRM_UPSTREAM="${CRM_UPSTREAM%/}"

if [ -z "$CRM_UPSTREAM" ]; then
  # Geen CRM: stub-locatie die 503 geeft i.p.v. kapotte proxy_pass.
  CRM_UPSTREAM="http://127.0.0.1:9"
fi

CSP_CONNECT_SRC="${CSP_CONNECT_SRC:-}"
if [ -f /tmp/csp-connect-src.txt ]; then
  CSP_CONNECT_SRC="$(cat /tmp/csp-connect-src.txt)"
fi
case " ${CSP_CONNECT_SRC} " in
  *" https://nominatim.openstreetmap.org "*) ;;
  *) CSP_CONNECT_SRC="${CSP_CONNECT_SRC} https://nominatim.openstreetmap.org" ;;
esac
CSP_CONNECT_SRC="$(echo "$CSP_CONNECT_SRC" | sed 's/^ *//;s/ *$//')"

# Veilige substitutie zonder sed-metacharacters (API-key kan | & \ bevatten).
export TEMPLATE CONF CRM_UPSTREAM CRM_API_KEY CSP_CONNECT_SRC
node <<'NODE'
const fs = require('node:fs')
const template = process.env.TEMPLATE
const conf = process.env.CONF
let tekst = fs.readFileSync(template, 'utf8')
const keycloakOrigin = (() => {
  try {
    return process.env.VITE_KEYCLOAK_URL ? new URL(process.env.VITE_KEYCLOAK_URL).origin : ''
  } catch {
    return ''
  }
})()
const vervang = {
  __CSP_CONNECT_SRC__: process.env.CSP_CONNECT_SRC || '',
  // Silent check-sso laadt Keycloak in een iframe.
  __CSP_FRAME_SRC__: keycloakOrigin || process.env.CSP_CONNECT_SRC || '',
  __CRM_UPSTREAM__: process.env.CRM_UPSTREAM || '',
}
for (const [sleutel, waarde] of Object.entries(vervang)) {
  if (/[\r\n\"'\\]/.test(waarde)) {
    console.error('Ongeldige tekens in container-configuratie')
    process.exit(1)
  }
  tekst = tekst.split(sleutel).join(waarde)
}
fs.writeFileSync(conf, tekst, { encoding: 'utf8', mode: 0o600 })
NODE

# Keycloak-URL voor userinfo/2FA komt uit de container-env.
export VITE_KEYCLOAK_URL="${VITE_KEYCLOAK_URL:-}"
export VITE_KEYCLOAK_REALM="${VITE_KEYCLOAK_REALM:-crm}"
export VITE_KEYCLOAK_CLIENT_ID="${VITE_KEYCLOAK_CLIENT_ID:-patient-portal}"
export CRM_UPSTREAM CRM_API_KEY

# httpOnly refresh-cookie, 2FA en same-origin CRM-proxy.
node /app/server/auth-sessie-server.mjs &

exec nginx -g 'daemon off;'
