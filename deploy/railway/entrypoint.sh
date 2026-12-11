#!/bin/sh
# Entrypoint container PRISM di Railway (database di Supabase). Menyiapkan folder & cache konfigurasi,
# menjalankan migrasi + data awal (aman diulang setiap start), menutup Data API Supabase, mengisi data
# demo bila diminta, lalu menyerahkan ke supervisord (web + queue + scheduler).
set -eu

if [ -z "${APP_KEY:-}" ]; then
    echo "APP_KEY belum diatur. Buat APP_KEY dan isi di Railway Variables." >&2
    exit 1
fi
if [ -z "${DB_URL:-}" ] && [ -z "${DB_HOST:-}" ]; then
    echo "Koneksi database belum diatur. Isi DB_HOST, DB_USERNAME, DB_PASSWORD (Session pooler Supabase) di Railway Variables." >&2
    exit 1
fi

# Railway Volume (opsional) di-mount di /app/storage/app/private. Pastikan folder ini dan
# folder sementara Laravel bisa ditulis oleh www-data.
mkdir -p \
    /app/storage/app/private \
    /app/storage/framework/cache/data \
    /app/storage/framework/sessions \
    /app/storage/framework/views \
    /app/storage/logs \
    /app/bootstrap/cache

chown www-data:www-data /app/storage/app/private
chown -R www-data:www-data \
    /app/storage/framework \
    /app/storage/logs \
    /app/bootstrap/cache

sebagai_www() {
    su -s /bin/sh www-data -c "cd /app && $1"
}

# Cache konfigurasi dibuat saat start, setelah Railway menyuntikkan variabel.
sebagai_www 'php artisan config:cache --no-interaction'
sebagai_www 'php artisan route:cache --no-interaction'

# Migrasi aman diulang (hanya menjalankan yang belum). Supabase bisa butuh beberapa detik untuk
# menerima koneksi (mis. baru dipulihkan dari "paused"), jadi dicoba beberapa kali.
coba=1
until sebagai_www 'php artisan migrate --force --no-interaction'; do
    if [ "$coba" -ge 6 ]; then
        echo "Migrasi gagal setelah $coba kali percobaan. Periksa DB_* (Session pooler Supabase, port 5432) di Railway Variables." >&2
        exit 1
    fi
    coba=$((coba + 1))
    sleep 10
done

# Data awal: 89 divisi, akun Admin HR (PRISM_ADMIN_*), master kolom, template pernyataan, kamus.
# Semua seeder hanya menambah yang belum ada.
sebagai_www 'php artisan db:seed --force --no-interaction'

# Supabase: tabel PRISM tidak boleh bisa dibaca lewat Data API (anon/authenticated).
sebagai_www 'php /usr/local/share/prism/tutup-data-api.php'

# Data demo fiktif (PRISM_ISI_DEMO=ya), sekali saja: prism:data-demo menolak database yang sudah berisi
# dataset dan menolak APP_ENV=production, jadi dijalankan dengan konfigurasi tanpa cache, APP_ENV=uji,
# dan antrean sinkron. Berjalan di latar agar server web tetap bisa melayani health check.
if [ "${PRISM_ISI_DEMO:-}" = "ya" ]; then
    baris=$(printf '%s' "${PRISM_DEMO_BARIS:-300}" | tr -cd '0-9')
    bulan=$(printf '%s' "${PRISM_DEMO_BULAN:-6}" | tr -cd '0-9')
    sebagai_www "APP_CONFIG_CACHE=/tmp/prism-demo-tanpa-cache.php APP_ENV=uji QUEUE_CONNECTION=sync \
        php artisan prism:data-demo --baris=${baris:-300} --bulan=${bulan:-6} --no-interaction \
        || echo 'Data demo dilewati (lihat pesan di atas).' >&2" &
fi

exec "$@"
