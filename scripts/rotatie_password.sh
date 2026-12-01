#!/usr/bin/env bash
# Rotatie van secrets in .env (en waar nodig in MySQL / Keycloak).
# VERGEET NIET
# - Websites gebruiken api key om leads in te schieten. Daar is nu een api_key_2 voor aangemaakt, dus zou goed moeten gaan zonder deze aan te passen
# - Metabase db connectie opnieuw het nieuwe wachtwoord met de handzetten.
#
# HANDLEIDING
#   1. Ga naar de map met de .env van de stack (acc/prod: waar docker-compose staat):
#        cd /pad/naar/stack
#   2. Draai het script, voor de gewone secrets of voor specifieke keys:
#        /pad/naar/rotatie_password.sh                  (alles behalve de APP_KEY's)
#        /pad/naar/rotatie_password.sh API_KEY_1
#        /pad/naar/rotatie_password.sh CRM_APP_KEY      (APP_KEY's alleen als je ze noemt)
#      Er wordt eerst een backup gemaakt: .env.bak.<timestamp> (bij FORMS_APP_KEY ook .env.forms.bak.<timestamp>)
#
#   APP_KEY's: bewaren in Keeper, record 'CRM STACK APP_KEY', velden CRM en forms (per omgeving).
#   Alleen controleren of Keeper klopt met de server (wijzigt niets):
#        /pad/naar/rotatie_password.sh --controle-keeper CRM_APP_KEY
#        /pad/naar/rotatie_password.sh --controle-keeper FORMS_APP_KEY
#   3. Recreate direct de containers die .env lezen (restart is niet genoeg):
#        docker compose -f docker-compose-<acc|prod>.yml up -d crm forms clinic-portal
#   4. Werk externe afnemers bij (zie meldingen aan het eind van het script).
#   5. Controleer de site en verwijder daarna de .env.bak.* (bevat oude secrets).
#
#   Vereist: openssl; voor DB- en Keycloak-keys een draaiende container "crm" (andere naam: CRM_CONTAINER=...).
#   Andere .env: ENV_FILE=/pad/.env
#   forms heeft een eigen env-bestand (.env.forms, naast de .env); ander pad: FORMS_ENV_FILE=/pad/.env.forms
#
# KEYS
#   DB_PASSWORD, DB_ANALYTICS_PASSWORD     MySQL-wachtwoord van de user + .env
#   API_KEY_1                              CRM API key; forms krijgt hem als CRM_API_KEY
#   FORMS_API_KEY                          forms API key; CRM gebruikt hem, forms krijgt hem als API_KEY_1
#   PATIENT_PORTAL_KEYCLOAK_CLIENT_SECRET  door Keycloak geregenereerd (client patient-app) + .env;
#                                          forms krijgt hem als KEYCLOAK_CLIENT_SECRET
#   CRM_KEYCLOAK_CLIENT_SECRET             door Keycloak geregenereerd (client crm-app) + .env; SSO-login CRM
#   CRM_APP_KEY                            Laravel APP_KEY van de CRM (.env). Versleutelt BSN, portaalwachtwoorden,
#                                          formulierantwoorden en AI-uitvoer.
#   FORMS_APP_KEY                          Laravel APP_KEY van forms; staat als APP_KEY in .env.forms
#                                          (FORMS_ENV_FILE). Versleutelt de medische antwoorden en bestanden.
#   Voor beide APP_KEY's geldt: zonder de sleutel zijn de gegevens onherstelbaar. Het script wijzigt alleen
#   als de huidige sleutel uit Keeper klopt en de nieuwe uit Keeper is teruggeplakt. De oude sleutel gaat
#   naar APP_PREVIOUS_KEYS en mag daar pas uit na het opnieuw versleutelen (crm:encrypt-data /
#   forms:encrypt-data --reencrypt) met 0 bij "Alleen oude sleutel".
set -euo pipefail

ENV_FILE="${ENV_FILE:-.env}"
FORMS_ENV_FILE="${FORMS_ENV_FILE:-.env.forms}"
CRM_CONTAINER="${CRM_CONTAINER:-crm}"
KEEPER_RECORD="CRM STACK APP_KEY"
# APP_KEY's staan bewust niet in de standaardronde.
DEFAULT_KEYS=(DB_PASSWORD DB_ANALYTICS_PASSWORD API_KEY_1 FORMS_API_KEY PATIENT_PORTAL_KEYCLOAK_CLIENT_SECRET CRM_KEYCLOAK_CLIENT_SECRET)
ALL_KEYS=("${DEFAULT_KEYS[@]}" CRM_APP_KEY FORMS_APP_KEY)

