# PRISM — Personnel Records Information Sharing & Management

Aplikasi internal PLN Pusat untuk mengelola data pegawai (unggah Excel bulanan) dan membagikannya ke divisi secara terkontrol: tiap divisi hanya menerima kolom sesuai kewenangannya, setiap unduhan wajib pernyataan kerahasiaan, dan semua aktivitas tercatat di audit log.

- **Spesifikasi lengkap:** [docs/PRD.md](docs/PRD.md) — requirement, data model, API, urutan task, status progres (bagian 31).
- **Struktur:** monorepo — `backend/` (Laravel, REST API JSON saja) dan `frontend/` (React + Vite). Tidak ada layanan Python sejak v4.
- **Addendum v2 (menunggu persetujuan atasan):** permintaan data, filter baris & kolom tersamar, gerbang kualitas data, notifikasi in-app, katalog, ringkasan agregat, rantai hash audit, penanda anomali.
- **Addendum v4 ([PRD Bagian 39](docs/PRD.md)):** layanan ML & enkripsi file dihapus. Permintaan PIC ditulis dengan kata-kata sendiri lalu dicocokkan otomatis (fuzzy, tahan salah ketik & singkatan) menjadi saran untuk Admin HR; PIC tidak pernah melihat daftar kolom di luar haknya. Saran "mirip dengan…" untuk judul kolom & nama sheet baru saat unggah.
- **Addendum v5 ([PRD Bagian 40](docs/PRD.md)):** file Excel apa saja — bukan hanya data pegawai, mis. rekap LHKPN bulanan. Beberapa file boleh terbit untuk periode yang sama selama jenis datanya berbeda; file hanya dibagikan ke divisi yang berhak atas kolomnya.
- **Deployment (server / Docker Desktop):** [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) — asumsi server, instalasi, pembaruan, backup & restore. README ini untuk pengembangan lokal.
- **Uji coba online gratis (Vercel + Railway + Supabase):** [docs/DEPLOYMENT-RAILWAY-VERCEL.md](docs/DEPLOYMENT-RAILWAY-VERCEL.md) — React + reverse proxy API di Vercel, Laravel + worker di Railway, PostgreSQL di Supabase. Data dummy saja.
- **UAT:** [docs/UAT.md](docs/UAT.md).

> ⚠️ **Data pegawai asli tidak boleh masuk repository**, issue, atau materi desain. Gunakan data dummy. File `*.xlsx`, `*.xls`, `*.csv`, `.env`, dan `.env.testing` sudah di-`.gitignore` — tetap cek `git status` sebelum commit/push.

---

## Cara cepat: satu perintah

Setelah prasyarat (§1) terpasang, database dibuat (§2), dan `backend/.env` diisi (§3), cukup jalankan dari **folder utama proyek**:

```bash
npm start
```

Perintah ini menyiapkan sendiri yang belum ada, lalu menyalakan backend, antrean impor (queue worker), dan frontend sekaligus dan membuka
browser ke http://localhost:5173. Persiapan yang dilakukan otomatis: `composer install`, `npm install` frontend, `APP_KEY`,
migrasi tertunda, dan data awal bila database masih kosong. Jalankan pertama kali butuh beberapa menit; berikutnya siap dalam hitungan detik.
**Ctrl+C** menghentikan semuanya. Antrean impor dibutuhkan untuk file Excel besar (≥ 1 MB, biasanya file bulanan berisi
banyak sheet): file itu diimpor di latar belakang dan progresnya tampil per sheet di halaman dataset. Tidak perlu `npm install` di folder utama — peluncur ini tanpa dependensi.

| Perintah | Fungsi |
|---|---|
| `npm start` | jalankan semua layanan (`npm start -- --no-open` agar browser tidak dibuka otomatis) |
| `npm run demo` | **kosongkan** database lokal lalu isi data demo fiktif (§4b); minta konfirmasi ketik `YA` |

Langkah manual per layanan di §3–§4 tetap berlaku bila Anda ingin menjalankannya terpisah.

---

## 1. Prasyarat

