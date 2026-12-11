#!/usr/bin/env bash
set -euo pipefail
cd -- "$(dirname -- "$0")"

cp2_env=.env.cp2
compose=(docker compose --env-file "$cp2_env" -f compose.checkpoint-02.yaml)

if [[ ! -f "$cp2_env" ]]; then
    (
        umask 077
        set -o noclobber
        {
            printf 'CP2_UID=%s\nCP2_GID=%s\n' "$(id -u)" "$(id -g)"
            printf 'CP2_APP_KEY=base64:%s\n' "$(openssl rand -base64 32)"
            for variable in KC_BOOTSTRAP_ADMIN_PASSWORD JACKRABBIT_KASIR_SECRET JACKRABBIT_LAPORAN_SECRET JACKRABBIT_PEMESANAN_SECRET JACKRABBIT_OPERASIONAL_SECRET JACKRABBIT_PENYEDIA_AKUN_SECRET CP2_RABBITMQ_PASSWORD; do
                printf '%s=%s\n' "$variable" "$(openssl rand -hex 24)"
            done
            for variable in CP2_KASIR_PASSWORD CP2_PEMILIK_PASSWORD; do
                printf '%s=Cp2-%s!\n' "$variable" "$(openssl rand -hex 6)"
            done
        } > "$cp2_env"
    )
fi

if [[ "${1:-}" == akun ]]; then
    sed -n 's/^CP2_KASIR_PASSWORD=/ari (kasir): /p; s/^CP2_PEMILIK_PASSWORD=/tia (pemilik): /p' "$cp2_env"
    python3 keycloak/seed-cp2-extra-users.py akun
    exit
fi

if [[ "${1:-}" == berhenti ]]; then
    "${compose[@]}" stop
    exit
fi

if ! docker image inspect sail-8.5/app >/dev/null 2>&1; then
    printf '%s\n' 'Image sail-8.5/app belum tersedia. Ikuti langkah membuat image di docs/checkpoint-02.md.' >&2
    exit 1
fi

mkdir -p keycloak/.cp2
python3 - <<'PY'
import json
from pathlib import Path

realm = json.loads(Path('keycloak/jackrabbit-realm.json').read_text())
for username, name, role, variable in (
    ('ari', 'Ari', 'kasir', 'CP2_KASIR_PASSWORD'),
    ('tia', 'Tia', 'pemilik', 'CP2_PEMILIK_PASSWORD'),
):
    realm['users'].append({
        'username': username,
        'firstName': name,
        'lastName': 'Jackrabbit',
        'email': f'{username}@cp2.jackrabbit.test',
        'emailVerified': True,
        'enabled': True,
        'realmRoles': [role],
        'credentials': [{'type': 'password', 'value': '${' + variable + '}', 'temporary': False}],
    })

Path('keycloak/.cp2/jackrabbit-realm.json').write_text(json.dumps(realm, indent=4) + '\n')
PY

for service in layanan-inventori layanan-pemesanan layanan-operasional; do
    if [[ ! -f "$service/vendor/autoload.php" ]]; then
        docker run --rm --user "$(id -u):$(id -g)" \
            --mount "type=bind,source=$PWD/$service,target=/var/www/html" \
            --workdir /var/www/html --entrypoint composer sail-8.5/app \
            install --no-interaction --prefer-dist
    fi

    test -f "$service/.env" || cp "$service/.env.example" "$service/.env"
done

"${compose[@]}" up -d --wait --wait-timeout 150

for service in inventori pemesanan operasional; do
    "${compose[@]}" exec -T "$service" php artisan migrate --force
done

curl -fsS --retry 28 --retry-all-errors --retry-delay 2 --max-time 5 --retry-max-time 75 \
    -o /dev/null http://localhost:8092/realms/jackrabbit/.well-known/openid-configuration
python3 keycloak/seed-cp2-extra-users.py
printf 'UI Checkpoint 2: http://localhost:8091\nAkun demo: bash checkpoint-02.sh akun\n'
