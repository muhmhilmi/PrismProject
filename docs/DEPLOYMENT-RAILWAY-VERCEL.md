# Deployment PRISM: Vercel (frontend) + Railway (backend) + Supabase (database)

Pola deployment gratis untuk **uji coba/UAT dengan data dummy**:

- **Vercel** — React 19 + Vite (`frontend/`), sekaligus reverse proxy `/api/*`, `/sanctum/*`, `/up` ke Railway.
- **Railway** — Laravel 13 + PHP 8.5 + FrankenPHP (`backend/Dockerfile.railway`): web, queue worker, dan
  scheduler dalam satu container.
- **Supabase** — PostgreSQL (paket Free), diakses Railway lewat **Session pooler**.

```
Browser ──▶ Vercel (React) ──/api, /sanctum, /up──▶ Railway (FrankenPHP + queue + scheduler) ──▶ Supabase (Postgres)
```

> Gunakan data dummy. Jangan mengunggah data pegawai PLN asli ke layanan cloud publik tanpa persetujuan dan
> penilaian keamanan dari pihak yang berwenang.

Migrasi, data awal (89 divisi, akun Admin HR, master kolom), dan — bila diminta — data demo 6 bulan diisi
**otomatis saat container start**. Tidak perlu Railway CLI.

## 0. Isi paket deployment

| File | Fungsi |
|---|---|
| `backend/Dockerfile.railway` | Image FrankenPHP untuk Railway (bukan `npm start` di root). |
| `deploy/railway/entrypoint.sh` | Cache konfigurasi → migrasi (dicoba ulang) → `db:seed` → tutup Data API Supabase → data demo (opsional) → supervisord. |
| `deploy/railway/tutup-data-api.php` | Mencabut akses peran `anon`/`authenticated` Supabase ke tabel PRISM. |
| `deploy/railway/supervisord.conf` | Menjalankan web, queue, scheduler di container yang sama. |
| `deploy/railway/Caddyfile` | FrankenPHP di `$PORT`, thread PHP dibatasi `PRISM_WEB_THREADS` (bawaan 4). |
| `frontend/vercel.json` | Rewrite ke Railway + fallback SPA. |
| `backend/config/cors.php` | CORS dengan origin eksplisit (hanya dipakai bila API dipanggil lintas origin). |

## 1. Supabase — database

