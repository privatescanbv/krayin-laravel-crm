#!/bin/bash
# Eric: laadt de applicatie op voor test-taken en bevestigt dat ze klaar is.
# Start de containers (docker compose up -d) en wacht daarna op een echte
# "pass" van /health/ready (Health API contract, zie config/health.php en
# .mb-foundation/skills/health-check-api) in plaats van een vaste sleep.
#
# Usage: scripts/eric_load_app_for_test.sh [base-url] [--timeout seconds] [--no-up]
#   base-url:   default http://localhost:8000 (crm-container poort uit
#               docker-compose.yml, buiten Traefik om, dus altijd binnen
#               probe_cidrs vanaf localhost — geen HEALTH_PROBE_ALLOW_PROXIED nodig)
#   --timeout:  max. aantal seconden om te wachten op health (default 180)
#   --no-up:    sla 'docker compose up -d' over; alleen de health-check
#               uitvoeren (de app moet dan al draaien)
#
# Output: "[Eric] app healthy" bij succes (exit 0), of
#         "[Eric] app failed to start: <reden>" bij falen (exit 1).
set -euo pipefail

cd "$(dirname "$0")/.."

BASE_URL="http://localhost:8000"
TIMEOUT=180
RUN_UP=1

usage() {
  cat <<'USAGE'
Eric - laadt de applicatie op voor test-taken.

Usage: scripts/eric_load_app_for_test.sh [base-url] [--timeout seconds] [--no-up]

  base-url:   default http://localhost:8000
  --timeout:  max. aantal seconden wachten op /health/ready (default 180)
  --no-up:    sla 'docker compose up -d' over, alleen health-check

Eric meldt het resultaat als:
  [Eric] app healthy
  [Eric] app failed to start: <reden>
USAGE
}

for arg in "$@"; do
  case "$arg" in
    --help|-h) usage; exit 0 ;;
    --no-up) RUN_UP=0 ;;
    --timeout=*) TIMEOUT="${arg#--timeout=}" ;;
    http://* | https://*) BASE_URL="${arg%/}" ;;
    *) echo "[Eric] onbekende optie: $arg" >&2; usage >&2; exit 2 ;;
  esac
done

if [ "$RUN_UP" -eq 1 ]; then
  echo "[Eric] containers starten (docker compose up -d)..." >&2
  docker compose up -d
fi

echo "[Eric] wachten op $BASE_URL/health/ready (max ${TIMEOUT}s)..." >&2

START_TS=$(date +%s)
LAST_CODE=""
LAST_BODY=""
while true; do
  RESPONSE="$(curl -sS --max-time 5 -w '\n%{http_code}' "$BASE_URL/health/ready" 2>&1 || true)"
  LAST_CODE="${RESPONSE##*$'\n'}"
  LAST_BODY="${RESPONSE%$'\n'*}"
  STATUS="$(printf '%s' "$LAST_BODY" | jq -r '.status // empty' 2>/dev/null || true)"

  if [ "$LAST_CODE" = "200" ] && [ "$STATUS" = "pass" ]; then
    echo "[Eric] app healthy ($BASE_URL)"
    exit 0
  fi

  NOW_TS=$(date +%s)
  if [ $((NOW_TS - START_TS)) -ge "$TIMEOUT" ]; then
    echo "[Eric] app failed to start: timeout na ${TIMEOUT}s, laatste antwoord HTTP ${LAST_CODE:-geen} - ${LAST_BODY:-geen verbinding}" >&2
    exit 1
  fi

  sleep 2
done
