#!/usr/bin/env bash
# Backup database PRISM terenkripsi GPG (FR-111, PRD 27.4). Dijalankan cron host harian:
#   0 18 * * * /opt/prism/deploy/backup.sh      (18:00 UTC = 01:00 WIB)
#
# pg_dump dialirkan langsung ke gpg: dump TIDAK PERNAH tersimpan tanpa enkripsi di disk.
# Hasil: $PRISM_BACKUP_DIR/prism_YYYYMMDD_HHMM.dump.gpg (permission 600)
# Retensi: harian 14 hari; backup tanggal 1 (bulanan) 12 bulan.
# Variabel dibaca dari .env compose di folder repo (POSTGRES_*, PRISM_BACKUP_*).
set -euo pipefail

REPO="$(cd "$(dirname "$0")/.." && pwd)"
cd "$REPO"
# shellcheck disable=SC1091
set -a; . ./.env; set +a

: "${PRISM_BACKUP_DIR:?isi PRISM_BACKUP_DIR di .env}"
: "${PRISM_BACKUP_GPG_RECIPIENT:?isi PRISM_BACKUP_GPG_RECIPIENT di .env}"
: "${POSTGRES_DB:?}" "${POSTGRES_USER:?}"
HARI_HARIAN="${PRISM_BACKUP_HARI_HARIAN:-14}"
HARI_BULANAN="${PRISM_BACKUP_HARI_BULANAN:-366}"

catat() {
    echo "[prism-backup] $*" >&2
    if command -v logger >/dev/null 2>&1; then logger -t prism-backup -- "$*"; fi
}

umask 077
mkdir -p "$PRISM_BACKUP_DIR"
TUJUAN="$PRISM_BACKUP_DIR/prism_$(date +%Y%m%d_%H%M).dump.gpg"
SEMENTARA="$TUJUAN.part"

# Gagal di mana pun (pg_dump, gpg, disk penuh) → file setengah jadi dihapus, exit non-zero
trap 'rm -f "$SEMENTARA"; catat "GAGAL: backup tidak dibuat"' ERR

docker compose exec -T db pg_dump -Fc -U "$POSTGRES_USER" "$POSTGRES_DB" \
    | gpg --batch --yes --encrypt --recipient "$PRISM_BACKUP_GPG_RECIPIENT" --trust-model always -o "$SEMENTARA"
mv "$SEMENTARA" "$TUJUAN"
chmod 600 "$TUJUAN"
trap - ERR
catat "OK: $TUJUAN ($(wc -c < "$TUJUAN") byte)"

# Retensi: harian (bukan tanggal 1) > HARI_HARIAN hari; bulanan (tanggal 1) > HARI_BULANAN hari
find "$PRISM_BACKUP_DIR" -maxdepth 1 -name 'prism_*.dump.gpg' ! -name 'prism_??????01_*' -mtime +"$HARI_HARIAN" -print -delete \
    | while read -r f; do catat "retensi: hapus $f"; done
find "$PRISM_BACKUP_DIR" -maxdepth 1 -name 'prism_??????01_*.dump.gpg' -mtime +"$HARI_BULANAN" -print -delete \
    | while read -r f; do catat "retensi: hapus $f"; done
