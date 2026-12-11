# Deployment PRISM

Panduan memasang, memperbarui, mem-backup, dan memulihkan PRISM di server dengan Docker Compose. Panduan ini ditulis untuk admin server/IT dan pengembang berikutnya. Spesifikasi lengkapnya ada di PRD Bagian 18, 22, dan 27.

Status: stack sudah diuji lengkap di **Docker Desktop (Windows)** pada 2026-11-06, tetapi **belum pernah dipasang di server sungguhan** (OQ-02/OQ-03 belum terjawab). Sebelum dipakai untuk data asli, ikuti [§8 Verifikasi setelah deploy](#8-verifikasi-setelah-deploy) di server tujuan.

---

## 1. Asumsi server (sesuaikan bila berbeda)

Semua asumsi di bawah dipakai sebagai default. Kolom "Cara mengubah" menunjukkan tempat menyesuaikannya.

| # | Asumsi | Nilai default | Cara mengubah |
|---|---|---|---|
| S-01 | Sistem operasi | Ubuntu Server 24.04 LTS, x86_64 | Distro Linux lain dengan Docker Engine juga bisa; perintah `apt`/`ufw` di §3 disesuaikan. |
| S-02 | Spesifikasi | 2 vCPU, **4 GB RAM**, disk 40 GB | RAM menentukan jumlah worker PHP: `pm.max_children` di [deploy/php/www.conf](../deploy/php/www.conf). Batas aman ±1 worker per 350 MB RAM bebas (unduhan terberat ±250 MB). |
| S-03 | Docker | Docker Engine ≥ 27 + Compose v2 (diuji 29.7 / Compose 5.5) | — |
| S-04 | Satu server untuk semuanya | Nginx, app, scheduler, PostgreSQL di satu host; tanpa HA | DB terpisah: hapus service `db`, isi `DB_*` di `backend.env`, lalu sesuaikan `docker-compose.yml` dan skrip backup. |
| S-05 | Lokasi aplikasi | `/opt/prism` (clone repo) | Folder mana saja; ganti path di cron (§6). |
| S-06 | Nama host | `prism.<domain-pln>` (belum ditetapkan, OQ-03) | `APP_URL` & `SANCTUM_STATEFUL_DOMAINS` di `backend.env`. |
| S-07 | Jaringan | Diakses lewat HTTPS 443; port 80 hanya untuk redirect & Let's Encrypt; firewall `ufw` membuka 22, 80, 443 | Port host: `PRISM_HTTP_PORT` / `PRISM_HTTPS_PORT` di `.env`. |
| S-08 | Sertifikat TLS | Dari IT (intranet) **atau** Let's Encrypt (domain publik). Uji lokal: self-signed | `TLS_CERT_PATH` / `TLS_KEY_PATH` di `.env`; lihat §4. |
| S-09 | Tidak ada load balancer / reverse proxy lain di depan Nginx | `TRUSTED_PROXIES` kosong | Bila ada, isi IP/CIDR proxy itu di `backend.env`, kalau tidak, IP di audit log menjadi IP proxy. |
| S-10 | Zona waktu | Server & database UTC; tampilan WIB | `PRISM_ZONA_WAKTU_TAMPILAN` (jangan ubah zona waktu penyimpanan). |
| S-11 | Backup | Harian 01:00 WIB ke `/var/backups/prism`, retensi 14 harian + 12 bulanan, terenkripsi kunci publik GPG; kunci privat **tidak** di server | `PRISM_BACKUP_*` di `.env`; jadwal di cron (§6). |
| S-12 | Salinan backup di luar server | Belum ditentukan | **Wajib diputuskan IT**: salin `/var/backups/prism` ke penyimpanan lain (NAS/objek storage). Backup di disk yang sama hilang bila disk rusak. |
| S-13 | Email | Tidak ada (tidak ada lupa password via email) | — (prosedur darurat §7). |
| S-14 | Pengguna | ±100 akun, sesi idle 30 menit | `SESSION_LIFETIME` di `backend.env`. |
| S-15 | Versi image | PHP 8.5.12-fpm (Debian trixie), Nginx 1.28, PostgreSQL 18, Node 22 (build) | `ARG PHP_VERSION` di [backend/Dockerfile](../backend/Dockerfile); tag image di Dockerfile/compose. |

---

## 2. Gambaran

```
klien ──443/80──▶ nginx ──FastCGI 9000──▶ app (php-fpm) ──5432──▶ db (PostgreSQL)
                  (SPA, TLS, header)       scheduler (schedule:work) ─┤
                                           worker (queue:work, v3) ───┘
host: cron 01:00 WIB → deploy/backup.sh → /var/backups/prism/*.dump.gpg
```

| Berkas | Isi |
|---|---|
| `docker-compose.yml` | Konfigurasi produksi |
| `docker-compose.dev.yml` | Penimpa untuk uji di laptop (port 8080/8443) |
| `.env` (rahasia, dari `deploy/.env.compose.example`) | Variabel compose: password DB, path sertifikat, backup |
| `backend.env` (rahasia, dari `deploy/.env.production.example`) | Variabel Laravel: `APP_KEY`, URL, sesi, admin awal |
| `deploy/backup.sh`, `deploy/restore.sh` | Backup & restore |
| `deploy/buat-sertifikat-uji.sh` | Sertifikat self-signed untuk uji |

Sejak v4 (PRD Bagian 39) tidak ada lagi layanan `ml` (Python): pencocokan permintaan berjalan di dalam `app`. Saat memperbarui dari v2/v3, hapus `PRISM_ML_TOKEN` dari `.env` compose lalu `docker compose up -d --remove-orphans` agar container `ml` lama ikut dihentikan.

Layanan `worker` (addendum v3, PRD Bagian 38) mengimpor file Excel besar berisi banyak sheet di latar belakang. Memakai image & storage yang sama dengan `app` (file unggahan sementara dibaca dari volume `prism_storage`). Bila mati, unggahan tetap bisa dibuat tetapi impor file besar berhenti di status "Menunggu giliran"; nyalakan lagi dengan `docker compose up -d worker`. Kebutuhan tambahan ±150 MB RAM. Batas unggah 100 MB (Laravel `PRISM_MAKS_UNGGAH_KB`, PHP `upload_max_filesize` 110M, Nginx `client_max_body_size 110m`).

Volume Docker: `prism_pgdata` (database, **wajib di-backup**) dan `prism_storage` (hanya file sementara: unggahan draft & file unduhan; dibersihkan otomatis, tidak perlu di-backup).

---

## 3. Instalasi baru

Jalankan sebagai user dengan akses `sudo`.

### 3.1 Siapkan host

```bash
sudo apt update && sudo apt install -y ca-certificates curl git gnupg ufw
# Docker Engine + Compose: ikuti https://docs.docker.com/engine/install/ubuntu/
sudo ufw allow 22/tcp && sudo ufw allow 80/tcp && sudo ufw allow 443/tcp && sudo ufw enable
timedatectl   # pastikan "NTP service: active"
```

### 3.2 Ambil kode & isi konfigurasi

```bash
sudo git clone <url-repo> /opt/prism && cd /opt/prism
cp deploy/.env.compose.example .env
cp deploy/.env.production.example backend.env
chmod 600 .env backend.env
```

Isi **`.env`**:
- `POSTGRES_PASSWORD`: hasil `openssl rand -base64 32`.
- `TLS_CERT_PATH` / `TLS_KEY_PATH`: lihat §4.
- `PRISM_BACKUP_GPG_RECIPIENT`: lihat §6.1.

Isi **`backend.env`**:
- `APP_URL`, mis. `https://prism.pln.co.id`.
- `SANCTUM_STATEFUL_DOMAINS`, mis. `prism.pln.co.id` (tanpa `https://`; sertakan port bila bukan 443).
- `PRISM_ADMIN_EMAIL` dan `PRISM_ADMIN_PASSWORD` untuk akun Admin HR pertama (min. 12 karakter, huruf & angka).

### 3.3 Build, kunci aplikasi, database

```bash
docker compose build
docker compose up -d db
docker compose run --rm --no-deps app php artisan key:generate --show
# salin hasilnya (base64:...) ke APP_KEY di backend.env
docker compose run --rm app php artisan migrate --force
docker compose run --rm app php artisan db:seed --force
```

Seeder mengisi 89 divisi beserta kodenya, 132 Master Kolom, pernyataan v1, dan akun Admin HR pertama.

**Segera hapus nilai `PRISM_ADMIN_PASSWORD` dari `backend.env`.** Admin wajib mengganti password saat login pertama.

### 3.4 Jalankan

```bash
docker compose up -d
docker compose ps        # tunggu keempat service "healthy" (±1 menit)
```

Buka `https://<host>`, login sebagai Admin HR, lalu ganti password. Setelah itu lanjut ke §8.

---

## 4. Sertifikat TLS

| Sumber | Langkah |
|---|---|
| **Dari IT (intranet)** | Simpan sertifikat (beserta rantai/intermediate) dan kunci di mis. `/opt/prism/deploy/certs/prism.crt` & `prism.key` (`chmod 600` untuk kunci). Isi path itu di `.env`. Saat diperpanjang: timpa kedua file, lalu `docker compose restart nginx`. |
| **Let's Encrypt** (domain publik, port 80 terbuka) | Stack sudah harus jalan dengan sertifikat sementara (boleh self-signed, lihat baris berikut), lalu jalankan:<br>`sudo certbot certonly --webroot -w /opt/prism/deploy/certbot-webroot -d prism.<domain> --deploy-hook /opt/prism/deploy/salin-sertifikat.sh`<br>Buat `deploy/salin-sertifikat.sh` berisi `cp -L /etc/letsencrypt/live/prism.<domain>/fullchain.pem /opt/prism/deploy/certs/prism.crt && cp -L /etc/letsencrypt/live/prism.<domain>/privkey.pem /opt/prism/deploy/certs/prism.key && cd /opt/prism && docker compose restart nginx`. Perpanjangan otomatis memakai timer certbot. |
| **Self-signed (uji/staging)** | `deploy/buat-sertifikat-uji.sh <nama-host>` → `deploy/certs/prism.{crt,key}`. Browser akan menampilkan peringatan. |

---

## 5. Pembaruan (deploy versi baru)

Lakukan di luar jam kerja. Perkiraan downtime < 2 menit; selama app dimulai ulang, pengguna melihat halaman pemeliharaan.

```bash
cd /opt/prism
deploy/backup.sh                                   # WAJIB sebelum deploy yang memuat migration
git pull
export PRISM_IMAGE_TAG=$(date +%Y%m%d)             # tag baru; tag lama tetap ada untuk kembali
docker compose build
docker compose run --rm app php artisan migrate --force
docker compose up -d
docker compose ps                                  # semua healthy
```

**Kembali ke versi sebelumnya:**
- Bila rilis baru **tidak** memuat migration: `export PRISM_IMAGE_TAG=<tag lama> && docker compose up -d`.
- Bila **ada** migration: kembalikan database dengan `deploy/restore.sh <backup sebelum deploy> --utama --ya`, lalu jalankan versi lama. Setelah go-live, perbaikan dilakukan dengan migration baru, bukan rollback (PRD 26.4).

Simpan `PRISM_IMAGE_TAG` yang sedang dipakai di `.env` agar `docker compose` selanjutnya memakai image yang sama.

---

## 6. Backup & restore

### 6.1 Kunci GPG (sekali)

Buat pasangan kunci di **komputer lain** (laptop admin/IT), bukan di server:

```bash
gpg --quick-generate-key "PRISM Backup <backup-prism@pln.co.id>" rsa4096 encrypt never
gpg --armor --export backup-prism@pln.co.id > prism-backup-public.asc
gpg --armor --export-secret-keys backup-prism@pln.co.id > prism-backup-PRIVATE.asc   # simpan aman, offline
```

Di server, impor **kunci publik** saja untuk user yang menjalankan cron:

```bash
gpg --import prism-backup-public.asc
```

Lalu isi `PRISM_BACKUP_GPG_RECIPIENT=backup-prism@pln.co.id` di `.env`.

### 6.2 Jadwal

```bash
sudo mkdir -p /var/backups/prism && sudo chown $USER /var/backups/prism && chmod 700 /var/backups/prism
crontab -e
# 18:00 UTC = 01:00 WIB
0 18 * * * /opt/prism/deploy/backup.sh >> /var/log/prism-backup.log 2>&1
```

- Hasilnya `prism_YYYYMMDD_HHMM.dump.gpg` (permission 600). Isi database dialirkan langsung ke GPG, jadi tidak pernah ada dump tanpa enkripsi di disk.
- Retensi otomatis: harian 14 hari; backup tanggal 1 disimpan 12 bulan.
- Bila backup gagal, exit code ≠ 0, tidak ada file sisa, dan pesan "GAGAL" tercatat di log/syslog (`prism-backup`).

### 6.3 Uji restore (lakukan sekali setelah instalasi, lalu tiap 3 bulan)

Di mesin yang memegang kunci privat (impor sementara dengan `gpg --import prism-backup-PRIVATE.asc`; hapus lagi setelah selesai):

```bash
deploy/restore.sh /var/backups/prism/prism_<tanggal>.dump.gpg prism_uji_restore
# membandingkan jumlah baris audit_logs, pernyataan_unduhan, dataset_baris, users
docker compose exec db psql -U prism -d postgres -c "DROP DATABASE prism_uji_restore"
```

### 6.4 Restore sungguhan (database rusak/hilang)

```bash
deploy/restore.sh /var/backups/prism/prism_<tanggal>.dump.gpg --utama --ya
```

App & scheduler dihentikan selama restore, lalu dinyalakan lagi. Data setelah waktu backup hilang. Catat kejadian ini dan beri tahu Admin HR.

---

## 7. Operasional & keadaan darurat

| Kebutuhan | Perintah |
|---|---|
| Status & kesehatan | `docker compose ps` |
| Log aplikasi (error, ringkasan scheduler) | `docker compose logs -f app scheduler` |
| v3: impor latar (file banyak sheet) | `docker compose logs -f worker`; impor yang macet/gagal tampil di halaman dataset dan bisa diulang Admin HR |
| Cari error dari laporan pengguna | Ambil `rid=` dari `docker compose logs nginx`, lalu `docker compose logs app \| grep <rid>` |
| **Admin HR terakhir lupa password (EC-38)** | `docker compose exec app php artisan prism:reset-admin <email-admin>`. Password sementara diketik di prompt tersembunyi, wajib diganti saat login, dan tercatat di audit (`password_direset`, aktor sistem). |
| Jalankan tugas terjadwal manual | `docker compose exec scheduler php artisan prism:kedaluwarsakan-akses` / `prism:bersihkan-unggahan` |
| Restart satu layanan | `docker compose restart app` (sesi pengguna tetap berlaku) |

Hal yang **tidak** boleh dilakukan:
- Membuka port PostgreSQL ke luar.
- Menyalin file data pegawai (`.xlsx`) ke luar server.
- Menyimpan kunci privat GPG di server.
- Menyalakan `APP_DEBUG=true` di produksi.

---

## 8. Verifikasi setelah deploy

Centang di server tujuan. Hasil uji di Docker Desktop (2026-11-06) dicantumkan sebagai pembanding.

| Uji | Cara | Harapan | Docker Desktop |
|---|---|---|---|
| Semua sehat | `docker compose ps` | 5 service `healthy` (v3: + `worker`) | ✓ (4 service, v1) · `worker` belum diuji |
| v2: rantai audit | `docker compose exec scheduler php artisan prism:verifikasi-audit` | "Rantai utuh." | belum |
| TEST-123 | `curl -sI http://<host>/rekap` | `301` ke `https://<host>/rekap` | ✓ |
| TEST-124 | Buka `https://<host>/data-saya` lalu tekan F5 | Halaman aplikasi, bukan 404 | ✓ |
| TEST-133 | `curl -skI https://<host>/` | Ada `Strict-Transport-Security`, `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, `Content-Security-Policy`; `Server: nginx` tanpa versi | ✓ |
| Cookie | DevTools → Application → Cookies | `prism-session`: Secure, HttpOnly, SameSite=Lax | ✓ |
| TEST-125 | Login, `docker compose restart app`, muat ulang | Tetap login | ✓ |
| TEST-129 | `docker compose stop db`, tunggu ±1 menit, `docker compose ps` | `app` unhealthy; setelah `start db` kembali healthy | ✓ |
| Halaman pemeliharaan | `docker compose stop app`, buka aplikasi | Halaman "PRISM sedang dalam pemeliharaan"; nyalakan lagi | ✓ |
| **IP klien asli** | Login dari komputer lain, lihat Audit Log | IP = IP komputer itu, bukan 172.x/10.x. Bila 172.x: ada proxy (S-09) atau Docker memakai userland-proxy. Isi `TRUSTED_PROXIES` / periksa konfigurasi Docker. | (172.21.0.1 — perilaku Docker Desktop) |
| **`/up` tertutup dari luar** | Dari komputer lain: `curl -sk -o /dev/null -w '%{http_code}' https://<host>/up` | `403` | (200 — perilaku Docker Desktop, sama sebabnya dengan baris di atas) |
| TEST-126…128 | §6.3 | Backup `.gpg`, restore jumlah baris sama | ✓ |
| Uji asap fungsi | Unggah file dummy → impor → terbit → beri akses → login PIC → unduh | Sukses; file `.xlsx` punya sheet "Keterangan" | ✓ (impor 3.000×132: 21 s; unduh 18 kolom: 1,5 s) |
| TEST-132 (NFR-P05) | 10 unduhan bersamaan (mis. 10 tab PIC klik unduh bersamaan) | Semua berhasil, tidak ada file sisa di `storage/app/private/ekspor` | ✓ 10/10 HTTP 200 dalam 2,3 s (paket 18 kolom, 3.000 baris); 30 pengguna aktif belum diuji |
| UAT | [docs/UAT.md](UAT.md) bersama Admin HR | Ditandatangani | belum |

---

## 9. Uji di laptop (Docker Desktop)

Untuk mencoba stack produksi tanpa server. Port 80/443 laptop sering sudah dipakai (mis. Laravel Herd), jadi Nginx dibuka di 8080/8443.

```bash
cd D:/prism                                   # Git Bash
deploy/buat-sertifikat-uji.sh                 # deploy/certs/prism.{crt,key}
cp deploy/.env.compose.example .env           # isi POSTGRES_PASSWORD, PRISM_BACKUP_DIR=./deploy/backup-uji
cp deploy/.env.production.example backend.env # APP_URL=https://localhost:8443, SANCTUM_STATEFUL_DOMAINS=localhost:8443, admin awal
alias dc='docker compose -f docker-compose.yml -f docker-compose.dev.yml'
dc build && dc up -d db
dc run --rm --no-deps app php artisan key:generate --show   # → APP_KEY di backend.env
dc run --rm app php artisan migrate --force && dc run --rm app php artisan db:seed --force
dc up -d                                      # buka https://localhost:8443
```

Catatan:
- Database di container terpisah dari database `prism` lokal (Herd/PostgreSQL Windows).
- Port 5432 di laptop tetap milik PostgreSQL lokal; container DB tidak dibuka ke host.
- Hapus semuanya: `dc down -v` (menghapus volume database container).

---

## 10. Pemecahan masalah

| Gejala | Penyebab & solusi |
|---|---|
| `app` tidak pernah healthy, log "APP_KEY kosong" | Isi `APP_KEY` di `backend.env` (§3.3), lalu `docker compose up -d`. |
| Login berhasil tetapi permintaan berikutnya 401/419 | `SANCTUM_STATEFUL_DOMAINS` tidak sama persis dengan host (+ port) yang dibuka di browser, atau situs dibuka lewat HTTP (cookie `Secure`). |
| Unggah gagal "terlalu besar" | Batas 20 MB (aplikasi) / 25 MB (Nginx & PHP). File bulanan normal ±3 MB. |
| `exec /usr/local/bin/prism-entrypoint: no such file` / `^M` | Skrip ter-checkout dengan CRLF. Repo memakai `.gitattributes`; jalankan `git rm --cached -r . && git reset --hard`, lalu build ulang. |
| Nginx gagal start "cannot load certificate" | Path `TLS_CERT_PATH`/`TLS_KEY_PATH` di `.env` salah atau file tidak terbaca. |
| Backup gagal "No public key" | Kunci publik GPG belum diimpor untuk user yang menjalankan cron (§6.1). |
| Log scheduler kosong | `LOG_LEVEL` harus `notice` atau lebih rendah. Ringkasan per run tercatat di `docker compose logs scheduler`. |