CHECK_ONLY=""
if [ "${1:-}" = "--controle-keeper" ]; then
    CHECK_ONLY=1
    shift
    [ $# -gt 0 ] || { echo "Geef CRM_APP_KEY en/of FORMS_APP_KEY op na --controle-keeper" >&2; exit 1; }
fi

if [ $# -gt 0 ]; then KEYS=("$@"); else KEYS=("${DEFAULT_KEYS[@]}"); fi

[ -f "$ENV_FILE" ] || { echo "Geen $ENV_FILE in $(pwd)" >&2; exit 1; }
if [[ " ${KEYS[*]} " == *" FORMS_APP_KEY "* ]]; then
    [ -f "$FORMS_ENV_FILE" ] || { echo "Geen $FORMS_ENV_FILE in $(pwd) (nodig voor FORMS_APP_KEY)" >&2; exit 1; }
fi

env_get() { # value of KEY in .env, CR and surrounding quotes stripped
    grep -E "^$1=" "$ENV_FILE" | tail -n1 | cut -d= -f2- | tr -d '\r' | sed -E 's/^"(.*)"$/\1/; s/^'\''(.*)'\''$/\1/'
}

env_set() { # replace KEY=..., or append it when missing
    local tmp
    tmp="$(mktemp "${ENV_FILE}.XXXX")"
    awk -v k="$1" -v v="$2" 'BEGIN{FS=OFS="="} $1==k{print k"="v; done=1; next} {print} END{if(!done) print k"="v}' "$ENV_FILE" > "$tmp"
    cat "$tmp" > "$ENV_FILE" # keep owner/permissions of the original
    rm -f "$tmp"
    if [ "$(env_get "$1")" != "$2" ]; then
        # APP_KEY's nooit in een foutmelding zetten; die staan al in Keeper.
        if [[ "$1" == APP_* ]]; then echo "LET OP: $ENV_FILE niet bijgewerkt ($1)." >&2; else echo "LET OP: $ENV_FILE niet bijgewerkt. Nieuw $1: $2" >&2; fi
        exit 1
    fi
}

generate() {
    local value
    value="$(openssl rand -base64 48 | tr -dc 'A-Za-z0-9' | head -c "$1")"
    [ "${#value}" -eq "$1" ] || { echo "Genereren mislukt" >&2; exit 1; }
    echo "$value"
}

# ALTER USER runs inside the crm container as the account itself (CURRENT_USER()),
# so it hits exactly the user@host account the app uses; no root credentials needed.
rotate_db_password() {
    local key="$1" user_key="$2" user old new
    user="$(env_get "$user_key")"
    old="$(env_get "$key")"
    new="$(generate 32)"
    [ -n "$user" ] && [ -n "$old" ] || { echo "$key of $user_key ontbreekt in $ENV_FILE" >&2; exit 1; }

    echo "→ $key ($user)"

    # Passwords go via env vars, not argv, so they don't show up in `ps`.
    docker exec -i -e H="$(env_get DB_HOST)" -e P="$(env_get DB_PORT)" -e U="$user" -e OLD="$old" -e NEW="$new" "$CRM_CONTAINER" php -r '
        $dsn = "mysql:host=".getenv("H").";port=".getenv("P");
        $pdo = new PDO($dsn, getenv("U"), getenv("OLD"), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec("ALTER USER CURRENT_USER() IDENTIFIED BY ".$pdo->quote(getenv("NEW")));
        new PDO($dsn, getenv("U"), getenv("NEW"));
    ' || { echo "MySQL wijzigen mislukt voor $key; $ENV_FILE niet aangepast." >&2; exit 1; }

    env_set "$key" "$new"
    echo "  ok: MySQL en $ENV_FILE bijgewerkt, inloggen met nieuw wachtwoord getest"
}

rotate_env_value() {
    echo "→ $1"
    env_set "$1" "$2"
    echo "  ok: $ENV_FILE bijgewerkt"
}

app_key_file() { if [ "$1" = CRM_APP_KEY ]; then echo "$ENV_FILE"; else echo "$FORMS_ENV_FILE"; fi; }
keeper_field() { if [ "$1" = CRM_APP_KEY ]; then echo "CRM"; else echo "forms"; fi; }

app_key_get() { # app_key_get <CRM_APP_KEY|FORMS_APP_KEY> <variabele in het env-bestand>
    local file
    file="$(app_key_file "$1")" # eerst bepalen: hierna overschrijft de local ENV_FILE
    local ENV_FILE="$file"
    env_get "$2" || true
}

# Invoer verschijnt niet op het scherm.
ask_secret() {
    local value=""
    printf '%s: ' "$1" >&2
    IFS= read -rs value || true
    echo >&2
    printf '%s' "$value" | tr -d '[:space:]'
}

check_current_key_in_keeper() {
    local key="$1" current pasted
    current="$(app_key_get "$key" APP_KEY)"
    [ -n "$current" ] || { echo "Geen APP_KEY in $(app_key_file "$key"); niets gewijzigd." >&2; exit 1; }
    pasted="$(ask_secret "Plak de HUIDIGE sleutel uit Keeper, record '$KEEPER_RECORD', veld '$(keeper_field "$key")'")"
    if [ -z "$pasted" ] || [ "$pasted" != "$current" ]; then
        echo "Keeper ('$KEEPER_RECORD', veld '$(keeper_field "$key")') komt NIET overeen met APP_KEY in $(app_key_file "$key"). Niets gewijzigd." >&2
        exit 1
    fi
    echo "  ok: Keeper klopt voor $key" >&2
}

# Alle vragen voor de APP_KEY's komen voor de eerste wijziging: afbreken laat alles ongemoeid.
CRM_NEW_APP_KEY=""
FORMS_NEW_APP_KEY=""
prepare_app_key() {
    local key="$1" field new pasted
    field="$(keeper_field "$key")"
    echo "→ voorbereiding $key (Keeper '$KEEPER_RECORD', veld '$field')" >&2

    if [ -n "$(app_key_get "$key" APP_PREVIOUS_KEYS)" ]; then
        echo "APP_PREVIOUS_KEYS in $(app_key_file "$key") is nog gevuld: rond eerst de vorige rotatie af. Niets gewijzigd." >&2
        exit 1
    fi

    check_current_key_in_keeper "$key"

    new="base64:$(openssl rand -base64 32)"
    cat >&2 <<EOF

Nieuwe sleutel (wordt eenmalig getoond):

    $new

Sla hem NU op in Keeper onder '$KEEPER_RECORD':
  - zet de huidige waarde van veld '$field' in veld '$field (oud)'; bewaar die tot het omzetten klaar is;
  - zet de nieuwe sleutel in veld '$field' en sla het record op.

EOF
    pasted="$(ask_secret "Kopieer de nieuwe sleutel terug uit Keeper ('$KEEPER_RECORD', veld '$field') en plak hem hier")"
    if [ -z "$pasted" ] || [ "$pasted" != "$new" ]; then
        echo "De teruggeplakte sleutel komt niet overeen. Niets gewijzigd; zet in Keeper de oude sleutel terug in veld '$field'." >&2
        exit 1
    fi

    if [ "$key" = CRM_APP_KEY ]; then CRM_NEW_APP_KEY="$new"; else FORMS_NEW_APP_KEY="$new"; fi
}

# De oude sleutel moet bewaard blijven: de app heeft hem nodig om bestaande gegevens te lezen.
# env_get/env_set gebruiken ENV_FILE; die is hier tijdelijk het bestand van deze app.
rotate_app_key() {
    local key="$1" new="$2" file old
    file="$(app_key_file "$key")"
    local ENV_FILE="$file"
    if [ "$key" = FORMS_APP_KEY ]; then
        backup_file "$file"
    fi
    echo "→ $key (APP_KEY in $file)"
    old="$(env_get APP_KEY)"
    env_set APP_PREVIOUS_KEYS "$old"
    env_set APP_KEY "$new"
    echo "  ok: $file bijgewerkt"
}

backup_file() { # backup met alleen leesrechten voor de eigenaar: bevat secrets
    local target
    target="$1.bak.$(date +%Y%m%d%H%M%S)"
    cp -p "$1" "$target"
    chmod 600 "$target"
    echo "Backup: $target"
}

# Keycloak is the source of truth: let it regenerate the secret, then copy it into .env.
rotate_keycloak_secret() {
    local key="$1" client_id="$2" new
    echo "→ $key ($client_id)"

    new="$(docker exec -i -e CLIENT_ID="$client_id" "$CRM_CONTAINER" php artisan tinker --execute='
        $kc = app(App\Services\Keycloak\KeycloakService::class);
        $token = $kc->getAdminToken();
        $client = $token ? $kc->getClientById(getenv("CLIENT_ID"), $kc->getRealm(), $token) : null;
        $value = $client ? Illuminate\Support\Facades\Http::withToken($token)
            ->post($kc->getInternalBaseUrl()."/admin/realms/".$kc->getRealm()."/clients/".$client["id"]."/client-secret")
            ->json("value") : null;
        echo "NEW_SECRET=", $value, PHP_EOL;
    ' 2>/dev/null | sed -n 's/^NEW_SECRET=//p')"

    [ -n "$new" ] || { echo "Keycloak secret regenereren mislukt voor $client_id; $ENV_FILE niet aangepast." >&2; exit 1; }

    env_set "$key" "$new"
    echo "  ok: secret in Keycloak geregenereerd en in $ENV_FILE gezet"
}

for key in "${KEYS[@]}"; do
    [[ " ${ALL_KEYS[*]} " == *" $key "* ]] || { echo "Onbekende key: $key (ondersteund: ${ALL_KEYS[*]})" >&2; exit 1; }
done

if [ -n "$CHECK_ONLY" ]; then
    for key in "${KEYS[@]}"; do
        case "$key" in
            CRM_APP_KEY | FORMS_APP_KEY) check_current_key_in_keeper "$key" ;;
            *) echo "--controle-keeper kent alleen CRM_APP_KEY en FORMS_APP_KEY, niet: $key" >&2; exit 1 ;;
        esac
    done
    exit 0
fi

rotated() { [[ " ${KEYS[*]} " == *" $1 "* ]]; }

for key in CRM_APP_KEY FORMS_APP_KEY; do
    if rotated "$key"; then prepare_app_key "$key"; fi
done

backup_file "$ENV_FILE"

# APP_KEY's eerst: ze staan al in Keeper, dus een latere fout mag ze niet tegenhouden.
if rotated CRM_APP_KEY; then rotate_app_key CRM_APP_KEY "$CRM_NEW_APP_KEY"; fi
if rotated FORMS_APP_KEY; then rotate_app_key FORMS_APP_KEY "$FORMS_NEW_APP_KEY"; fi

for key in "${KEYS[@]}"; do
    case "$key" in
        DB_PASSWORD) rotate_db_password "$key" DB_USERNAME ;;
        DB_ANALYTICS_PASSWORD) rotate_db_password "$key" DB_ANALYTICS_USERNAME ;;
        API_KEY_1 | FORMS_API_KEY) rotate_env_value "$key" "$(generate 40)" ;;
        PATIENT_PORTAL_KEYCLOAK_CLIENT_SECRET) rotate_keycloak_secret "$key" patient-app ;;
        CRM_KEYCLOAK_CLIENT_SECRET) rotate_keycloak_secret "$key" crm-app ;;
    esac
