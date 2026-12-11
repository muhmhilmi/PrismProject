#!/usr/bin/env bash
# Restore backup PRISM (FR-111). Butuh kunci PRIVAT GPG penerima backup di mesin ini
# (kunci itu tidak disimpan di server; impor sementara saat restore, lalu hapus lagi).
#
#   Uji restore ke database sementara (aman, database utama tidak disentuh):
#     deploy/restore.sh /var/backups/prism/prism_20261106_0100.dump.gpg prism_uji_restore
#   Restore ke database utama (menimpa isi!):
#     deploy/restore.sh /var/backups/prism/prism_20261106_0100.dump.gpg --utama --ya
#
# Restore utama menghentikan app & scheduler selama proses, lalu menyalakannya lagi.
set -euo pipefail

FILE="${1:?pakai: restore.sh <file.dump.gpg> <nama_db_uji | --utama --ya>}"
TARGET="${2:?sebutkan nama database uji, atau --utama --ya}"

REPO="$(cd "$(dirname "$0")/.." && pwd)"
cd "$REPO"
# shellcheck disable=SC1091
set -a; . ./.env; set +a
: "${POSTGRES_DB:?}" "${POSTGRES_USER:?}"

[ -f "$FILE" ] || { echo "File tidak ada: $FILE" >&2; exit 1; }

psql_db() { docker compose exec -T db psql -v ON_ERROR_STOP=1 -U "$POSTGRES_USER" -d postgres -qtAc "$1"; }

if [ "$TARGET" = "--utama" ]; then
    [ "${3:-}" = "--ya" ] || { echo "Restore ke database utama menimpa semua data. Ulangi dengan --utama --ya" >&2; exit 1; }
    DB="$POSTGRES_DB"
    echo "Menghentikan app & scheduler..."
    docker compose stop app scheduler
    trap 'docker compose start app scheduler' EXIT
else
    DB="$TARGET"
    [[ "$DB" =~ ^[a-z_][a-z0-9_]*$ ]] || { echo "Nama database uji hanya huruf kecil, angka, garis bawah" >&2; exit 1; }
    [ "$DB" != "$POSTGRES_DB" ] || { echo "Untuk database utama pakai --utama --ya" >&2; exit 1; }
    if [ -z "$(psql_db "SELECT 1 FROM pg_database WHERE datname = '$DB'")" ]; then
        psql_db "CREATE DATABASE $DB OWNER $POSTGRES_USER"
    fi
fi

# Didekripsi langsung ke pg_restore: tidak ada dump tanpa enkripsi di disk
gpg --batch --decrypt "$FILE" \
    | docker compose exec -T db pg_restore --clean --if-exists --no-owner -U "$POSTGRES_USER" -d "$DB"

echo "Restore selesai ke database $DB. Jumlah baris tabel bukti:"
for t in audit_logs pernyataan_unduhan dataset_baris users; do
    printf '  %-20s %s\n' "$t" "$(docker compose exec -T db psql -U "$POSTGRES_USER" -d "$DB" -qtAc "SELECT count(*) FROM $t")"
done