1. Buka **supabase.com** → login dengan GitHub → **New project**.
2. Isi:
   - **Name**: `prism-uji`
   - **Database Password**: klik *Generate* lalu **simpan** (dipakai di langkah 2).
   - **Region**: **Southeast Asia (Singapore)**.
   - Di bagian keamanan/*Security options*: **matikan "Enable Data API"** bila pilihannya ada, dan pastikan
     **"Automatically expose new tables" tidak dicentang**. PRISM tidak memakai Data API Supabase; entrypoint
     juga mencabut aksesnya setiap start sebagai pengaman kedua.
3. Setelah project siap, klik **Connect** (bagian atas dasbor) → pilih **Session pooler**. Catat:

   | Isi | Contoh |
   |---|---|
   | host | `aws-0-ap-southeast-1.pooler.supabase.com` (awalan `aws-0`/`aws-1` bisa berbeda) |
   | port | `5432` |
   | database | `postgres` |
   | user | `postgres.abcdefghijklmnop` (ada ID project setelah titik) |

   Jangan memakai **Direct connection** (`db.xxx.supabase.co`, hanya IPv6 — sering gagal dari Railway) dan
   jangan **Transaction pooler** (port `6543`, tidak cocok dengan prepared statement Laravel).

## 2. Railway — backend

### 2.1 Buat service dari GitHub

1. Push repository ke GitHub.
2. **railway.com** → login dengan GitHub → **New Project → Deploy from GitHub repo** → pilih repo PRISM.
   Build pertama gagal karena variabel belum diisi — wajar.
3. Klik service → **Settings**:
   - **Service Name**: `prism-api`.
   - **Root Directory**: biarkan kosong/`/` (root repository).
   - **Start Command**: biarkan kosong (pakai `ENTRYPOINT`/`CMD` dari Dockerfile).
   - **Region**: Southeast Asia (Singapore), dekat dengan Supabase.
   - **Healthcheck Path**: `/up`.

### 2.2 Variables

Buat `APP_KEY` sekali di komputer lokal:

```bash
node -e "console.log('base64:' + require('crypto').randomBytes(32).toString('base64'))"
```

Service `prism-api` → **Variables → Raw Editor** → tempel, lalu ganti semua `GANTI_…`:

```dotenv
RAILWAY_DOCKERFILE_PATH=backend/Dockerfile.railway
PORT=8080

APP_NAME=PRISM
APP_ENV=production
APP_DEBUG=false
APP_KEY=base64:GANTI_DENGAN_HASIL_PERINTAH_DI_ATAS
APP_URL=https://GANTI_HOST_FRONTEND_VERCEL
APP_LOCALE=id
APP_FALLBACK_LOCALE=en
LOG_CHANNEL=stderr
LOG_LEVEL=notice

# Supabase — Session pooler (langkah 1.3)
DB_CONNECTION=pgsql
DB_HOST=GANTI_HOST_POOLER_SUPABASE
DB_PORT=5432
DB_DATABASE=postgres
DB_USERNAME=postgres.GANTI_ID_PROJECT
DB_PASSWORD=GANTI_PASSWORD_DATABASE_SUPABASE
DB_SSLMODE=require

SESSION_DRIVER=database
SESSION_LIFETIME=30
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true
SESSION_SAME_SITE=lax
SESSION_PATH=/
# Jangan set SESSION_DOMAIN untuk mode Vercel reverse proxy.

SANCTUM_STATEFUL_DOMAINS=GANTI_HOST_FRONTEND_VERCEL
CORS_ALLOWED_ORIGINS=https://GANTI_HOST_FRONTEND_VERCEL

CACHE_STORE=database
QUEUE_CONNECTION=database
DB_QUEUE_RETRY_AFTER=1900
FILESYSTEM_DISK=local
TRUSTED_PROXIES=*

BCRYPT_ROUNDS=12
MAIL_MAILER=log
PRISM_ADMIN_EMAIL=admin.hr@example.test
PRISM_ADMIN_PASSWORD=GANTI_PASSWORD_ADMIN_AWAL

# Data demo fiktif 6 bulan, diisi sekali saat database masih kosong ("tidak" untuk melewati)
PRISM_ISI_DEMO=ya
PRISM_DEMO_BARIS=300
PRISM_DEMO_BULAN=6

# Paket gratis: RAM 0,5 GB — batasi ukuran unggahan & thread web
PRISM_MAKS_UNGGAH_KB=20480
PRISM_WEB_THREADS=4
PRISM_MAKS_BARIS=20000
PRISM_MAKS_KOLOM=300
PRISM_CHUNK_IMPOR=500
PRISM_ZONA_WAKTU_TAMPILAN=Asia/Jakarta
```

Catatan:

- `APP_URL` dan `GANTI_HOST_FRONTEND_VERCEL` diisi alamat Vercel (langkah 3), mis. `prism-uji.vercel.app`.
  `SANCTUM_STATEFUL_DOMAINS` **tanpa** `https://`; `APP_URL` dan `CORS_ALLOWED_ORIGINS` **dengan** `https://`.
- Jangan membuat ulang `APP_KEY` setelah aplikasi berjalan (session & data terenkripsi jadi tidak terbaca).
- `DB_PASSWORD` adalah password database Supabase, bukan password akun Supabase.
- `PRISM_ADMIN_PASSWORD` minimal 12 karakter berisi huruf dan angka. Admin wajib menggantinya saat login pertama
  (kecuali bila data demo diisi). Setelah start pertama berhasil, variabel ini boleh dihapus.
- Tanpa data demo hanya ada satu Admin HR; karena pemisahan tugas aktif, file yang diunggah admin itu harus
  diterbitkan Admin HR lain. Data demo sudah membuat Admin HR kedua (`rina.kartikasari@contoh.test`).

**Update Variables** → klik **Deploy** bila Railway menampilkan perubahan yang belum diterapkan.

### 2.3 Domain publik

**Settings → Networking → Generate Domain**, port **`8080`**. Catat host-nya, mis.
`prism-api-production.up.railway.app`.

### 2.4 Volume (opsional)

File Excel yang diunggah tetapi **belum diimpor** disimpan di disk container dan hilang saat redeploy.
Untuk menyimpannya, buat **Volume** di service `prism-api` dengan mount path persis:

```text
/app/storage/app/private
```

Jangan mount ke `/app/storage` (menutupi folder framework). Jangan menambah replica pada service ini.

### 2.5 Periksa log start pertama

**Deployments → View logs** harus memperlihatkan, berurutan:

1. `Configuration cached` dan `Routes cached`.
2. Daftar migrasi `DONE`.
3. `Data API: akses anon, authenticated ke tabel PRISM ditutup.`
4. Proses `web`, `queue`, `scheduler` berjalan (supervisord).
5. Beberapa menit kemudian: tabel **akun demo** (Admin HR, Pimpinan, PIC; password `DemoPrism2026!`).

Pada start berikutnya data demo dilewati dengan pesan "Database sudah berisi dataset" — itu normal.
Migrasi baru dari rilis berikutnya juga dijalankan otomatis saat deploy.

## 3. Vercel — frontend

1. Di `frontend/vercel.json`, ganti semua `YOUR-RAILWAY-SERVICE.up.railway.app` dengan host Railway dari
   langkah 2.3 (tanpa `https://`). Commit & push.
2. **vercel.com** → login dengan GitHub → **Add New… → Project** → impor repo PRISM.
3. **Project Name**: `prism-uji` (alamat jadi `prism-uji.vercel.app`).
4. **Root Directory**: **`frontend`**. Framework Vite terdeteksi otomatis; build `npm run build`, output `dist`,
   Node.js `24.x` (dari `frontend/package.json`).
5. **Jangan** mengisi `VITE_API_BASE_URL` — request tetap ke `/api` dan `/sanctum` di domain Vercel lalu
   diteruskan ke Railway, jadi cookie Sanctum cukup host-only.
6. **Deploy**. Bila alamat akhirnya bukan `prism-uji.vercel.app`, perbarui `APP_URL`,
   `SANCTUM_STATEFUL_DOMAINS`, dan `CORS_ALLOWED_ORIGINS` di Railway lalu Deploy.

## 4. Verifikasi end-to-end

1. `https://HOST-VERCEL/up` → HTTP 200 dari Laravel lewat rewrite.
2. DevTools → Network: `GET /sanctum/csrf-cookie` menetapkan `XSRF-TOKEN` dan cookie session di domain Vercel.
3. Login (Admin HR dari `PRISM_ADMIN_EMAIL`, atau PIC demo `siti.rahmawati@contoh.test` / `DemoPrism2026!`).
   `GET /api/user` mengembalikan user; reload halaman → tetap login; logout → `/api/user` 401.
4. Uji peran Admin HR, PIC, Pimpinan.
5. Unggah file Excel dummy (folder `data-demo/` hasil `npm run demo` di laptop, atau
   `php artisan prism:dummy-excel`) → pratinjau → pemetaan → impor → unduh.
6. Riwayat Aktivitas mencatat aktor & aksi. Vercel meneruskan IP pengunjung di `x-forwarded-for` dan
   `TRUSTED_PROXIES=*` membuat Laravel membacanya; tetap validasi sebelum memakai IP sebagai bukti.

## 5. Biaya paket gratis & batasan

| Layanan | Paket gratis | Catatan |
|---|---|---|
| Vercel | Hobby | Cukup untuk frontend statis + rewrite. |
| Railway | Free: pemakaian $5/bulan, RAM 0,5 GB/service | PRISM menyala terus (queue + scheduler tiap menit); perkiraan ±$3–4,5/bulan untuk API saja. Bila jatah habis, service berhenti sampai bulan berikutnya (tanpa tagihan). Pantau di **Usage**; naik ke Hobby ($5/bulan) bila sering habis atau impor kehabisan memori. |
| Supabase | Free: database 500 MB, egress 5 GB, maks. 2 project aktif | Project gratis di-*pause* setelah 1 minggu tanpa aktivitas. Worker PRISM mengakses database terus sehingga biasanya tetap aktif; bila ter-*pause*, klik **Restore** di dasbor Supabase lalu Redeploy service Railway. |

Batasan lain:

- RAM 0,5 GB di Railway Free: file Excel besar bisa gagal diimpor (kehabisan memori). Unggahan dibatasi
  20 MB (`PRISM_MAKS_UNGGAH_KB`).
- Vercel membatasi request lewat external rewrite ±120 detik. Untuk file besar/proses lama, gunakan domain
  bersama dan panggil API langsung (`VITE_API_BASE_URL`, `SESSION_DOMAIN`, CORS — lihat `frontend/.env.example`).
- Alamat *preview* Vercel (`…-git-…vercel.app`) tidak bisa login kecuali host-nya didaftarkan di
  `SANCTUM_STATEFUL_DOMAINS`.
- Jangan mengaktifkan caching untuk API, autentikasi, pratinjau Excel, ekspor, atau data pegawai.

## 6. Bila ada masalah

| Gejala | Penyebab & solusi |
|---|---|
| Build mencoba Node/`npm start` | `RAILWAY_DOCKERFILE_PATH=backend/Dockerfile.railway` belum diisi. |
| Log: "Koneksi database belum diatur" / "APP_KEY belum diatur" | Variabel belum ditempel atau belum di-Deploy. |
| Log: "Migrasi gagal…" | Host bukan Session pooler, user tanpa `.ID_PROJECT`, password salah, port bukan 5432, atau project Supabase ter-*pause*. |
| Log: `Network is unreachable` ke `db.xxx.supabase.co` | Memakai Direct connection (IPv6). Ganti ke host Session pooler. |
| Log: `prepared statement ... does not exist` | Memakai Transaction pooler (6543). Ganti ke Session pooler port 5432. |
| Container berhenti, log `Killed`/OOM | RAM 0,5 GB terlampaui. Kecilkan file, turunkan `PRISM_WEB_THREADS`, atau naik ke Hobby. |
| Login 419 / "CSRF token mismatch" | `SANCTUM_STATEFUL_DOMAINS` tidak persis host Vercel (tanpa `https://`), atau `SESSION_DOMAIN` terisi. |
| `/api` 404/502 dari Vercel | Host di `frontend/vercel.json` salah, atau service Railway belum hidup. |
| Refresh halaman Vercel 404 | Root Directory Vercel bukan `frontend`. |
| Ingin mengulang data dari nol | Supabase → **SQL Editor**: `drop schema public cascade; create schema public;` lalu Redeploy Railway (data awal & demo diisi ulang). |