done

echo
echo "Klaar. Recreate nu direct de containers die .env lezen (restart is niet genoeg):"
echo "  docker compose -f docker-compose-<acc|prod>.yml up -d crm forms clinic-portal"
if rotated DB_PASSWORD || rotated DB_ANALYTICS_PASSWORD; then
    echo "- DB: bestaande verbindingen blijven werken tot de recreate; nieuwe hebben het nieuwe wachtwoord nodig."
    echo "  Gebruikt Metabase de analytics-user? Werk het wachtwoord bij in Metabase > Admin > Databases."
fi
if rotated API_KEY_1; then
    echo "- API_KEY_1: werk externe aanroepers van de CRM API bij (forms gaat automatisch via CRM_API_KEY)."
fi
if rotated FORMS_API_KEY; then
    echo "- FORMS_API_KEY: werk externe aanroepers van de forms API bij (CRM gaat automatisch)."
fi
if rotated PATIENT_PORTAL_KEYCLOAK_CLIENT_SECRET; then
    echo "- Keycloak: het oude secret werkt al niet meer; patiëntportaal-login faalt tot forms is gerecreate."
fi
if rotated CRM_KEYCLOAK_CLIENT_SECRET; then
    echo "- Keycloak: het oude CRM-secret werkt al niet meer; SSO-login op de CRM faalt tot crm is gerecreate."
