#!/usr/bin/env bash
set -euo pipefail
umask 077
set -o noclobber

config_path=keycloak/.env
{
    printf 'KC_BOOTSTRAP_ADMIN_USERNAME=admin\n'
    for setting in KC_BOOTSTRAP_ADMIN_PASSWORD JACKRABBIT_KASIR_SECRET JACKRABBIT_LAPORAN_SECRET JACKRABBIT_PEMESANAN_SECRET JACKRABBIT_OPERASIONAL_SECRET JACKRABBIT_PENYEDIA_AKUN_SECRET; do
        secret=$(openssl rand -hex 32)
        printf '%s=%s\n' "$setting" "$secret"
    done
} > "$config_path"
