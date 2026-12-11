#!/usr/bin/env bash
# Sertifikat self-signed untuk UJI LOKAL / staging tanpa domain (browser akan memberi
# peringatan). Produksi memakai sertifikat dari IT atau Let's Encrypt (docs/DEPLOYMENT.md).
#
#   deploy/buat-sertifikat-uji.sh [nama-host]      (default: localhost)
#
# Hasil: deploy/certs/prism.crt & deploy/certs/prism.key (folder di-gitignore)
set -euo pipefail

HOST="${1:-localhost}"
DIR="$(cd "$(dirname "$0")" && pwd)/certs"
mkdir -p "$DIR"
# Git Bash di Windows: openssl bisa berupa program Windows yang tidak mengenal path /d/...
if command -v cygpath >/dev/null 2>&1; then
    DIR="$(cygpath -m "$DIR")"
fi

# MSYS_NO_PATHCONV: Git Bash di Windows tidak mengubah "/CN=..." menjadi path Windows
MSYS_NO_PATHCONV=1 openssl req -x509 -nodes -newkey rsa:2048 -days 365 \
    -keyout "$DIR/prism.key" -out "$DIR/prism.crt" \
    -subj "/CN=${HOST}/O=PRISM uji" \
    -addext "subjectAltName=DNS:${HOST},DNS:localhost,IP:127.0.0.1"
chmod 600 "$DIR/prism.key"

echo "Sertifikat uji dibuat untuk ${HOST} (berlaku 365 hari): $DIR"