fi
app_key_instructions() { # app_key_instructions <key> <container> <omzetcommando>
    local field
    field="$(keeper_field "$1")"
    cat <<EOF
- $1: de oude sleutel staat nu in APP_PREVIOUS_KEYS in $(app_key_file "$1"). Zonder die sleutel zijn
  bestaande gegevens onleesbaar. Volg deze volgorde:
    1. recreate de container (zie hierboven)
    2. docker exec -u www-data -w /usr/share/nginx/html $2 php artisan $3 --reencrypt --force
    3. docker exec -u www-data -w /usr/share/nginx/html $2 php artisan $3 --dry-run
       "Alleen oude sleutel" en "Mislukt" moeten 0 zijn. Zo niet: stop hier en laat APP_PREVIOUS_KEYS staan.
    4. maak APP_PREVIOUS_KEYS leeg in $(app_key_file "$1") en recreate de container opnieuw
    5. Keeper '$KEEPER_RECORD': controleer met --controle-keeper $1, daarna mag veld '$field (oud)' weg
    6. verwijder $(app_key_file "$1").bak.* (bevat de oude sleutel)
EOF
}

if rotated CRM_APP_KEY; then app_key_instructions CRM_APP_KEY "$CRM_CONTAINER" crm:encrypt-data; fi
if rotated FORMS_APP_KEY; then app_key_instructions FORMS_APP_KEY forms forms:encrypt-data; fi
echo "Daarna: verwijder de .bak-bestanden (bevatten de oude secrets)."