| Perangkat | Versi minimum | Versi yang sudah diuji |
|---|---|---|
| PHP | **8.5.12** (wajib, sudah dipatch CVE-2026-109618/109619) | 8.5.12 |
| Composer | 2.x | 2.10.3 |
| PostgreSQL | 17 | 18.6 |
| Node.js | 22 | 24.21 |
| npm | 10 | 11.19 |
| Git | — | 2.56 |

Ekstensi PHP yang dibutuhkan: `pdo_pgsql`, `mbstring`, `openssl`, `fileinfo`. Di Windows, [Laravel Herd](https://herd.laravel.com) sudah menyediakan PHP + Composer.

**PostgreSQL wajib** — SQLite tidak didukung (aplikasi memakai JSONB, partial index, dan trigger PostgreSQL).

---

## 2. Database

Buat dua database (lewat pgAdmin atau `psql`):

```sql
CREATE DATABASE prism;       -- untuk aplikasi saat development
CREATE DATABASE prism_test;  -- khusus test otomatis (isinya dikosongkan setiap test)
```

> Jangan pernah mengarahkan test ke database `prism`. Test `DatabaseTestEnvironmentTest` akan gagal bila itu terjadi, sebagai pengaman.

---

## 3. Backend (Laravel)

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
```

Edit `backend/.env`, isi minimal:

| Variabel | Isi |
|---|---|
| `DB_USERNAME`, `DB_PASSWORD` | user PostgreSQL lokal Anda |
| `PRISM_ADMIN_EMAIL`, `PRISM_ADMIN_PASSWORD` | akun Admin HR pertama yang dibuat seeder |

Lalu buat tabel, isi data awal (entitas PLN Pusat, 89 divisi, akun Admin HR, 132 kolom Master Kolom, pernyataan kerahasiaan versi 1), dan jalankan server:

```bash
php artisan migrate --seed
php artisan serve        # API di http://127.0.0.1:8000 — bukan untuk dibuka di browser (halaman / memang 404)
```

Database yang sudah berjalan bisa menambah data awal per bagian, mis. Master Kolom saja:
`php artisan db:seed --class=MasterKolomSeeder`. Aman dijalankan berulang — kolom yang sudah ada (termasuk yang sudah diubah Admin HR) tidak disentuh.

> Backend hanya API: aset frontend skeleton Laravel (`resources/js`, `vite.config.js`, `package.json`) dan skrip `composer setup`/`composer dev` sudah dihapus. Frontend dijalankan dari folder `frontend/`. Folder `backend/node_modules` sisa instalasi lama (bila ada) boleh dihapus.

---

## 4. Frontend (React + Vite)

Di terminal lain:

```bash
cd frontend
npm install
npm run dev              # http://localhost:5173
```

Buka **http://localhost:5173** dan login dengan `PRISM_ADMIN_EMAIL` / `PRISM_ADMIN_PASSWORD`.
Vite meneruskan request `/api` dan `/sanctum` ke `http://127.0.0.1:8000`, jadi backend harus berjalan juga. Frontend tidak membutuhkan file `.env`.

---

## 4b. Data demo (opsional, untuk presentasi & uji manual)

Database baru memang kosong, jadi Dashboard menampilkan 0. Untuk mengisinya dengan **±1 tahun** riwayat pemakaian **fiktif**:

- 12 dataset bulanan (±1.500 pegawai, ada pensiun & pegawai baru tiap bulan) + 1 salah unggah yang **ditarik** lalu diganti + 1 revisi yang tertahan gerbang kualitas;
- setiap file bulanan berisi **11 sheet** seperti ekspor SAP: Data Pegawai, Riwayat Jabatan, Riwayat Pendidikan, Diklat, Keluarga,
  Penilaian Kinerja, Cuti, Penghargaan, Sertifikasi (baru muncul pertengahan tahun), Referensi Unit (tanpa NIP), dan satu sheet
  catatan kosong. Sheet "Diklat" berganti nama menjadi "Riwayat Diklat" di tengah tahun dan disamakan lewat keputusan Admin;
  beberapa divisi mendapat kolom dari sheet-sheet ini sehingga file unduhannya berisi beberapa sheet;
- 18 divisi, 21 PIC — divisi bergabung bertahap sepanjang tahun, satu PIC berganti (akun lama dinonaktifkan), satu akses **dicabut** lalu diaktifkan kembali, satu paket kolom diubah;
- ±200 unduhan berpernyataan (termasuk unduhan dengan kolom dipersempit), pernyataan kerahasiaan **versi 2** di tengah tahun;
- 8 permintaan data (disetujui, ditolak, menunggu, dibatalkan), anomali, notifikasi, kamus istilah, dan ±800 baris audit log;
- v5: satu file **Rekap LHKPN** (bukan data pegawai) untuk periode terakhir, dibagikan hanya ke Divisi Kepatuhan (`yudi.hartono@contoh.test`).

```bash
npm run demo          # dari folder utama
```

Atau manual:

```bash
cd backend
php artisan migrate:fresh --seed      # MENGHAPUS seluruh isi database lokal
php artisan prism:data-demo           # ±6 menit; opsi --bulan=12 (lama riwayat, 3–24), --baris=1500 (pegawai per bulan)
```

**Mengunduh data:** tombol **Unduh** hanya ada untuk akun **PIC divisi** (menu *Dataset Tersedia*) — Admin HR memang tidak
punya tombol unduh karena sudah memegang file sumbernya (PRD NG-10). Coba login sebagai `siti.rahmawati@contoh.test`
(unduhannya berisi sheet Data Pegawai, Keluarga, dan Cuti) atau `rizky.ramadhan@contoh.test` (Diklat, Pendidikan, Sertifikasi).

**File Excel fiktif:** semua file yang diunggah demo disalin ke folder `data-demo/` di folder utama proyek (diabaikan Git),
ditambah `Data Pegawai Desember 2026.xlsx` yang **belum** diunggah — pakai untuk mencoba alur Admin HR: *Dataset → Unggah Data*
→ periode Desember 2026 → Lanjut → Terbitkan, lalu login sebagai PIC dan unduh data barunya.

**Cara login:** buka http://localhost:5173 (bukan :8000), lalu masuk dengan salah satu akun berikut.
Daftar yang sama juga dicetak di terminal saat `prism:data-demo` selesai.

| Peran | Email | Password | Yang bisa dilihat |
|---|---|---|---|
| Admin HR | nilai `PRISM_ADMIN_EMAIL` di `backend/.env` | nilai `PRISM_ADMIN_PASSWORD` | semua menu: dataset, akses, kotak permintaan, anomali |
| Admin HR | `rina.kartikasari@contoh.test` | `DemoPrism2026!` | sama seperti di atas |
| Pimpinan | `bambang.wicaksono@contoh.test` | `DemoPrism2026!` | rekap & riwayat (hanya lihat) |
| PIC Pelayanan HC | `siti.rahmawati@contoh.test` | `DemoPrism2026!` | data divisinya, ada 2 unduhan bertanda anomali |
| PIC Kepatuhan | `yudi.hartono@contoh.test` | `DemoPrism2026!` | permintaan LHKPN (disetujui) & perpanjangan (menunggu) |
| PIC Pengadaan | `agus.setiawan@contoh.test` | `DemoPrism2026!` | belum punya akses; permintaannya menunggu keputusan Admin |

Akun PIC lain: `andi.prasetyo`, `maya.lestari`, `rizky.ramadhan`, `arif.wibowo`, `hendra.gunawan`, `fajar.nugroho`,
`lina.marlina`, `teguh.santoso`, `putri.handayani`, `dimas.saputra`, `bayu.firmansyah`, `ratna.sari`, `desi.kurniawati`,
`wulan.permata`, `irfan.hakim`, `sari.wulandari`, `galih.pratama` (semuanya `@contoh.test`, password `DemoPrism2026!`;
`nur.aisyah` sengaja dinonaktifkan karena pindah tugas), dan Pimpinan
`dewi.anggraini@contoh.test`. Untuk berganti peran, klik nama di pojok kanan atas → Keluar, lalu login dengan akun lain.
Semua langkah melewati API aplikasi, sehingga audit log, rantai hash, dan bukti unduhan terbentuk seperti pemakaian sungguhan.
Command menolak berjalan di production dan di database yang sudah berisi dataset. NIP `9X…ZZ`, NIK berawalan `99`, dan nama
pegawai semuanya fiktif.

---

## 5. Menjalankan test

### Backend (Pest, di database `prism_test`)

Sekali saja, siapkan konfigurasi test:

```bash
cd backend
cp .env.testing.example .env.testing
php artisan key:generate --show   # salin hasilnya ke APP_KEY di .env.testing
```

Isi `DB_USERNAME` dan `DB_PASSWORD` di `backend/.env.testing` (file ini tidak di-commit — password tidak pernah ditulis di `phpunit.xml`). Lalu:

```bash
php artisan test --compact          # semua test
vendor/bin/pint --dirty             # rapikan format kode PHP yang berubah
```

### Frontend (Vitest)

```bash
cd frontend
npm run test     # test komponen & service
npm run lint     # ESLint
npm run build    # memastikan aplikasi bisa di-build
```

---

## 6. Cara kerja pengembangan

- Pekerjaan mengikuti task di [docs/PRD.md](docs/PRD.md) bagian 29–30, satu task per commit dengan pesan `TASK-xxx: ringkasan singkat`; perubahan dokumen memakai awalan `docs:`.
- Sebelum commit: semua test lulus, `npm run lint` tanpa error, Pint bersih.
- Perubahan struktur database selalu lewat **migration baru** — migration yang sudah di-commit tidak diedit.

---

## 7. Masalah yang pernah terjadi

| Gejala | Penyebab & solusi |
|---|---|
| File baru (mis. test) tiba-tiba hilang dari folder, dan membuat ulang dengan nama yang sama ditolak *"Access is denied"* | Dikarantina antivirus (AVG/Avast sering salah mendeteksi file PHP). Cek karantina antivirus, lalu tambahkan pengecualian untuk folder proyek. Commit file baru sesegera mungkin agar bisa dipulihkan dengan `git checkout`. |
| Test gagal `fe_sendauth: no password supplied` | `DB_PASSWORD` di `backend/.env.testing` belum diisi. |
| Test gagal `Database file at path [prism_test] does not exist` | Perintah artisan dijalankan dengan `APP_ENV=testing` di luar PHPUnit; tambahkan juga `DB_CONNECTION=pgsql`, atau cukup jalankan lewat `php artisan test`. |
| Login selalu gagal walau email & password benar | Sesi hanya berjalan untuk alamat frontend yang terdaftar di `SANCTUM_STATEFUL_DOMAINS` (`backend/.env`, default `localhost:5173`). Buka aplikasi lewat alamat yang sama persis, mis. `http://localhost:5173`, bukan `127.0.0.1:5173`. |
| Pesan validasi tampil seperti `validation.required` | `APP_FALLBACK_LOCALE` harus `en` di `backend/.env`. |
| Unggah dataset gagal 422 dengan pesan "gagal diunggah", "folder temp penuh atau tidak dapat ditulis", atau (frontend lama) *"Request failed with status code 422"* | PHP tidak bisa menyimpan file unggahan sementara. Di Windows, `php artisan serve` **tidak meneruskan variabel `TEMP`** ke proses PHP, jadi `upload_tmp_dir` harus diisi eksplisit di `php.ini` (Herd: `C:\Users\<user>\.config\herd\bin\php85\php.ini`), mis. `upload_tmp_dir = "C:\Users\<user>\AppData\Local\Temp"`, ke folder yang ada & cukup ruang. Restart Herd / `php artisan serve` setelah mengubah. |
| Unggah dataset ditolak "melebihi batas unggah PHP (2M)" / file bulanan ±2–3 MB gagal | Default PHP `upload_max_filesize=2M` dan `post_max_size=8M`. Ubah di `php.ini` menjadi `upload_max_filesize = 110M` dan `post_max_size = 110M` (v3 mengizinkan file s.d. 100 MB), lalu restart. Server produksi memakai `deploy/php/php.ini` (TASK-056). |
| Admin HR lupa password (tidak ada fitur lupa password via email) | Dari server/terminal: `cd backend && php artisan prism:reset-admin email@admin`, lalu ketik password sementara di prompt (tidak terlihat). Admin wajib menggantinya saat login berikutnya; tercatat di audit log sebagai aksi system. |
