#!/bin/sh
# Entrypoint container app & scheduler: cache konfigurasi & route dari env saat start,
# lalu jalankan perintah (php-fpm atau php artisan schedule:work).
# Migration TIDAK dijalankan otomatis — langkah deploy eksplisit (docs/DEPLOYMENT.md).
set -eu

if [ -z "${APP_KEY:-}" ]; then
    echo "APP_KEY kosong. Isi APP_KEY di backend.env (lihat docs/DEPLOYMENT.md)." >&2
    # Tetap lanjut untuk perintah satu kali seperti "php artisan key:generate --show"
else
    php artisan config:cache --no-interaction
    php artisan route:cache --no-interaction
fi

exec "$@"
