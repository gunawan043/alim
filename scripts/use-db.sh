#!/usr/bin/env bash
# Ganti database lokal antara MySQL kerja (.env.local-mysql)
# dan salinan baca-saja data produksi (.env.prod-snapshot).
#
# Pemakaian:
#   bash scripts/use-db.sh prod     # baca data produksi (SQLite snapshot)
#   bash scripts/use-db.sh local    # kembali ke MySQL common_admin
#   bash scripts/use-db.sh status   # tampilkan profil aktif

set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

PROD_PROFILE=".env.prod-snapshot"
LOCAL_PROFILE=".env.local-mysql"
ACTIVE=".env"
MARKER=".env.active-profile"

env_value() { grep -E "^$1=" "$2" | head -1 | cut -d= -f2-; }

status() {
    local profile="unknown"
    [[ -f "$MARKER" ]] && profile="$(cat "$MARKER")"
    echo "Profil aktif : $profile"
    echo "DB_CONNECTION: $(env_value DB_CONNECTION "$ACTIVE" 2>/dev/null)"
    echo "DB_DATABASE  : $(env_value DB_DATABASE "$ACTIVE" 2>/dev/null)"
    echo "MAIL_MAILER  : $(env_value MAIL_MAILER "$ACTIVE" 2>/dev/null)"
}

switch_to() {
    local profile="$1" source="$2" name="$3"

    if [[ ! -f "$source" ]]; then
        echo "Profil tidak ditemukan: $source" >&2
        exit 1
    fi

    # Simpan .env yang sedang dipakai kembali ke profilnya, supaya perubahan
    # manual tidak hilang saat berganti.
    if [[ -f "$MARKER" ]]; then
        local current; current="$(cat "$MARKER")"
        case "$current" in
            local) cp "$ACTIVE" "$LOCAL_PROFILE" ;;
            prod)  cp "$ACTIVE" "$PROD_PROFILE" ;;
        esac
    fi

    cp "$source" "$ACTIVE"
    echo "$profile" > "$MARKER"
    php artisan config:clear >/dev/null 2>&1 || true

    echo "Beralih ke profil: $name"
    status
}

case "${1:-status}" in
    prod)
        if [[ ! -f database/alim_prod_snapshot.sqlite ]]; then
            echo "File snapshot belum ada: database/alim_prod_snapshot.sqlite" >&2
            exit 1
        fi
        switch_to prod "$PROD_PROFILE" "PRODUKSI (baca-saja, SQLite snapshot)"
        echo
        echo "Peringatan: data ini asli. Jangan jalankan migrate:fresh, db:wipe, atau seeder."
        ;;
    local)
        switch_to local "$LOCAL_PROFILE" "LOKAL (MySQL common_admin)"
        ;;
    status)
        status
        ;;
    *)
        echo "Pemakaian: bash scripts/use-db.sh [prod|local|status]" >&2
        exit 1
        ;;
esac
