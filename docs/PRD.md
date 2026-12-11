# PRD — PRISM (Personnel Records Information Sharing & Management)

> Dokumen ini adalah kontrak implementasi. Setiap requirement mempunyai ID stabil (FR-, BR-, NFR-, API-, SCR-, TASK-, TEST-).
> Label sumber dipakai konsisten:
> - **[USER]** = requirement/keputusan dari pemilik project (prompt + keputusan yang sudah ditetapkan).
> - **[ASUMSI]** = asumsi penyusun PRD; tercatat di Bagian 7.
> - **[REKOMENDASI]** = saran teknis penyusun PRD yang diadopsi ke spesifikasi; boleh ditolak pemilik project.
>
> Bila suatu kalimat tidak berlabel, ia merupakan penjabaran teknis langsung dari requirement [USER].

---

## 1. DOCUMENT INFORMATION

| Item | Nilai |
|---|---|
| Project name | PRISM — Personnel Records Information Sharing & Management |
| Document version | 2.0 (addendum v2 — Bagian 37) |
| Status | Disetujui sebagian oleh pembimbing lapangan (mentor) — sisa pertanyaan terbuka di Bagian 34 |
| Last updated | 2026-10-30 |
| Repository | `prism/` (monorepo: `backend/` Laravel, `frontend/` React + Vite) — commit dasar `c557e4a`; boleh di-host di **GitHub private akun pribadi** (keputusan mentor 2026-10-30) |
| Intended audience | Developer (pemilik project), coding agent, pembimbing lapangan, desainer UI/UX (Bagian 15.7), QA, admin server |

### 1.1 Riwayat revisi

| Versi | Tanggal | Perubahan |
|---|---|---|
| 1.0 | 2026-10-28 | Draf awal. |
| 1.1 | 2026-10-30 | Jawaban mentor: A-03, A-08, A-17, A-18 **disetujui**. A-04 **diganti** — Pimpinan dapat melihat & mengunduh data seperti PIC (wajib tujuan + pernyataan, tercatat); kolom untuk Pimpinan menunggu **OQ-11** (FR-065 baru, status Blocked). Teks pernyataan v1 dari mentor (Lampiran C, OQ-01 selesai). OQ-06 selesai (klasifikasi konservatif dipertahankan). OQ-02/OQ-03: belum ada server → aplikasi dijalankan lokal, **Phase 11 ditunda**. Draf kode 89 divisi untuk direview (Lampiran A.1, **OQ-12**, belum diisi ke DB). Repo GitHub private akun pribadi diizinkan (Bagian 28, R-18). Progres: TASK-001…TASK-004 selesai. |
| 1.1.1 | 2026-10-30 | Kode 89 divisi **disetujui** pemilik project dengan 10 perubahan (#19, #26, #34, #49, #62, #65, #66, #78, #85, #89) — Lampiran A.1; OQ-12 ditutup; TASK-065 tidak lagi Blocked (dikerjakan sesuai urutan, kode belum diisi ke DB). |
| 1.1.2 | 2026-11-09 | Pratinjau isi baris dataset (FR-043 sebagian, API-044, BR-062, SCR-11 bagian 4) **dihapus** agar sederhana; Admin HR sudah memegang file aslinya. Ringkasan validasi & pemetaan kolom tetap ada. A-11 diperbarui. |
| 1.1.3 | 2026-11-09 | **Keputusan Pak Toro:** paket kolom melekat di setiap akses divisi, jadi mengubah kolom satu divisi tidak pernah ikut mengubah divisi lain. Menu paket terpisah dihapus; menu Pemberian Akses menjadi **Akses Divisi** (EN: Division Access) dan tabel, form, serta salin paket diganti (FR-030, FR-050…FR-052, FR-054, SCR-12, SCR-13). Maksimal 1 recurring aktif per divisi dan 1 distribusi aktif per dataset per divisi (BR-042, BR-049). Akses yang dinonaktifkan bisa diaktifkan kembali sebagai baris baru (BR-047). Master Kolom mendapat **kategori** tema (FR-022). Migration ditulis langsung ke skema akhir karena aplikasi belum pernah di-deploy. |
| 1.1.4 | 2026-11-09 | Divisi di-seed langsung beserta kodenya, dan audit seeding cukup satu baris ringkasan `divisi_diseed` (bukan per divisi). Seeder lain tidak menulis audit. |
| 2.0 | 2026-12-03 | **Addendum v2 (Bagian 37)** atas keputusan pemilik project, menunggu persetujuan atasan: permintaan data + penafsir ML, filter baris & kolom tersamar, gerbang kualitas data, pemisahan tugas & retensi (opsional), notifikasi in-app, katalog, persempit/template/ringkasan/enkripsi unduhan, rantai hash audit, penanda anomali, pratinjau dampak. BR-042/BR-049 dikecualikan untuk akses hasil permintaan (BR-125). |

---

## 2. EXECUTIVE SUMMARY

**Apa yang dibuat.** PRISM adalah web app internal PLN Pusat untuk mengelola data raw pegawai (hasil ekspor Excel bulanan, ±3.000 baris × ±132 kolom) dan mendistribusikannya ke ±89 divisi secara terkontrol: setiap divisi hanya menerima kolom yang menjadi kewenangannya.

**Pengguna.** (1) Admin HR/Kepegawaian — pemilik data raw dan pengatur kewenangan; (2) PIC divisi — penerima data; (3) Pimpinan — melihat rekap dan aktivitas, serta dapat mengunduh data dengan pernyataan & tujuan penggunaan yang sama seperti PIC (v1.1; cakupan kolom menunggu OQ-11). Pegawai umum bukan pengguna.

**Masalah.** Distribusi saat ini manual lewat email/WhatsApp: lambat dan berulang, divisi menerima kolom pribadi yang tidak diperlukan, tidak ada jejak siapa mengunduh apa untuk tujuan apa, dan tidak ada bukti komitmen penerima menjaga data pribadi (UU No. 27 Tahun 2022 tentang Pelindungan Data Pribadi / UU PDP).

**Bentuk solusi.**
1. Admin HR mengunggah file Excel bulanan. Sistem mencocokkan header file dengan **Master Kolom** (nama resmi + alias). Kolom baru dan kolom hilang ditinjau sebelum impor.
2. Kewenangan diatur **sekali** oleh Admin HR: **Paket Kolom** (kumpulan kolom) diberikan ke satu/banyak divisi dengan mode **recurring** (otomatis tiap dataset baru) atau **sekali** (satu dataset).
3. Saat dataset diterbitkan, sistem otomatis membuat **distribusi** untuk setiap pemberian akses recurring yang aktif; masing-masing berlaku **7 hari**.
4. PIC divisi mengunduh file XLSX berisi **seluruh baris** tetapi **hanya kolom paketnya**. Setiap unduhan wajib didahului **pernyataan kerahasiaan berversi** + **tujuan penggunaan yang diketik manual**; bukti tersimpan dan terhubung ke audit log.
5. Semua aksi penting masuk **audit log append-only**; Pimpinan melihat rekap per divisi dan per individu.

**Value utama.** Distribusi bulanan yang tadinya berhari-hari menjadi satu kali unggah + terbit; minimisasi data per divisi; akuntabilitas per individu; satu sumber data terpercaya.

**Arsitektur.** Monolith sederhana: React SPA (Vite build, disajikan Nginx) + Laravel REST API (Sanctum SPA cookie session) + PostgreSQL (baris pegawai di JSONB) + container scheduler. Semua berjalan di satu VPS Ubuntu via Docker Compose. Tanpa Redis, tanpa message queue, tanpa layanan berbayar.

---

## 3. BACKGROUND & PROBLEM STATEMENT

### 3.1 Kondisi saat ini [USER]
- Data pegawai bersumber dari ekspor sistem kepegawaian dalam bentuk Excel (contoh September 2026: 132 kolom).
- Divisi yang memerlukan data meminta ke Admin HR; Admin HR memotong/menyalin Excel secara manual lalu mengirim via email/WhatsApp.
- Struktur kolom file berubah dari bulan ke bulan (kolom baru, nama kolom berganti).

### 3.2 Pain point [USER]
| # | Pain point | Dampak |
|---|---|---|
| P1 | Permintaan & pengiriman data manual dan berulang tiap bulan | Lambat; beban kerja Admin HR tinggi |
| P2 | Tidak ada kontrol kewenangan kolom | Divisi menerima No KTP, NPWP, rekening, alamat, dsb. yang tidak diperlukan → pelanggaran prinsip minimisasi UU PDP |
| P3 | Tidak ada jejak audit | Tidak dapat menjawab "siapa mengunduh data apa, kapan, untuk apa" saat insiden |
| P4 | Tidak ada bukti komitmen penerima | Organisasi tidak punya dasar akuntabilitas bila data bocor |

### 3.3 Mengapa aplikasi diperlukan
Email/WhatsApp tidak dapat menegakkan pembatasan kolom, masa berlaku, maupun pencatatan. Diperlukan satu titik distribusi yang menegakkan kewenangan di server dan mencatat setiap akses.

### 3.4 Konsekuensi bila tidak diselesaikan
- Risiko kebocoran data pribadi dan sanksi UU PDP (administratif/pidana) bagi organisasi.
- Data beredar dalam banyak versi (tidak ada single source of truth).
- Investigasi insiden tidak mungkin dilakukan karena tidak ada log.

### 3.5 Temuan inspeksi repository (commit `c557e4a`, 2026-10-28)

| Area | Temuan | Tindak lanjut |
|---|---|---|
| README | Root tidak punya README; `backend/README.md` & `frontend/README.md` masih boilerplate Laravel/Vite. | TASK-011 |
| Backend deps (`composer.json`) | Laravel **13.39.0**, Sanctum 4.3.3, Pest 5.3.4, Pint, Boost/Pail/Pao (dev). Constraint `"php": "^8.3"` — belum mengunci ≥ 8.5.12 walau PHP lokal 8.5.12. Laravel Excel belum terpasang. | TASK-001, TASK-028 |
| Frontend deps (`package.json`) | React 19.3, Vite 8.3, Tailwind 4.3 (`@tailwindcss/vite`), react-router-dom 7.18, axios 1.21, react-icons 5.7, ESLint 10. Belum ada i18n, belum ada test runner. | TASK-009, TASK-012 |
| Struktur | Sesuai konvensi [USER]: `components/`, `layouts/`, `pages/auth/`, `services/` (axios instance `api.js`, `authAPI.js`, `divisiAPI.js`). | dipertahankan |
| Env | `backend/.env.example` masih `DB_CONNECTION=sqlite`, `APP_LOCALE=en`, tanpa `PRISM_*` & `SANCTUM_STATEFUL_DOMAINS` (`.env` lokal sudah pgsql). `.env` di-gitignore. | TASK-002 |
| Migrations | `create_prism_core_tables`: `entitas`, `divisi` (UUID, unik `(entitas_id,nama)`, `kode` unik nullable, `direktorat_id` nullable), kolom `users.role/divisi_id/is_active`, `divisi_riwayat`, `audit_logs` (`metadata` json). `personal_access_tokens` & `password_reset_tokens` ada tetapi tidak dipakai. | dipertahankan; migration baru untuk tambahan |
| API routes | 8 endpoint (login, user, logout, divisi CRUD tanpa delete, riwayat) + `/up`. `GET /` web merender `welcome.blade.php` (bertentangan dengan "API JSON saja"). | TASK-004 |
| Auth | Sanctum SPA (`statefulApi()`), `Auth::attempt` dengan `is_active`, session regenerate, throttle `5,1` per IP, audit login/gagal/logout. `EnsureRole` cek `is_active` + role — tetapi route tanpa `role:` (`/user`, `/logout`) tidak memeriksa user aktif; divisi nonaktif belum dicek. | TASK-008 |
| Audit | `AuditLog::record()`; model menolak update/delete via event Eloquent — **tidak** melindungi dari query builder/raw SQL. | TASK-006 |
| Components | `Loading`, `LoadingSpinner`, `AlertBox`, `EmptyState`, `GenericTable`, `ErrorPage`, `ProtectedRoute`, `RoleGuard`; `MainLayout` memfilter menu per peran; `Divisi.jsx` mengikuti pola `dataForm`/`handleChange`. Interceptor axios menangani 401 tetapi tidak 419. | TASK-007 |
| Tests | Hanya `ExampleTest` bawaan (Feature menguji `GET /` Blade). `phpunit.xml` memakai SQLite in-memory; `RefreshDatabase` dikomentari di `tests/Pest.php`. Fitur yang ada belum diuji. Tidak ada test frontend. | TASK-003, TASK-005, TASK-009 |
| Docker/deploy | Belum ada Dockerfile, compose, konfigurasi Nginx, maupun skrip backup. Docker 29.7 tersedia di mesin dev. | Phase 11 |
| Data sensitif | Root `.gitignore` memblokir `*.xlsx/*.xls/*.csv`. | dipertahankan |
| Tooling AI | `backend/CLAUDE.md`/`AGENTS.md` (Laravel Boost guidelines), `.claude/`, `.kiro/` skills — dipertahankan; dikecualikan dari image production. | `.dockerignore` |

---

## 4. PRODUCT GOALS

### 4.1 Primary goals

**G-01 — Efisiensi distribusi** [USER prioritas 1]
- Metric: waktu dari file bulanan diterima Admin HR sampai seluruh divisi recurring dapat mengunduh.
- Target: ≤ 30 menit kerja Admin HR per bulan (unggah → tinjau pemetaan → terbit), tanpa pengiriman manual per divisi.

**G-02 — Minimisasi & keamanan data pribadi** [USER prioritas 2]
- Metric: persentase unduhan yang hanya berisi kolom dalam paket kolom divisi.
- Target: 100% (diverifikasi oleh test otomatis TEST-090/TEST-097 dan sampling manual `pernyataan_unduhan.kolom_diunduh`).

**G-03 — Bukti kepatuhan setiap unduhan** [USER prioritas 2]
- Metric: persentase event unduhan yang memiliki baris `pernyataan_unduhan` (user, divisi, dataset, versi pernyataan, tujuan, IP, waktu).
- Target: 100%; tidak ada jalur unduh tanpa pernyataan (TEST-091, TEST-095, TEST-098).

**G-04 — Single source of truth** [USER prioritas 3]
- Metric: jumlah dataset berstatus `terbit` per periode.
- Target: maksimal 1 per periode (ditegakkan oleh constraint DB, BR-034).

### 4.2 Secondary goals

**G-05 — Akuntabilitas & transparansi** [USER prioritas 4]
- Metric: Pimpinan dapat menjawab "divisi/PIC mana yang sudah mengunduh dataset X dan untuk tujuan apa" dari UI.
- Target: ≤ 3 klik dari menu Rekap; tanpa query manual ke DB.

**G-06 — Kedaluwarsa otomatis**
- Metric: distribusi yang masih dapat diunduh setelah `berlaku_sampai`.
- Target: 0 (penegakan saat request, tidak bergantung scheduler — BR-052).

**G-07 — Kemudahan operasi**
- Metric: developer baru dapat menjalankan aplikasi lokal hanya dari README.
- Target: setup lokal ≤ 30 menit; fresh deployment Docker ≤ 1 jam mengikuti `docs/DEPLOYMENT.md`.

---

## 5. NON-GOALS / OUT OF SCOPE

Hal berikut **tidak** dibuat di v1. Coding agent tidak boleh menambahkannya.

| # | Out of scope | Sumber |
|---|---|---|
| NG-01 | Payroll/penggajian, absensi/kehadiran, rekrutmen, portal self-service pegawai | [USER] |
| NG-02 | Integrasi/tarik data otomatis dari sistem kepegawaian (SAP/HRIS) | [USER] |
| NG-03 | Alur permintaan–persetujuan data per kasus oleh divisi | [USER] |
| NG-04 | Filter baris (per unit/wilayah/organisasi) — divisi selalu menerima seluruh baris dataset | [USER] |
| NG-05 | Lupa password via email, SMTP, notifikasi email/WA | [USER] |
| NG-06 | Mobile app / PWA / layout khusus mobile | [USER] |
| NG-07 | UI Direktorat dan multi-entitas (skema disiapkan, UI tidak) | [USER] |
| NG-08 | Mengedit nilai sel data pegawai di aplikasi (koreksi dilakukan di file sumber lalu unggah ulang) | [ASUMSI A-12] |
| NG-09 | Format unduhan selain XLSX (CSV/PDF) | [ASUMSI A-10] |
| NG-10 | Unduh data mentah (semua kolom) oleh Admin HR dari aplikasi — Admin HR sudah memegang file sumber | [ASUMSI A-11] |
| NG-11 | Hapus permanen divisi, user, audit log, pernyataan, dataset terbit | [USER] |
| NG-12 | SSO/LDAP/2FA | [ASUMSI A-15] |
| NG-13 | Enkripsi tingkat aplikasi untuk kolom data di DB (lihat Bagian 35) | [ASUMSI A-16] |
| NG-14 | Redis, message queue terpisah, microservices, Elasticsearch | Prinsip kesederhanaan |
| NG-15 | API publik untuk sistem lain | — |
| NG-16 | Penghapusan/purge otomatis dataset lama (retensi) — ditunda (Open Question OQ-05) | — |

---

## 6. TARGET USERS / PERSONAS

Nilai `users.role` di DB sudah ada: `admin_hr`, `pic_divisi`, `pimpinan`.

**Persona P-01**
- Role: `admin_hr` — Admin HR/Kepegawaian.
- Goals: menerbitkan data bulanan secepatnya; memastikan setiap divisi hanya menerima kolom yang benar; menjawab audit.
- Typical actions: unggah Excel bulanan, meninjau kolom baru/hilang, menerbitkan dataset; mengelola Master Kolom, Paket Kolom, Pemberian Akses, Divisi, akun user; reset password; melihat audit log & rekap.
- Permissions: semua konfigurasi; tidak dapat mengunduh data melalui alur PIC (tidak terikat divisi); tidak dapat menghapus audit log/pernyataan.
- Pain points: pekerjaan potong-kirim Excel berulang; struktur kolom berubah tiap bulan; tidak tahu siapa memegang data apa.

**Persona P-02**
- Role: `pic_divisi` — PIC/operator divisi (boleh lebih dari satu per divisi).
- Goals: mendapat data terbaru divisinya tanpa menunggu.
- Typical actions: login, membuka "Data Saya", mengisi tujuan penggunaan + menyetujui pernyataan, mengunduh XLSX; melihat riwayat unduhan divisinya; mengganti password.
- Permissions: hanya distribusi milik divisinya yang masih berlaku; tidak dapat melihat konfigurasi, divisi lain, audit log umum.
- Pain points: data datang terlambat; tidak jelas versi mana yang terbaru.

**Persona P-03**
- Role: `pimpinan` — Pimpinan/manajemen.
- Goals: memantau distribusi & kepatuhan.
- Typical actions: melihat Beranda/Rekap (per divisi & per individu), Audit Log, Riwayat Unduhan, Master Divisi (read-only); **mengunduh data** dengan tujuan penggunaan + pernyataan kerahasiaan (FR-065).
- Permissions: read-only untuk konfigurasi; **dapat mengunduh data** seperti PIC — wajib tujuan + pernyataan, tercatat di riwayat unduhan & audit [USER v1.1, A-04]. Kolom yang boleh diunduh: menunggu OQ-11. Tidak dapat pratinjau baris di layar Admin (API-044) — sama seperti PIC.
- Pain points: tidak ada visibilitas siapa memegang data pribadi pegawai.

**Aktor sistem `SYSTEM`** — scheduler Laravel (kedaluwarsa akses, pembersihan file sementara). Dicatat di audit log dengan `user_id = NULL` dan `metadata.aktor = "system"`.

---

## 7. ASSUMPTIONS

| ID | Assumption | Reason | Impact if wrong |
|---|---|---|---|
| A-01 | Masa 7 hari dihitung tepat 7×24 jam sejak `distribusi.tersedia_pada` (timestamp), bukan sampai akhir hari ke-7. | Paling sederhana dan tidak ambigu. Tampilan menunjukkan tanggal & jam WIB. | Ubah satu fungsi `DistribusiService::hitungBerlakuSampai()` + test. |
| A-02 | Dataset "tersedia bagi divisi" saat Admin HR menekan **Terbitkan**, bukan saat file diunggah. | Unggah memerlukan peninjauan pemetaan dulu; data belum boleh keluar sebelum ditinjau. | Distribusi perlu dibuat saat impor; ubah state model. |
| A-03 | ✅ **Disetujui mentor (2026-10-30).** Distribusi dataset lama tidak dicabut saat dataset baru terbit; masing-masing kedaluwarsa sendiri setelah 7 hari. | Keputusan [USER] hanya menyebut 7 hari per dataset; mencabut paksa bisa memutus pekerjaan divisi yang sedang berjalan. | Tambah langkah "cabut distribusi lama" saat terbit (satu query). |
| A-04 | ⚠️ **Diganti keputusan mentor (2026-10-30) — kini [USER].** Pimpinan dapat melihat & mengunduh data seperti PIC: wajib tujuan penggunaan + pernyataan kerahasiaan, tercatat di riwayat unduhan & audit log (FR-065). **Kolom untuk Pimpinan belum diputuskan → OQ-11** (opsi A: paket kolom khusus Pimpinan yang diatur Admin HR; opsi B: semua kolom). ~~Pimpinan tidak dapat melihat/mengunduh isi data.~~ | Keputusan mentor. | Bentuk teknis (model data, endpoint, UI) baru difinalkan setelah OQ-11 dijawab; tidak ada perubahan kode sebelum itu. |
| A-05 | Saat pemberian akses **recurring** dibuat dan sudah ada dataset `terbit` terbaru, divisi langsung mendapat distribusi untuk dataset terbaru itu (7 hari sejak saat pemberian). | Tanpa ini divisi baru menunggu sampai bulan berikutnya — bertentangan dengan G-01. | Distribusi pertama baru terjadi saat terbit berikutnya; hapus satu langkah di service. |
| A-06 | Pemberian akses **sekali** dibuat untuk dataset `terbit` tertentu; masa 7 hari dihitung sejak pemberian dibuat. | "Tersedia bagi divisi" = saat pemberian dibuat. | Ubah titik awal hitung. |
| A-07 | Header kolom berada di **baris 1** sheet **pertama**; data mulai baris 2. File format **.xlsx** saja, maks 20 MB, maks 20.000 baris, maks 300 kolom. | Sesuai file contoh; batas melindungi server. | Tambah opsi pilih sheet/baris header. |
| A-08 | ✅ **Disetujui mentor (2026-10-30).** Kolom kunci pegawai adalah **NIP**. File tanpa kolom yang terpetakan ke NIP ditolak. NIP kosong/duplikat → peringatan (bukan blokir). | NIP disebut di daftar kolom contoh; dibutuhkan untuk konsistensi data. Pemblokiran keras berisiko menghambat terbit bulanan. | Jadikan duplikat sebagai error yang memblokir impor. |
| A-09 | Perubahan paket kolom berlaku **langsung** pada unduhan berikutnya divisi pemiliknya, termasuk distribusi yang masih aktif (tidak di-snapshot per distribusi). Kolom yang benar-benar diunduh di-snapshot di `pernyataan_unduhan.kolom_diunduh`. | Penyempitan kewenangan harus segera efektif (keamanan); bukti tetap utuh lewat snapshot. | Snapshot daftar kolom di distribusi. |
| A-10 | Format unduhan hanya XLSX. | Penerima terbiasa Excel; menghindari CSV injection & masalah encoding. | Tambah exporter CSV. |
| A-11 | Tidak ada pratinjau isi baris dataset di UI (dihapus 2026-11-09) dan tidak ada tombol unduh data mentah. Admin HR memverifikasi impor lewat ringkasan validasi & pemetaan kolom. | File sumber sudah di tangan Admin HR; lebih sederhana. | Tambah endpoint unduh mentah + pernyataan. |
| A-12 | Nilai data tidak dapat diedit di aplikasi. | Single source of truth = file sumber. | Tambah fitur koreksi baris + audit before/after. |
| A-13 | PIC dari divisi **nonaktif** tidak dapat login; pemberian akses milik divisi nonaktif tidak menghasilkan distribusi baru. | Divisi nonaktif = tidak beroperasi. | Izinkan login read-only. |
| A-14 | Satu user `pic_divisi` terikat ke tepat satu divisi; `admin_hr` dan `pimpinan` tidak terikat divisi (`divisi_id = NULL`). | Sesuai skema `users.divisi_id` yang sudah ada. | Butuh tabel pivot user–divisi. |
| A-15 | Autentikasi cukup email + password + throttling; tanpa 2FA/SSO di v1. | [USER] menetapkan local account. | Tambah 2FA TOTP (lihat Future). |
| A-16 | Enkripsi data saat diam (at-rest) dipenuhi oleh enkripsi disk VPS (bila tersedia) + backup terenkripsi; tidak ada enkripsi kolom di aplikasi. | [USER] hanya mewajibkan transit + backup. Enkripsi kolom menambah kompleksitas rotasi kunci. | Tambah cast `encrypted:array` pada `dataset_baris.data`. |
| A-17 | ✅ **Disetujui mentor (2026-10-30).** Akun yang dibuat atau di-reset oleh Admin HR wajib mengganti password saat login berikutnya (`must_change_password`). Akun Admin HR hasil seeder juga. | Bila Admin HR mengetahui password PIC, pernyataan & audit per individu kehilangan nilai pembuktian (non-repudiation). | Hapus middleware wajib ganti password. |
| A-18 | ✅ **Disetujui mentor (2026-10-30).** Session idle timeout 30 menit (`SESSION_LIFETIME=30`). | Data pribadi; aktivitas apa pun memperpanjang sesi. | Ubah nilai env. |
| A-19 | Semua timestamp disimpan UTC; ditampilkan dalam WIB (Asia/Jakarta). | Standar; satu lokasi kantor. | Tambah preferensi zona waktu per user. |
| A-20 | Riwayat unduhan untuk PIC mencakup semua unduhan **divisinya** (termasuk PIC lain di divisi itu). | Tanggung jawab bersama dalam divisi; transparansi. | Batasi ke unduhan sendiri. |
| A-21 | Bahasa pilihan user disimpan di `localStorage` browser (bukan DB) dan dikirim via header `Accept-Language`. | Tidak sensitif; tidak perlu migrasi. | Tambah kolom `users.locale`. |
| A-22 | Pernyataan kerahasiaan dikelola sebagai teks dua bahasa per versi (ID & EN). **v1.1:** teks v1 Bahasa Indonesia ditetapkan mentor (Lampiran C, OQ-01 selesai); terjemahan English disusun penyusun PRD. | Keputusan mentor. | Ganti teks via versi baru (FR-062) tanpa ubah kode. |
| A-23 | Volume: ±100 akun aktif, puncak ±30 user bersamaan (hari terbit dataset). | 89 divisi × 1–2 PIC + admin + pimpinan. | Uji beban ulang; tambah worker php-fpm. |
| A-24 | Klasifikasi awal 132 kolom (Lampiran B PRD) adalah usulan; kolom yang maknanya belum jelas diklasifikasikan **sensitif** sampai dikonfirmasi Admin HR. **v1.1:** mentor memutuskan kolom tak jelas dibiarkan dengan klasifikasi konservatif ini (OQ-06 selesai). | Default aman. | Admin HR ubah klasifikasi via UI. |
| A-25 | File unggahan asli disimpan sementara di storage privat hanya sampai dataset `terbit` atau `dibatalkan`, lalu dihapus. Isi data tetap tersimpan di `dataset_baris`. | Minimisasi salinan data pribadi. | Simpan file asli permanen (butuh backup storage). |
| A-26 | Ketika kolom paket tidak ada di dataset tertentu (kolom hilang), kolom itu dihilangkan dari file unduhan (bukan kolom kosong) dan dicantumkan di modal unduh. | Menghindari kolom kosong yang menyesatkan. | Tampilkan kolom kosong. |

---

## 8. USER JOURNEYS

### J-01 — Login & wajib ganti password (semua peran)
Precondition: akun dibuat Admin HR (status aktif, `must_change_password = true`).
1. User membuka `/login`, mengisi email & password.
2. Sistem memvalidasi; sukses → sesi dibuat, audit `login`.
3. Karena `must_change_password = true`, frontend mengarahkan ke `/ganti-password`; semua API lain mengembalikan 403 `PASSWORD_HARUS_DIGANTI`.
4. User mengisi password lama, password baru, konfirmasi → sukses → diarahkan ke `/`.
Expected result: user masuk Beranda sesuai peran.
Alternative flow: `must_change_password = false` → langsung ke `/`.
Failure flow: password salah → pesan generik, audit `login_gagal`; >5 percobaan/menit → 429; akun nonaktif atau divisi nonaktif → pesan generik yang sama.

### J-02 — Admin HR menyiapkan kewenangan awal (sekali di awal)
Precondition: Master Divisi (89) & Master Kolom (132) sudah di-seed.
1. Admin HR meninjau klasifikasi kolom di `/kolom`, menyesuaikan bila perlu.
2. Admin HR membuka Akses Divisi dan menyiapkan daftar field yang dibutuhkan divisi (mis. 18 kolom untuk Divisi Komunikasi).
3. Admin HR membuat akun PIC tiap divisi di `/pengguna`.
4. Admin HR membuka `/pemberian-akses/baru`, memilih satu/banyak divisi, memilih mode `recurring`, mencentang field, simpan.
5. Bila sudah ada dataset terbit, divisi langsung mendapat distribusi 7 hari (A-05).
Expected result: pemberian akses tercatat; audit `akses_diberikan` per divisi.
Alternative: mode `sekali` → wajib memilih dataset terbit.
Failure: salah satu divisi sudah punya recurring aktif → seluruh permintaan ditolak (atomik, 409) dengan daftar divisi bermasalah; Admin menghapus centang divisi tersebut lalu menyimpan ulang (BR-043).

### J-03 — Admin HR mengunggah & menerbitkan dataset bulanan
Precondition: login sebagai Admin HR.
1. Buka `/dataset/unggah`, isi judul & periode (bulan-tahun), pilih file .xlsx, unggah.
2. Sistem membaca header, mencocokkan dengan Master Kolom, membuat dataset `draft`, menampilkan halaman detail: kolom dikenal (otomatis), kolom baru (perlu keputusan), kolom hilang (peringatan).
3. Untuk tiap kolom baru Admin memilih: *Daftarkan sebagai kolom baru* (isi nama & klasifikasi), *Nama baru dari kolom lama* (pilih kolom), atau *Abaikan*.
4. Admin klik **Konfirmasi & Impor** → sistem mengimpor baris, menampilkan ringkasan validasi (jumlah baris, NIP kosong, NIP duplikat, peringatan nilai) → status `siap`.
5. Admin memeriksa ringkasan validasi, lalu klik **Terbitkan** (konfirmasi).
6. Sistem: status `terbit`, file sementara dihapus, distribusi dibuat untuk semua pemberian akses recurring aktif (divisi aktif), audit `dataset_diterbitkan` (+jumlah distribusi).
Expected result: PIC divisi recurring melihat dataset di "Data Saya".
Alternative: Admin klik **Batalkan** pada `draft`/`siap` → status `dibatalkan`, baris impor dihapus, file sementara dihapus.
Failure: file bukan xlsx / terlalu besar / tanpa kolom NIP / header duplikat / sheet kosong → ditolak 422, tidak ada dataset dibuat. Impor gagal di tengah → transaksi di-rollback, dataset tetap `draft` dengan pesan kesalahan. Sudah ada dataset `terbit` untuk periode sama → Terbitkan ditolak 409 (Admin harus **Tarik** dataset lama dahulu).

### J-04 — PIC mengunduh data dengan pernyataan
Precondition: PIC aktif, divisi aktif, ada distribusi aktif dan belum lewat `berlaku_sampai`.
1. PIC membuka `/data-saya` → daftar distribusi: judul dataset, periode, paket, jumlah kolom, berlaku sampai, sisa waktu.
2. Klik **Unduh** → modal menampilkan teks pernyataan versi aktif (bahasa UI), daftar kolom yang akan diunduh, kolom paket yang tidak ada di dataset ini, textarea **Tujuan penggunaan** (kosong, wajib, 20–500 karakter), checkbox "Saya telah membaca dan menyetujui pernyataan".
3. Tombol **Setuju & Unduh** aktif hanya bila checkbox dicentang dan tujuan valid.
4. Sistem memvalidasi ulang kewenangan, membuat file XLSX, menyimpan `pernyataan_unduhan` + audit `data_diunduh`, mengirim file.
Expected result: file `PRISM_<periode>_<kode/slug divisi>_<timestamp>.xlsx` terunduh; muncul di Riwayat Unduhan.
Alternative: unduh ulang → ulangi langkah 2–4 (pernyataan baru setiap kali).
Failure: masa berlaku habis / dicabut → 410/403 dengan pesan, audit `unduh_ditolak`; versi pernyataan berubah saat modal terbuka → 409 `PERNYATAAN_BERUBAH`, modal memuat ulang teks; sesi habis → 401 → ke login.

### J-05 — Kedaluwarsa otomatis
Precondition: distribusi aktif dengan `berlaku_sampai` < sekarang.
1. Scheduler (tiap jam) mengubah status distribusi menjadi `kedaluwarsa`, audit `distribusi_kedaluwarsa` (aktor system).
2. Pemberian akses mode `sekali` yang distribusinya sudah kedaluwarsa → status `selesai`.
Expected result: "Data Saya" menampilkan distribusi itu sebagai kedaluwarsa (tanpa tombol unduh).
Failure: scheduler mati → unduhan tetap ditolak karena endpoint selalu memeriksa `berlaku_sampai` (BR-052); status tampil benar karena UI menghitung dari `berlaku_sampai`.

### J-06 — Admin HR mencabut akses
1. Di `/pemberian-akses`, Admin klik **Cabut** pada satu pemberian, mengisi alasan (wajib).
2. Pemberian → `dicabut`; semua distribusi aktifnya → `dicabut`; audit `akses_dicabut`.
Expected result: PIC tidak dapat lagi mengunduh; dataset baru tidak didistribusikan ke pemberian ini.

### J-07 — Admin HR menarik dataset yang salah
1. Di detail dataset `terbit`, Admin klik **Tarik**, isi alasan.
2. Dataset → `ditarik`; semua distribusinya → `dicabut`; pemberian `sekali` terkait → `selesai`; audit `dataset_ditarik`.
3. Admin mengunggah file koreksi untuk periode yang sama dan menerbitkannya → distribusi recurring baru dibuat.

### J-08 — Pimpinan memantau
1. Pimpinan membuka `/rekap` → pilih dataset (default terbaru) → tab **Per Divisi** (status distribusi, jumlah unduhan, PIC & waktu terakhir) dan **Per Individu** (jumlah unduhan per PIC dalam rentang tanggal).
2. Klik baris → ke `/riwayat-unduhan` terfilter (tujuan penggunaan, versi pernyataan, IP, waktu).
3. Untuk aktivitas lain → `/audit-log` dengan filter tanggal/aksi/user.
Failure: belum ada dataset terbit → empty state.

### J-09 — Admin HR mengelola user
1. `/pengguna` → tambah user (nama, email, peran, divisi bila PIC, password awal) → user wajib ganti password saat login.
2. Ubah peran/divisi, nonaktifkan, aktifkan, reset password (Admin mengetik password sementara; tidak ada email).
Failure: email sudah dipakai → 422; Admin menonaktifkan dirinya sendiri → 422 (BR-012); menonaktifkan Admin HR aktif terakhir → 422 (BR-013).

### J-10 — Admin HR mengubah nama divisi (sudah ada, dilengkapi UI riwayat)
1. `/divisi` → Ubah → simpan nama baru → `divisi_riwayat` bertambah.
2. Klik **Riwayat** → modal daftar perubahan (nama lama → baru, oleh, waktu).
3. Audit log & riwayat unduhan lama menampilkan nama divisi yang berlaku saat event (BR-006).

### J-11 — Admin HR merilis versi baru pernyataan
1. `/pernyataan` → lihat versi aktif → **Buat Versi Baru** → isi teks ID & EN → simpan.
2. Versi lama menjadi nonaktif; unduhan berikutnya memakai versi baru; bukti lama tetap menunjuk versi lama.

### J-12 — Pimpinan mengunduh data (v1.1 — sebagian menunggu OQ-11)
Precondition: Pimpinan aktif, `must_change_password = false`, ada dataset `terbit`.
1. Pimpinan membuka daftar data yang dapat diunduh (screen & sumber daftar mengikuti OQ-11).
2. Klik **Unduh** → modal pernyataan yang sama dengan PIC (SCR-15): teks pernyataan versi aktif, daftar kolom, tujuan penggunaan diketik manual (20–500 karakter), checkbox persetujuan.
3. Sistem mencatat `pernyataan_unduhan` + audit `data_diunduh` atas nama Pimpinan, lalu mengirim file XLSX.
Expected result: unduhan Pimpinan tampil di Riwayat Unduhan & Audit Log dengan peran "Pimpinan".
Failure: tujuan kosong/terlalu pendek atau checkbox tidak dicentang → 422, tidak ada bukti.
**Belum diputuskan (OQ-11):** kolom apa yang diterima Pimpinan, dan dari mana daftar datanya berasal (lihat FR-065).

---

## 9. FUNCTIONAL REQUIREMENTS

Format status implementasi: **Done** (sudah ada di commit `c557e4a` dan sesuai PRD), **Partial** (ada sebagian; sisa dikerjakan di task yang disebut), **New** (belum ada).
Setiap acceptance criteria (AC) dipetakan ke test di Bagian 25 & 31.

### 9.1 Autentikasi & Sesi

#### FR-001 — Login
- **Status:** Partial (login, throttle, audit sudah ada di `AuthController@login`; sisa: cek divisi aktif, flag wajib ganti password, throttle per email → TASK-008, TASK-017) · **Priority:** Must · **Actor:** semua peran
- **Description:** Login email + password via Sanctum SPA (cookie session). Tidak ada token di localStorage.
- **Preconditions:** user ada, `is_active = true`; untuk `pic_divisi`, divisinya aktif.
- **Trigger:** submit form `/login`.
- **Main flow:** 1) Frontend `GET /sanctum/csrf-cookie`; 2) `POST /api/login`; 3) Backend `Auth::attempt` dengan `is_active = true`; 4) cek divisi aktif bila PIC; 5) regenerate session; 6) set `last_login_at`; 7) audit `login`; 8) kembalikan user + `divisi{id,nama}` + `must_change_password`.
- **Business rules:** BR-007, BR-016, BR-017.
- **Validation rules:** `email` required|email|max:255; `password` required|string|max:255.
- **Expected result:** 200 + objek user; cookie sesi terpasang.
- **Error conditions:** kredensial salah / akun nonaktif / divisi nonaktif → 422 pesan generik yang sama ("Email atau password salah, atau akun tidak aktif."); >5 percobaan/menit per (email+IP) → 429.
- **Acceptance criteria:**
  - AC-001-1: Given user aktif, When login dengan password benar, Then 200 dan `GET /api/user` mengembalikan user tersebut.
  - AC-001-2: Given password salah, When login, Then 422 dan audit `login_gagal` tercatat dengan `metadata.email` tanpa password.
  - AC-001-3: Given user `is_active=false`, When login dengan password benar, Then 422 pesan generik.
  - AC-001-4: Given PIC yang divisinya nonaktif, When login, Then 422 pesan generik.
  - AC-001-5: Given 5 percobaan gagal dalam 1 menit untuk email yang sama, When percobaan ke-6, Then 429.
- **Dependencies:** —
- **Data involved:** `users`, `sessions`, `audit_logs`.
- **Audit/logging:** `login`, `login_gagal` (metadata: email). Jangan log password.

#### FR-002 — Sesi, profil saya, dan logout
- **Status:** Partial (`GET /api/user`, `POST /api/logout` ada; sisa: cek user aktif tiap request, penanganan 419 di frontend → TASK-007, TASK-008) · **Priority:** Must · **Actor:** semua peran
- **Description:** `ProtectedRoute` memanggil `GET /api/user` untuk memulihkan sesi; logout menghapus sesi.
- **Main flow:** logout → audit `logout` → `Auth::guard('web')->logout()` → invalidate + regenerate token → 204.
- **Business rules:** BR-016 (user/divisi dinonaktifkan saat sesi berjalan → request berikutnya 401 dan sesi diinvalidasi), BR-018.
- **Expected result:** setelah logout, `GET /api/user` → 401.
- **Error conditions:** sesi habis → 401; token CSRF kedaluwarsa → 419 → frontend memperlakukan sama dengan 401 (redirect `/login`).
- **Acceptance criteria:**
  - AC-002-1: Given user login, When logout, Then `GET /api/user` → 401 dan audit `logout` tercatat.
  - AC-002-2: Given user login lalu Admin menonaktifkannya, When user memanggil API apa pun, Then 401.
  - AC-002-3: Given respons 419, When interceptor axios menerimanya, Then browser diarahkan ke `/login` (test unit frontend).
- **Data involved:** `sessions`, `users`.
- **Audit/logging:** `logout`.

### 9.2 Master Divisi

#### FR-003 — Kelola Master Divisi
- **Status:** Done (API-004…007, halaman `Divisi.jsx`) — test otomatis belum ada (TASK-005) · **Priority:** Must · **Actor:** Admin HR (tulis), Pimpinan (baca)
- **Description:** daftar divisi (cari, filter status), tambah, ubah kode/nama, aktif/nonaktif. Tidak ada hapus.
- **Preconditions:** entitas "PLN Pusat" ada.
- **Main flow (ubah nama):** validasi → transaksi: tulis `divisi_riwayat` bila nama berubah → update → audit `divisi_diubah` (sebelum/sesudah).
- **Business rules:** BR-001…BR-005, BR-007.
- **Validation rules:** `nama` dinormalisasi `mb_strtoupper(trim())`, required, max 255, unik per `entitas_id`; `kode` nullable, max 20, unik global.
- **Expected result:** daftar terbarui; riwayat bertambah saat nama berubah.
- **Error conditions:** nama/kode kembar → 422; pimpinan memanggil endpoint tulis → 403.
- **Acceptance criteria:**
  - AC-003-1: Given Admin HR, When menambah divisi "divisi baru " , Then tersimpan sebagai "DIVISI BARU" dan audit `divisi_dibuat`.
  - AC-003-2: Given nama sudah ada (beda huruf besar/kecil), When menambah, Then 422.
  - AC-003-3: Given Admin mengubah nama divisi, Then `divisi_riwayat` berisi nama lama & baru, `diubah_oleh`, `berlaku_mulai`.
  - AC-003-4: Given Pimpinan, When `POST /api/divisi`, Then 403.
  - AC-003-5: Given PIC, When `GET /api/divisi`, Then 403.
  - AC-003-6: Tidak ada route `DELETE /api/divisi/*` (route list test).
- **Data involved:** `divisi`, `divisi_riwayat`, `entitas`.
- **Audit/logging:** `divisi_dibuat`, `divisi_diubah`, `divisi_diaktifkan`, `divisi_dinonaktifkan`.

#### FR-004 — Riwayat nama divisi
- **Status:** Partial (API-008 ada; UI belum → TASK-010) · **Priority:** Must · **Actor:** Admin HR, Pimpinan
- **Description:** menampilkan riwayat perubahan nama per divisi dan menyediakan fungsi "nama divisi pada waktu T" untuk log lama.
- **Main flow:** klik **Riwayat** di baris divisi → modal memanggil API-008 → tabel (nama lama, nama baru, diubah oleh, berlaku mulai).
- **Business rules:** BR-006.
- **Acceptance criteria:**
  - AC-004-1: Given divisi diubah 2×, When membuka riwayat, Then 2 baris urut terbaru dulu.
  - AC-004-2: Given divisi bernama A pada T1 lalu B pada T2, When `Divisi::namaPada(T1 + 1 detik)`, Then "A"; When `namaPada(T2 + 1 detik)`, Then "B".
- **Data involved:** `divisi_riwayat`.
- **Audit/logging:** tidak ada (read).

### 9.3 Audit Log (pencatatan)

#### FR-005 — Pencatatan audit log
- **Status:** Partial (tabel + `AuditLog::record()` + penolakan update/delete di model sudah ada; sisa: trigger DB (FR-081), dukungan aktor system & snapshot divisi → TASK-006) · **Priority:** Must · **Actor:** sistem
- **Description:** setiap aksi pada katalog audit (Bagian 24.2) mencatat: `user_id`, `action`, `object_type`, `object_id`, `metadata`, `ip_address`, `created_at`.
- **Business rules:** BR-060, BR-061.
- **Acceptance criteria:**
  - AC-005-1: Given aksi apa pun di katalog 24.2, When dieksekusi sukses, Then tepat satu baris audit dengan `action` sesuai.
  - AC-005-2: Given baris audit, When `$log->update(...)` atau `$log->delete()` lewat Eloquent, Then tidak ada perubahan di DB.
  - AC-005-3: Given perintah dari scheduler/command, When mencatat audit lewat `AuditLog::recordSystem()`, Then `user_id = NULL`, `metadata.aktor = "system"`, `ip_address = NULL` (walau ada user login di konteks itu).

### 9.4 Manajemen User

#### FR-010 — Kelola akun pengguna
- **Status:** New · **Priority:** Must · **Actor:** Admin HR
- **Description:** daftar (cari nama/email, filter peran/divisi/status, paginasi 25), tambah, ubah (nama, email, peran, divisi), aktifkan/nonaktifkan. Tidak ada hapus.
- **Preconditions:** login Admin HR.
- **Trigger:** halaman `/pengguna`.
- **Main flow (tambah):** isi nama, email, peran, divisi (wajib bila `pic_divisi`), password awal + konfirmasi → `POST /api/users` → user dibuat dengan `must_change_password = true` → audit `user_dibuat`.
- **Business rules:** BR-010, BR-011, BR-012, BR-013, BR-014, BR-015, BR-016.
- **Validation rules:** `name` required|string|max:255; `email` required|email|max:255|unik (lowercase); `role` in:admin_hr,pic_divisi,pimpinan; `divisi_id` required_if role=pic_divisi, exists & `is_active=true`, prohibited bila role ≠ pic_divisi; `password` required|confirmed|min:12|letters|numbers (hanya saat tambah).
- **Expected result:** user baru tampil di daftar; dapat login dan dipaksa ganti password.
- **Error conditions:** 422 validasi; 422 `TIDAK_BOLEH_UBAH_DIRI_SENDIRI` saat menonaktifkan/mengubah peran diri sendiri; 422 `ADMIN_TERAKHIR` saat menonaktifkan/menurunkan admin_hr aktif terakhir; 403 untuk non-admin.
- **Acceptance criteria:**
  - AC-010-1: Given Admin HR, When membuat PIC tanpa `divisi_id`, Then 422.
  - AC-010-2: Given Admin HR, When membuat Pimpinan dengan `divisi_id`, Then 422.
  - AC-010-3: Given email "A@X.COM" sudah ada sebagai "a@x.com", When membuat user, Then 422.
  - AC-010-4: Given Admin HR, When menonaktifkan dirinya, Then 422 dan status tidak berubah.
  - AC-010-5: Given user dinonaktifkan, When user itu memanggil API dengan sesi lama, Then 401 (AC-002-2).
  - AC-010-6: Given PIC/Pimpinan, When `GET /api/users`, Then 403.
  - AC-010-7: Respons daftar user tidak pernah memuat `password` atau `remember_token`.
- **Dependencies:** FR-003.
- **Data involved:** `users`, `divisi`.
- **Audit/logging:** `user_dibuat`, `user_diubah` (sebelum/sesudah: name, email, role, divisi_id — tanpa password), `user_diaktifkan`, `user_dinonaktifkan`.

#### FR-011 — Reset password oleh Admin HR
- **Status:** New · **Priority:** Must · **Actor:** Admin HR
- **Description:** Admin mengetik password sementara untuk user lain; tanpa email/SMTP.
- **Main flow:** klik **Reset Password** → modal (password + konfirmasi) → `POST /api/users/{id}/reset-password` → hash, `must_change_password = true`, hapus semua baris `sessions` milik user → audit `password_direset`.
- **Business rules:** BR-014, BR-015, BR-018. Admin tidak dapat me-reset password dirinya lewat endpoint ini (gunakan FR-012).
- **Acceptance criteria:**
  - AC-011-1: Given user B sedang login, When Admin me-reset password B, Then sesi B berikutnya → 401 dan B harus login dengan password sementara.
  - AC-011-2: Given reset sukses, When B login, Then respons `must_change_password = true`.
  - AC-011-3: Audit `password_direset` tidak memuat password di metadata.
- **Data involved:** `users`, `sessions`.
- **Audit/logging:** `password_direset` (object = user target).

#### FR-012 — Ganti password sendiri & wajib ganti
- **Status:** New · **Priority:** Must · **Actor:** semua peran
- **Description:** user mengganti password sendiri; bila `must_change_password = true`, semua API selain whitelist mengembalikan 403 `PASSWORD_HARUS_DIGANTI`.
- **Whitelist saat wajib ganti:** `GET /api/user`, `PUT /api/user/password`, `POST /api/logout`.
- **Main flow:** `/ganti-password` → isi `password_lama`, `password`, `password_confirmation` → `PUT /api/user/password` → cek password lama → simpan → `must_change_password = false`, `password_changed_at = now()` → regenerate session id → audit `password_diganti`.
- **Validation rules:** `password_lama` required|current_password; `password` required|confirmed|min:12|letters|numbers|different:password_lama.
- **Acceptance criteria:**
  - AC-012-1: Given `must_change_password = true`, When `GET /api/data-saya`, Then 403 dengan `code = PASSWORD_HARUS_DIGANTI`.
  - AC-012-2: Given password lama salah, When ganti, Then 422.
  - AC-012-3: Given ganti sukses, Then `must_change_password = false` dan API lain dapat diakses.
  - AC-012-4: Given frontend menerima 403 `PASSWORD_HARUS_DIGANTI`, Then diarahkan ke `/ganti-password`.
- **Audit/logging:** `password_diganti`.

### 9.5 Master Kolom

#### FR-020 — Kelola Master Kolom
- **Status:** New · **Priority:** Must · **Actor:** Admin HR
- **Description:** daftar kolom resmi (cari nama/alias, filter klasifikasi & status), tambah, ubah (nama resmi, klasifikasi, tipe data, urutan, keterangan), aktif/nonaktif. Tidak ada hapus.
- **Main flow (ubah nama resmi):** transaksi: nama lama disimpan sebagai alias (bila belum ada) → nama diubah → audit `kolom_diubah` (sebelum/sesudah).
- **Business rules:** BR-020…BR-026.
- **Validation rules:** `nama` required|string|max:255|unik global terhadap nama & alias lain setelah normalisasi (BR-021); `klasifikasi` in:umum,pribadi,sensitif; `tipe_data` in:teks,tanggal,angka; `urutan` integer|min:1; `keterangan` nullable|max:1000. `kode` dibangkitkan otomatis dari nama (snake_case ASCII, unik, ditambah sufiks `_2`, `_3` bila bentrok) dan **tidak dapat diubah**.
- **Expected result:** kolom dapat dipakai pada paket kolom dan dikenali saat unggah.
- **Error conditions:** 422 nama bentrok dengan nama/alias kolom lain; 403 non-admin.
- **Acceptance criteria:**
  - AC-020-1: Given kolom "Birth date", When diubah menjadi "Tanggal Lahir", Then alias "Birth date" tersimpan dan unggahan berheader "Birth date" tetap terpetakan ke kolom itu.
  - AC-020-2: Given alias "E-mail" milik kolom X, When membuat kolom baru bernama " e-mail ", Then 422.
  - AC-020-3: Given request mengirim `kode`, When update, Then `kode` tidak berubah.
  - AC-020-4: Given kolom dibuat tanpa `klasifikasi`, Then tersimpan `sensitif`.
- **Data involved:** `master_kolom`, `master_kolom_alias`.
- **Audit/logging:** `kolom_dibuat`, `kolom_diubah`, `kolom_diaktifkan`, `kolom_dinonaktifkan`.

#### FR-021 — Alias kolom
- **Status:** New · **Priority:** Must · **Actor:** Admin HR (juga otomatis dari FR-041)
- **Description:** tambah/hapus alias manual pada kolom. Alias = nama header lama/lain yang dipetakan ke kolom resmi.
- **Business rules:** BR-021. Alias yang berasal dari nama resmi lama tetap dapat dihapus manual.
- **Acceptance criteria:**
  - AC-021-1: Given alias "Tgl Lahir" ditambahkan ke kolom Birth date, When file berheader "TGL  LAHIR" diunggah, Then terpetakan otomatis.
  - AC-021-2: Given alias sudah dipakai kolom lain, When ditambahkan, Then 422.
- **Audit/logging:** `kolom_alias_ditambah`, `kolom_alias_dihapus`.

#### FR-022 — Klasifikasi sensitivitas & seed awal 132 kolom
- **Status:** New · **Priority:** Must · **Actor:** sistem (seeder), Admin HR (ubah)
- **Description:** seeder `MasterKolomSeeder` memuat 132 kolom Lampiran B (urutan, nama persis header, klasifikasi, tipe data, kategori) dan alias awal = nama itu sendiri. Kategori: Alamat & Kontak, Data Pribadi, Data Tambahan (ADT), Disiplin, Identitas & Organisasi Dasar, Jenjang Grade & Posisi, Metadata Sistem/Proses, Payroll & Keuangan, Riwayat & Status Kepegawaian, Struktur Organisasi (Hierarki), Lainnya. Admin memilihnya di Kelola Kolom dan saat menjadikan kolom baru waktu upload, default Lainnya. Klasifikasi ditampilkan sebagai badge di Master Kolom, Paket Kolom, dan modal unduh.
- **Business rules:** BR-023, BR-025.
- **Acceptance criteria:**
  - AC-022-1: Given DB baru, When `db:seed`, Then `master_kolom` berisi 132 baris dengan klasifikasi sesuai Lampiran B PRD.
  - AC-022-2: Given seeder dijalankan dua kali, Then tetap 132 baris (idempoten).

### 9.6 Paket Kolom

#### FR-030 — Paket kolom per akses divisi
- **Status:** New · **Priority:** Must · **Actor:** Admin HR (kelola), Pimpinan (lihat)
- **Description:** paket kolom = daftar kolom Master Kolom milik **satu** akses divisi. Paket tidak punya nama atau status sendiri, tidak dibagikan antardivisi, dan dikelola dari halaman Akses Divisi (SCR-12, SCR-13). Tidak ada menu terpisah.
- **Main flow:** di form Akses Divisi, Admin HR mencentang field per kategori, atau menyalin paket dari akses divisi lain. Bila beberapa divisi dipilih sekaligus, masing-masing mendapat salinan sendiri. Salinan berdiri sendiri, jadi perubahan berikutnya tidak saling memengaruhi.
- **Business rules:** BR-031…BR-033, BR-024.
- **Validation rules:** `kolom_ids` required|array|min:1; tiap id exists & aktif, kecuali kolom nonaktif yang sudah ada di paket itu boleh dipertahankan saat mengubah; minimal satu kolom aktif.
- **Expected result:** divisi menerima kolom paketnya saja pada unduhan berikutnya.
- **Error conditions:** 422 validasi; 409 `STATUS_TIDAK_SESUAI` saat mengubah paket akses yang tidak aktif.
- **Acceptance criteria:**
  - AC-030-1: Given paket berisi 18 kolom, When `GET /api/pemberian-akses/{id}/kolom`, Then 18 kolom urut `master_kolom.urutan` beserta klasifikasi dan kategorinya.
  - AC-030-2: Given 2 divisi dipilih sekaligus, When disimpan, Then ada 2 paket terpisah, dan mengubah salah satunya tidak mengubah yang lain.
  - AC-030-3: Given satu paket, When dipakai dua akses, Then database menolak (`pemberian_akses_paket_kolom_unik`).
  - AC-030-4: Given kolom dihapus dari paket, When PIC mengunduh berikutnya, Then kolom itu tidak ada di file (A-09), dan bukti unduhan lama tetap menyebut kolom yang dulu diunduh.
- **Data involved:** `paket_kolom`, `paket_kolom_isi`, `master_kolom`.
- **Audit/logging:** `paket_kolom_dibuat` (divisi, kode kolom), `paket_kolom_diubah` (divisi, `kolom_ditambah[]`, `kolom_dihapus[]` berupa kode kolom). Objek audit: PemberianAkses.

### 9.7 Dataset

#### FR-040 — Unggah file dataset & baca header
- **Status:** New · **Priority:** Must · **Actor:** Admin HR
- **Description:** Admin mengunggah .xlsx; sistem menyimpan file di storage privat sementara, membaca header baris 1 sheet pertama, membuat dataset `draft` dan usulan pemetaan.
- **Main flow:** 1) `POST /api/dataset` multipart (`judul`, `periode` format `YYYY-MM`, `file`); 2) validasi file (BR-035); 3) simpan ke `storage/app/private/unggahan/{uuid}.xlsx`; 4) hitung SHA-256; 5) baca header; 6) cek header duplikat (BR-036); 7) cocokkan setiap header ke Master Kolom via `HeaderMatcher` (BR-021); 8) cek NIP (BR-037); 9) buat `dataset` (status `draft`) + baris `dataset_kolom` untuk tiap header (status pemetaan `dikenal`/`baru`/`nonaktif`); 10) hitung kolom hilang (kolom aktif Master Kolom yang tidak muncul); 11) audit `dataset_diunggah`; 12) kembalikan detail dataset.
- **Business rules:** BR-035, BR-036, BR-037, BR-024.
- **Validation rules:** `judul` required|max:150; `periode` required|date_format:Y-m; `file` required|file|mimes:xlsx|max:20480 (KB). Isi: ≥1 baris data, ≤20.000 baris, ≤300 kolom.
- **Expected result:** 201 + dataset `draft` + `pemetaan` (dikenal/baru/nonaktif) + `kolom_hilang[]` + `peringatan[]` (mis. file identik sudah pernah diunggah).
- **Error conditions:** 422 `FILE_TIDAK_VALID` (bukan xlsx/rusak/terenkripsi password), `FILE_KOSONG`, `HEADER_DUPLIKAT` (daftar header), `KOLOM_NIP_TIDAK_ADA`, `MELEBIHI_BATAS` (baris/kolom); 413 dari Nginx bila > 25 MB.
- **Acceptance criteria:**
  - AC-040-1: Given file dummy 132 kolom sesuai seed, When diunggah, Then 132 kolom `dikenal`, 0 `baru`, 0 hilang.
  - AC-040-2: Given file dengan header tambahan "Kolom Baru X", Then "Kolom Baru X" berstatus `baru`.
  - AC-040-3: Given file tanpa "Golongan Darah", Then `kolom_hilang` memuat Golongan Darah.
  - AC-040-4: Given file berisi dua header "NIP" dan "nip ", Then 422 `HEADER_DUPLIKAT`, tidak ada dataset dibuat, file sementara dihapus.
  - AC-040-5: Given file .csv atau .xls, Then 422.
  - AC-040-6: Given file tanpa header NIP (atau aliasnya), Then 422 `KOLOM_NIP_TIDAK_ADA`.
  - AC-040-7: Given SHA-256 sama dengan dataset lain yang tidak dibatalkan, Then 201 dengan `peringatan` `FILE_PERNAH_DIUNGGAH`.
- **Dependencies:** FR-020, FR-022.
- **Data involved:** `dataset`, `dataset_kolom`, storage privat.
- **Audit/logging:** `dataset_diunggah` (metadata: judul, periode, nama file asli, ukuran, hash, jumlah kolom per status). Nama file boleh dicatat; isi tidak.

#### FR-041 — Peninjauan pemetaan kolom
- **Status:** New · **Priority:** Must · **Actor:** Admin HR
- **Description:** sebelum impor, setiap header berstatus `baru` wajib diputuskan:
  - `kolom_baru` — daftarkan sebagai kolom baru Master Kolom (input: nama resmi [default = header], klasifikasi [default `sensitif`], tipe data [default `teks`]); header otomatis jadi alias.
  - `alias` — tandai sebagai nama baru dari kolom lama (input: `master_kolom_id`); header ditambahkan sebagai alias kolom itu.
  - `abaikan` — kolom tidak diimpor dan tidak disimpan [REKOMENDASI: mendukung minimisasi data; header akan muncul lagi sebagai `baru` pada unggahan berikutnya].
- **Business rules:** BR-038.
- **Validation rules:** keputusan wajib untuk semua header `baru`; `alias` tidak boleh menunjuk kolom yang sudah dikenal dari header lain di file yang sama, kolom nonaktif, atau kolom yang sama dua kali.
- **Expected result:** keputusan diterapkan dalam transaksi impor FR-042 (bukan terpisah), sehingga kegagalan impor tidak meninggalkan kolom/alias setengah jadi.
- **Acceptance criteria:**
  - AC-041-1: Given 1 header `baru` tanpa keputusan, When konfirmasi impor, Then 422 `PEMETAAN_BELUM_LENGKAP`.
  - AC-041-2: Given keputusan `kolom_baru` untuk "Kolom Baru X", When impor sukses, Then Master Kolom bertambah 1 berklasifikasi `sensitif` dan tidak ada paket yang memuatnya (BR-026).
  - AC-041-3: Given keputusan `alias` "Tgl Lahir" → Birth date sementara file juga punya header "Birth date", Then 422.
  - AC-041-4: Given keputusan `abaikan`, When impor, Then nilai kolom itu tidak ada di `dataset_baris.data`.
- **Audit/logging:** di dalam `dataset_diimpor` metadata `keputusan[]`; plus `kolom_dibuat` / `kolom_alias_ditambah` per item.

#### FR-042 — Impor baris & validasi data
- **Status:** New · **Priority:** Must · **Actor:** Admin HR
- **Description:** `POST /api/dataset/{id}/impor` menerapkan keputusan FR-041 lalu membaca baris data per chunk 500, mengonversi nilai (BR-039), menyimpan ke `dataset_baris` (JSONB berkunci `master_kolom.kode`), dan menghasilkan ringkasan validasi.
- **Preconditions:** dataset `draft`; file sementara masih ada.
- **Main flow:** 1) lock baris dataset (`SELECT … FOR UPDATE`) cegah impor ganda; 2) transaksi: terapkan keputusan → hapus `dataset_baris` lama (bila ada) → baca & insert per chunk → tulis `ringkasan_validasi` → status `siap`, `jumlah_baris`, `diimpor_pada`; 3) audit `dataset_diimpor`.
- **Ringkasan validasi (disimpan JSON di `dataset.ringkasan_validasi`):** `jumlah_baris`, `baris_kosong_dilewati`, `nip_kosong` (jumlah + ≤50 nomor baris), `nip_duplikat` (jumlah + ≤50 nilai NIP & nomor baris), `tanggal_tidak_valid` (per kolom: jumlah + ≤20 nomor baris), `angka_presisi_hilang` (per kolom: jumlah).
- **Business rules:** BR-039, BR-040.
- **Expected result:** status `siap`; ringkasan validasi tersedia.
- **Error conditions:** status bukan `draft` → 409 `STATUS_TIDAK_SESUAI`; file sementara hilang → 409 `FILE_SEMENTARA_HILANG` (Admin harus batalkan & unggah ulang); exception baca → rollback, dataset tetap `draft`, 422 `IMPOR_GAGAL` + nomor baris bila diketahui.
- **Acceptance criteria:**
  - AC-042-1: Given file dummy 3.000 baris × 132 kolom, When impor, Then 3.000 baris tersimpan dan durasi ≤ 60 detik di lingkungan referensi (NFR-P03).
  - AC-042-2: Given sel tanggal berupa serial Excel 32874 pada kolom bertipe `tanggal`, Then tersimpan "1990-01-01".
  - AC-042-3: Given NIP "00123" disimpan sebagai teks, Then tersimpan "00123" (nol di depan tidak hilang).
  - AC-042-4: Given 2 baris NIP sama, Then `nip_duplikat.jumlah = 2` dan impor tetap `siap` (A-08).
  - AC-042-5: Given error di chunk ke-3, Then tidak ada baris tersimpan dan status tetap `draft`.
  - AC-042-6: Given dua request impor bersamaan, Then hanya satu yang memproses; yang lain 409.
- **Data involved:** `dataset`, `dataset_kolom`, `dataset_baris`, `master_kolom(_alias)`.
- **Audit/logging:** `dataset_diimpor` (metadata: jumlah baris, ringkasan validasi tanpa nilai data selain NIP duplikat — NIP **tidak** dimasukkan ke audit; cukup jumlah).

#### FR-043 — Daftar & detail dataset
- **Status:** New · **Priority:** Must · **Actor:** Admin HR & Pimpinan (daftar/detail metadata)
- **Description:** daftar dataset (filter status, periode; paginasi), detail (metadata, pemetaan kolom, ringkasan validasi, distribusi). Pratinjau isi baris dihapus 2026-11-09.
- **Business rules:** A-04, A-11.
- **Acceptance criteria:**
  - AC-043-1: (dihapus 2026-11-09 bersama API-044.)
  - AC-043-2: (dihapus 2026-11-09 bersama API-044.)
  - AC-043-3: Given Pimpinan, When `GET /api/dataset`, Then 200 tanpa isi baris.
- **Audit/logging:** tidak ada (melihat metadata tidak dicatat). `dataset_dilihat` hanya pada baris audit lama.

#### FR-044 — Terbitkan dataset
- **Status:** New · **Priority:** Must · **Actor:** Admin HR
- **Description:** mengubah `siap` → `terbit`, menghapus file sementara, dan (setelah Phase 6) membuat distribusi recurring (FR-053) dalam transaksi yang sama.
- **Business rules:** BR-034, BR-040, BR-045.
- **Error conditions:** status bukan `siap` → 409; sudah ada `terbit` untuk periode sama → 409 `PERIODE_SUDAH_TERBIT` (dengan id dataset itu).
- **Acceptance criteria:**
  - AC-044-1: Given dataset `siap`, When terbitkan, Then status `terbit`, `diterbitkan_pada` & `diterbitkan_oleh` terisi, file sementara terhapus.
  - AC-044-2: Given dataset terbit periode 2026-10, When menerbitkan dataset lain periode 2026-10, Then 409.
  - AC-044-3: Given double click (2 request), Then hanya satu yang sukses; distribusi tidak dobel.
- **Audit/logging:** `dataset_diterbitkan` (metadata: jumlah baris, jumlah distribusi dibuat).

#### FR-045 — Batalkan dataset draft/siap
- **Status:** New · **Priority:** Must · **Actor:** Admin HR
- **Description:** `draft`/`siap` → `dibatalkan`; hapus `dataset_baris` dan file sementara; metadata dataset tetap untuk jejak.
- **Acceptance criteria:**
  - AC-045-1: Given dataset `siap` 3.000 baris, When dibatalkan, Then `dataset_baris` untuk dataset itu = 0, status `dibatalkan`.
  - AC-045-2: Given dataset `terbit`, When dibatalkan, Then 409 (gunakan Tarik).
- **Audit/logging:** `dataset_dibatalkan`.

#### FR-046 — Tarik dataset terbit
- **Status:** New · **Priority:** Should · **Actor:** Admin HR
- **Description:** `terbit` → `ditarik` dengan alasan wajib (10–500 karakter). Semua distribusi aktif dataset → `dicabut`; pemberian akses `sekali` untuk dataset itu → `selesai`. Baris data **tidak** dihapus (bukti unduhan tetap dapat ditelusuri).
- **Business rules:** BR-048.
- **Acceptance criteria:**
  - AC-046-1: Given 5 distribusi aktif, When dataset ditarik, Then 5 distribusi `dicabut` dan unduhan berikutnya → 410 `DISTRIBUSI_TIDAK_AKTIF`.
  - AC-046-2: Given dataset ditarik, When Admin menerbitkan dataset baru periode sama, Then sukses.
- **Audit/logging:** `dataset_ditarik` (metadata: alasan, jumlah distribusi dicabut).

### 9.8 Pemberian Akses & Distribusi

#### FR-050 — Pemberian akses (recurring / sekali) ke banyak divisi
- **Status:** New · **Priority:** Must · **Actor:** Admin HR
- **Description:** satu form: pilih ≥1 divisi aktif (checklist di dalam dropdown, dengan cari), mode akses, dataset (bila `sekali`), checklist field per kategori, catatan opsional. Satu baris `pemberian_akses` dan satu `paket_kolom` per divisi.
- **Main flow:** `POST /api/pemberian-akses` → validasi seluruh item → transaksi: insert semua → untuk recurring: bila ada dataset `terbit` terbaru, buat distribusi (A-05); untuk sekali: buat distribusi untuk dataset terpilih → audit `akses_diberikan` per pemberian.
- **Business rules:** BR-041…BR-046, BR-049.
- **Validation rules:** `kolom_ids` required|array|min:1, tiap exists aktif; `divisi_ids` required|array|min:1|max:200, tiap exists aktif, distinct; `mode` in:recurring,sekali; `dataset_id` required_if mode=sekali|prohibited_if mode=recurring|exists status terbit; `catatan` nullable|max:500.
- **Error conditions:** 409 `AKSES_SUDAH_ADA` + `divisi_bermasalah[]` (divisi sudah punya recurring aktif, atau sudah punya distribusi aktif untuk dataset itu); 422 validasi. Seluruh permintaan ditolak bila ada satu item bermasalah (BR-043).
- **Acceptance criteria:**
  - AC-050-1: Given daftar kolom K dan 3 divisi, mode recurring, belum ada dataset terbit, When simpan, Then 3 pemberian `aktif`, 0 distribusi.
  - AC-050-2: Given dataset terbit D terbaru, When recurring dibuat untuk divisi X, Then distribusi (D, X) `aktif` dengan `berlaku_sampai = tersedia_pada + 7 hari`.
  - AC-050-3: Given divisi X sudah punya recurring aktif, When membuat recurring untuk X dan Y, Then 409 menyebut X dan tidak ada baris baru untuk Y.
  - AC-050-4: Given mode sekali tanpa `dataset_id`, Then 422.
  - AC-050-5: Given mode sekali untuk dataset `siap` (belum terbit), Then 422.
  - AC-050-6: Given divisi nonaktif dalam `divisi_ids`, Then 422.
- **Audit/logging:** `akses_diberikan` per pemberian (metadata: divisi_id, nama divisi saat itu, paket_kolom_id, mode, dataset_id), serta `paket_kolom_dibuat`.

#### FR-051 — Daftar akses divisi & distribusi
- **Status:** New · **Priority:** Must · **Actor:** Admin HR (kelola), Pimpinan (baca)
- **Description:** tabel Akses Divisi (filter divisi, jenis akses, status; paginasi) berisi Divisi, Paket Kolom (jumlah field, bisa diklik untuk melihat daftar field), Jenis Akses, Masa Berlaku, Status, dan Tindakan. Masa Berlaku: recurring "berlaku sampai dicabut" ditambah sisa hari dataset terbaru; sekali "sisa X hari" atau "kedaluwarsa". Tab Distribusi (filter dataset, divisi, status; kolom: dataset, divisi, paket kolom, mode, tersedia, berlaku sampai, status efektif, jumlah unduhan).
- **Business rules:** status efektif distribusi dihitung: `aktif` bila `status = aktif` dan `berlaku_sampai > now()`, selain itu status tersimpan atau `kedaluwarsa` (BR-052).
- **Acceptance criteria:**
  - AC-051-1: Given distribusi `aktif` dengan `berlaku_sampai` lewat 1 menit dan scheduler belum jalan, When daftar dimuat, Then status efektif `kedaluwarsa`.
  - AC-051-2: Given PIC, When `GET /api/pemberian-akses`, Then 403.

#### FR-052 — Nonaktifkan akses divisi
- **Status:** New · **Priority:** Must · **Actor:** Admin HR
- **Description:** `aktif` → `dicabut` dengan alasan wajib (10–500 karakter); semua distribusi aktifnya → `dicabut`. Di tampilan disebut Nonaktifkan. Lihat FR-054 untuk mengaktifkan kembali.
- **Business rules:** BR-047.
- **Acceptance criteria:**
  - AC-052-1: Given pemberian recurring dengan 1 distribusi aktif, When dicabut, Then distribusi `dicabut` dan dataset berikutnya yang terbit tidak didistribusikan ke pemberian ini.
  - AC-052-2: Given pemberian sudah `dicabut`, When dicabut lagi, Then 409.
- **Audit/logging:** `akses_dicabut` (metadata: alasan, jumlah distribusi dicabut).

#### FR-054 — Aktifkan kembali akses divisi
- **Status:** New · **Priority:** Should · **Actor:** Admin HR
- **Description:** akses berstatus `dicabut` bisa diaktifkan kembali dengan alasan wajib (10–500 karakter). Sistem membuat **baris akses baru** dengan salinan kolom aktif dari paket lama; baris lama tetap tercatat dicabut. Recurring menerima dataset terbit terbaru, sekali menerima dataset semula, masing-masing dengan masa berlaku baru.
- **Business rules:** BR-047, BR-042, BR-049.
- **Error conditions:** 409 `STATUS_TIDAK_SESUAI` (bukan `dicabut`), `DIVISI_TIDAK_AKTIF`, `DATASET_BELUM_TERBIT` (sekali, dataset tidak terbit), `PAKET_KOLOM_TANPA_KOLOM_AKTIF`, `AKSES_SUDAH_ADA` (bentrok dengan akses aktif); 422 alasan.
- **Audit/logging:** `akses_diaktifkan_kembali` (divisi, `asal_pemberian_id`, alasan), ditambah `akses_diberikan` dan `paket_kolom_dibuat`.

#### FR-053 — Penurunan akses recurring saat dataset terbit
- **Status:** New · **Priority:** Must · **Actor:** sistem (dipicu FR-044)
- **Description:** dalam transaksi terbit, untuk setiap `pemberian_akses` mode `recurring`, status `aktif`, divisi aktif → insert distribusi `(pemberian_akses_id, dataset_id, divisi_id, paket_kolom_id, tersedia_pada = now, berlaku_sampai = now + 7 hari, status aktif)`, mengabaikan yang melanggar BR-049.
- **Acceptance criteria:**
  - AC-053-1: Given 2 recurring aktif (1 divisinya nonaktif), When dataset terbit, Then 1 distribusi dibuat.
  - AC-053-2: Given distribusi dataset bulan lalu masih aktif, When dataset bulan ini terbit, Then distribusi lama tetap `aktif` sampai `berlaku_sampai`-nya (A-03).
- **Audit/logging:** satu audit `distribusi_dibuat` per distribusi (metadata: divisi_id, nama divisi, dataset_id, berlaku_sampai).

### 9.9 Unduh & Pernyataan Kerahasiaan

#### FR-060 — Data Saya (PIC)
- **Status:** New · **Priority:** Must · **Actor:** PIC divisi
- **Description:** daftar distribusi untuk divisi PIC: aktif (bisa diunduh) di atas, lalu kedaluwarsa/dicabut 90 hari terakhir (tanpa tombol unduh). Kolom: judul dataset, periode, paket, jumlah kolom yang akan diunduh, tersedia pada, berlaku sampai, sisa waktu, jumlah unduhan divisi.
- **Business rules:** BR-052; scope `divisi_id = user.divisi_id` ditegakkan di query backend.
- **Acceptance criteria:**
  - AC-060-1: Given PIC divisi X, When `GET /api/data-saya`, Then hanya distribusi divisi X.
  - AC-060-2: Given Admin HR, When `GET /api/data-saya`, Then 403. (Akses Pimpinan ke daftar data diatur di FR-065 — menunggu OQ-11; sampai diputuskan, endpoint ini tetap khusus `pic_divisi`.)
  - AC-060-3: Given tidak ada distribusi, Then 200 `data: []` dan UI menampilkan empty state "Belum ada data yang dibagikan ke divisi Anda".

#### FR-061 — Unduh dengan pernyataan kerahasiaan
- **Status:** New · **Priority:** Must · **Actor:** PIC divisi
- **Description:** setiap unduhan (termasuk ulang) memerlukan pernyataan baru dan tujuan penggunaan diketik manual.
- **Main flow:** 1) Modal memuat `GET /api/pernyataan/aktif` dan `GET /api/data-saya/{id}` (kolom yang akan diunduh + kolom paket yang tidak ada di dataset); 2) PIC mengisi tujuan & mencentang; 3) `POST /api/data-saya/{id}/unduh` body `{pernyataan_template_id, setuju: true, tujuan_penggunaan, bahasa}`; 4) backend memeriksa BR-052 & BR-053; 5) membangun XLSX ke file sementara (BR-054, BR-055) dan menghitung SHA-256; 6) transaksi: insert `pernyataan_unduhan` + audit `data_diunduh`; 7) stream file `Content-Disposition: attachment`, hapus file sementara setelah terkirim.
- **Business rules:** BR-050…BR-055, BR-059.
- **Validation rules:** `pernyataan_template_id` required|uuid; `setuju` required|accepted; `tujuan_penggunaan` required|string, setelah trim 20–500 karakter, tidak boleh hanya karakter berulang (regex: minimal 3 kata); `bahasa` in:id,en.
- **Expected result:** file XLSX terunduh; baris bukti tersimpan.
- **Error conditions:** 403 `BUKAN_DIVISI_ANDA` (distribusi milik divisi lain — juga dicatat `unduh_ditolak`); 410 `DISTRIBUSI_TIDAK_AKTIF` (kedaluwarsa/dicabut/dataset ditarik); 409 `PERNYATAAN_BERUBAH` (template bukan versi aktif); 422 validasi; 429 rate limit; 500 gagal membangun file → tidak ada baris bukti.
- **Acceptance criteria:**
  - AC-061-1: Given distribusi aktif dengan paket 18 kolom, When unduh, Then file berisi header 18 kolom (nama resmi) + seluruh baris dataset, dan `pernyataan_unduhan.kolom_diunduh` berisi 18 kode.
  - AC-061-2: Given `setuju=false` atau tujuan kosong/<20 karakter, Then 422 dan tidak ada baris `pernyataan_unduhan`.
  - AC-061-3: Given distribusi milik divisi lain, Then 403 dan audit `unduh_ditolak`.
  - AC-061-4: Given `berlaku_sampai` lewat walau status masih `aktif`, Then 410.
  - AC-061-5: Given template v1 lalu Admin menerbitkan v2, When PIC mengirim id v1, Then 409.
  - AC-061-6: Given 2 unduhan berturut-turut, Then 2 baris `pernyataan_unduhan` dan 2 audit `data_diunduh`.
  - AC-061-7: Given sel berisi `=HYPERLINK("x")`, When dibuka di Excel, Then tampil sebagai teks, bukan formula.
  - AC-061-8: Given kolom paket "Golongan Darah" tidak ada di dataset, Then file tidak memuatnya dan respons detail menyebutnya di `kolom_tidak_tersedia`.
  - AC-061-9: Given PIC, Then tidak ada cara mengunduh tanpa melalui endpoint ini (tidak ada URL file statis; test memeriksa route list).
- **Data involved:** `distribusi`, `dataset_baris`, `paket_kolom_isi`, `pernyataan_template`, `pernyataan_unduhan`, `audit_logs`.
- **Audit/logging:** `data_diunduh` (object = pernyataan_unduhan; metadata: distribusi_id, dataset_id, divisi_id, nama divisi saat itu, jumlah kolom, jumlah baris, versi pernyataan, hash file), `unduh_ditolak` (metadata: alasan code).

#### FR-062 — Template pernyataan berversi
- **Status:** New · **Priority:** Must (seed v1 + penyimpanan versi) / Should (UI buat versi baru) · **Actor:** Admin HR (buat), Admin HR & Pimpinan (lihat)
- **Description:** satu template aktif; template berisi `versi` (integer naik), `isi_id`, `isi_en`. Membuat versi baru = insert baris baru + nonaktifkan versi lama dalam satu transaksi. Template tidak dapat diedit atau dihapus.
- **Business rules:** BR-057.
- **Validation rules:** `isi_id`, `isi_en` required|string|min:100|max:5000.
- **Acceptance criteria:**
  - AC-062-1: Given DB baru, When seed, Then template v1 aktif (teks Lampiran C).
  - AC-062-2: Given v1 aktif, When Admin membuat versi baru, Then v2 aktif, v1 nonaktif, bukti lama tetap menunjuk v1.
  - AC-062-3: Tidak ada endpoint PUT/DELETE untuk template.
- **Audit/logging:** `pernyataan_template_dibuat` (metadata: versi).

#### FR-063 — Riwayat unduhan
- **Status:** New · **Priority:** Must · **Actor:** PIC (divisinya), Admin HR & Pimpinan (semua)
- **Description:** tabel bukti unduhan: waktu (WIB), pengguna, divisi (nama saat itu), dataset/periode, paket, jumlah kolom, versi pernyataan, tujuan penggunaan, IP. Filter: rentang tanggal, divisi, user, dataset. Paginasi 25. Detail baris menampilkan teks pernyataan versi yang disetujui (dalam bahasa yang dipakai saat itu) dan daftar kolom yang diunduh.
- **Acceptance criteria:**
  - AC-063-1: Given PIC divisi X, When `GET /api/unduhan`, Then hanya baris `divisi_id = X` (filter `divisi_id` lain diabaikan).
  - AC-063-2: Given divisi berganti nama setelah unduhan, Then kolom divisi menampilkan nama saat unduhan (snapshot `divisi_nama`).
- **v1.1:** riwayat juga memuat unduhan Pimpinan (FR-065) dengan label peran; kolom divisi tampil "—" untuk Pimpinan. Pimpinan melihat semua baris (sama seperti sebelumnya).

#### FR-064 — Penanda (watermark) pada file unduhan
- **Status:** New · **Priority:** Could · **Actor:** sistem
- **Description:** file XLSX memuat (a) properti dokumen (Title, Subject, Keywords) berisi id pernyataan; (b) sheet kedua "Keterangan" berisi: diunduh oleh (nama/email), divisi, waktu WIB, tujuan, versi pernyataan, id bukti, kalimat "Dokumen berisi data pribadi — dilarang disebarkan di luar keperluan yang dinyatakan."; (c) header/footer cetak sheet data berisi nama pengunduh & id bukti.
- **Acceptance criteria:**
  - AC-064-1: Given unduhan, When file dibuka, Then sheet "Keterangan" memuat id `pernyataan_unduhan` yang sama dengan DB.

#### FR-065 — Unduh data oleh Pimpinan (v1.1)
- **Status:** **Blocked — menunggu OQ-11** (aturan di bawah yang bertanda ✅ sudah final; bertanda ⏳ menunggu jawaban). Jangan diimplementasikan sebelum OQ-11 dijawab. · **Priority:** Must · **Actor:** Pimpinan
- **Description:** [USER v1.1] Pimpinan dapat melihat & mengunduh data seperti PIC, dengan kewajiban yang sama.
- **Sudah final (✅):**
  - Setiap unduhan Pimpinan wajib pernyataan kerahasiaan versi aktif + tujuan penggunaan diketik manual — aturan validasi & UI identik FR-061/BR-053 (SCR-15 dipakai ulang).
  - Setiap unduhan menghasilkan satu baris bukti `pernyataan_unduhan` + audit `data_diunduh` atas nama user Pimpinan; tampil di Riwayat Unduhan (FR-063) dan Audit Log (FR-080) dengan label peran "Pimpinan".
  - Unduh ulang diizinkan; setiap unduhan = pernyataan baru (sama dengan PIC). Rate limit BR-059 berlaku.
  - Isi file: seluruh baris dataset (tanpa filter baris, sama dengan PIC); sel ditulis sebagai string (BR-055).
  - Pimpinan tidak dapat melihat isi baris di layar; fitur pratinjau baris sudah dihapus 2026-11-09 untuk semua peran.
  - Dataset yang dapat diunduh hanya yang berstatus `terbit`.
- **Menunggu OQ-11 (⏳):**
  - **Kolom:** opsi A — paket kolom yang diatur Admin HR khusus untuk Pimpinan; opsi B — semua kolom aktif di dataset (BR-054 tanpa batasan paket).
  - **Turunan teknis yang mengikuti jawaban** (akan ditetapkan di PRD v1.2):
    - Opsi A kemungkinan besar memakai mekanisme `pemberian_akses` + `distribusi` (termasuk masa berlaku 7 hari) dengan target "Pimpinan" alih-alih divisi.
    - Opsi B kemungkinan besar tanpa `distribusi` (unduh langsung dari dataset terbit); perlu diputuskan apakah batas 7 hari tetap berlaku.
    - Kedua opsi mengharuskan migration baru pada `pernyataan_unduhan`: `distribusi_id`, `divisi_id`, `divisi_nama` menjadi nullable + kolom `peran_pengunduh` (`pic_divisi`/`pimpinan`), karena Pimpinan tidak terikat divisi (A-14).
    - Endpoint (pakai `/api/data-saya` yang diperluas atau endpoint baru) dan screen daftar data Pimpinan.
- **Acceptance criteria (final):**
  - AC-065-1: Given Pimpinan, When mengunduh tanpa `setuju=true` atau dengan tujuan < 20 karakter, Then 422 dan tidak ada baris `pernyataan_unduhan`.
  - AC-065-2: Given Pimpinan mengunduh sukses, Then tepat 1 baris `pernyataan_unduhan` dengan `user_id` Pimpinan + 1 audit `data_diunduh`, dan baris tersebut tampil di `GET /api/unduhan` untuk Admin HR & Pimpinan dengan peran "Pimpinan".
  - AC-065-3: (dihapus 2026-11-09 bersama API-044.)
- **Acceptance criteria (⏳ setelah OQ-11):**
  - AC-065-4: Given opsi yang dipilih, Then header file = (A) kolom paket kolom Pimpinan yang aktif ∩ kolom dataset, atau (B) semua kolom aktif di dataset.
- **Data involved:** `pernyataan_unduhan` (perlu migration — lihat di atas), `dataset_baris`, `pernyataan_template`, `audit_logs`; opsi A: `pemberian_akses`, `distribusi`, `paket_kolom`.
- **Audit/logging:** `data_diunduh` (metadata: dataset_id, peran `pimpinan`, jumlah kolom/baris, versi pernyataan, hash file), `unduh_ditolak`.

### 9.10 Kedaluwarsa

#### FR-070 — Kedaluwarsa otomatis (scheduler)
- **Status:** New · **Priority:** Must · **Actor:** SYSTEM
- **Description:** command `prism:kedaluwarsakan-akses` dijadwalkan **setiap jam** (`->hourly()->withoutOverlapping()`), dijalankan oleh container `scheduler` (`php artisan schedule:work`). Command `prism:bersihkan-unggahan` **harian** menghapus file di `unggahan/` yang lebih tua dari 24 jam dan milik dataset `draft` (dataset tetap `draft`; impor nanti → `FILE_SEMENTARA_HILANG`).
- **Main flow:** update distribusi `aktif` & `berlaku_sampai <= now()` → `kedaluwarsa` (per batch 500, satu audit per distribusi) → update pemberian `sekali` & `aktif` yang semua distribusinya non-aktif → `selesai`.
- **Business rules:** BR-052, BR-058.
- **Acceptance criteria:**
  - AC-070-1: Given distribusi dengan `berlaku_sampai` = now − 1 menit, When command jalan, Then status `kedaluwarsa` dan audit `distribusi_kedaluwarsa` (aktor system).
  - AC-070-2: Given command dijalankan 2× berturut-turut, Then tidak ada audit ganda (idempoten).
  - AC-070-3: Given pemberian sekali dengan distribusinya kedaluwarsa, Then pemberian `selesai`.
  - AC-070-4: `php artisan schedule:list` menampilkan kedua command.
- **Audit/logging:** `distribusi_kedaluwarsa`, `akses_selesai`; application log jumlah yang diproses.

### 9.11 Audit Log Viewer

#### FR-080 — Penampil audit log
- **Status:** New · **Priority:** Must · **Actor:** Admin HR, Pimpinan
- **Description:** tabel read-only berpaginasi (50/halaman), urut terbaru; filter rentang tanggal (default 7 hari terakhir, maks 366 hari), aksi (multi), user, object type; detail metadata (JSON terformat). Nama divisi ditampilkan dari snapshot metadata bila ada.
- **Business rules:** BR-060, BR-063. Tidak ada tombol hapus/ubah/ekspor di v1.
- **Acceptance criteria:**
  - AC-080-1: Given 120 baris audit, When halaman 1, Then 50 baris terbaru + total 120.
  - AC-080-2: Given PIC, When `GET /api/audit-log`, Then 403.
  - AC-080-3: Tidak ada route DELETE/PUT/PATCH untuk audit log.
- **Audit/logging:** tidak dicatat (menghindari log berulang).

#### FR-081 — Proteksi append-only di database
- **Status:** New · **Priority:** Must · **Actor:** sistem
- **Description:** migration baru membuat fungsi & trigger PostgreSQL `BEFORE UPDATE OR DELETE` pada `audit_logs` dan `pernyataan_unduhan` yang melempar exception. Proteksi tetap aktif walau ada query builder/raw SQL yang melewati model.
- **Acceptance criteria:**
  - AC-081-1: Given baris audit, When `DB::table('audit_logs')->where('id', $id)->delete()`, Then exception dan baris tetap ada.
  - AC-081-2: Same untuk `update` dan untuk tabel `pernyataan_unduhan`.
- **Catatan:** `TRUNCATE` juga ditolak lewat trigger level-statement `BEFORE TRUNCATE` (TASK-006). Yang tidak dapat dicegah trigger: `DROP TABLE` / `DROP TRIGGER` oleh pemilik tabel/superuser — dibatasi dengan tidak memberi akses SQL ke user selain admin server (Bagian 18, R-16).

### 9.12 Rekap & Beranda

#### FR-090 — Rekap untuk Pimpinan
- **Status:** New · **Priority:** Should ([USER] nice-to-have) · **Actor:** Pimpinan, Admin HR
- **Description:** halaman `/rekap`:
  - Ringkasan: dataset terbit terbaru (periode, waktu terbit, jumlah baris), jumlah distribusi untuk dataset itu, jumlah divisi yang sudah mengunduh / belum, total unduhan 30 hari terakhir.
  - Tab **Per Divisi** (untuk dataset terpilih): divisi, paket, status efektif distribusi, berlaku sampai, jumlah unduhan, pengunduh terakhir, waktu terakhir.
  - Tab **Per Individu** (rentang tanggal, default 30 hari): user, divisi, jumlah unduhan, jumlah dataset berbeda, unduhan terakhir.
- **Acceptance criteria:**
  - AC-090-1: Given 3 distribusi dengan 2 divisi sudah mengunduh, Then ringkasan "2 dari 3 divisi sudah mengunduh".
  - AC-090-2: Given PIC, When `GET /api/rekap/*`, Then 403.
  - AC-090-3: Angka per individu sama dengan hitungan `pernyataan_unduhan` pada rentang yang sama.

#### FR-091 — Beranda per peran
- **Status:** Partial (halaman `Dashboard.jsx` sementara) · **Priority:** Should · **Actor:** semua
- **Description:** Admin HR: status dataset terakhir + pintasan (Unggah, Pemberian Akses) + jumlah kolom baru belum diklasifikasi ulang (kolom `sensitif` yang dibuat dari unggahan dan belum pernah diubah). Pimpinan: ringkasan rekap (API-090). PIC: jumlah distribusi aktif + tautan ke Data Saya + distribusi yang akan kedaluwarsa < 48 jam.
- **Acceptance criteria:**
  - AC-091-1: Given PIC dengan 1 distribusi aktif, Then beranda menampilkan "1 data siap diunduh".

### 9.13 Lokalisasi

#### FR-100 — Antarmuka dwibahasa (ID default, EN)
- **Status:** New · **Priority:** Must · **Actor:** semua
- **Description:** semua teks UI melalui `react-i18next` (`t('...')`); file `frontend/src/locales/id.json` & `en.json`; pemilih bahasa di header MainLayout & AuthLayout; pilihan disimpan di `localStorage` (`prism.lang`); axios mengirim `Accept-Language`; backend middleware `SetLocale` (id|en, default id) untuk pesan validasi & error; `<html lang>` diperbarui.
- **Tidak diterjemahkan:** nama divisi, nama kolom, nilai data, isi audit metadata.
- **Business rules:** BR-080.
- **Acceptance criteria:**
  - AC-100-1: Given bahasa EN, When submit form kosong, Then pesan validasi dari backend dalam bahasa Inggris.
  - AC-100-2: Given localStorage kosong, Then UI berbahasa Indonesia.
  - AC-100-3: Given modal pernyataan dalam EN, When unduh, Then `pernyataan_unduhan.bahasa = en` dan teks yang ditampilkan = `isi_en` versi tersebut.
  - AC-100-4: Test memastikan semua key di `id.json` ada di `en.json` dan sebaliknya (TEST-121).

### 9.14 Operasional

#### FR-110 — Deployment Docker Compose
- **Status:** **Ditunda (v1.1)** — belum ada server (OQ-02/OQ-03); aplikasi dijalankan lokal dulu. Spesifikasi dipertahankan untuk saat server tersedia. · **Priority:** Must (saat ada server) · **Actor:** admin server
- **Description:** `docker compose up -d` di VPS Ubuntu menjalankan `nginx` (HTTPS, serve build React, try_files ke index.html, proxy `/api`, `/sanctum`, `/up` ke php-fpm), `app` (Laravel php-fpm), `scheduler` (image sama, `schedule:work`), `db` (PostgreSQL). Detail Bagian 27.
- **Acceptance criteria:**
  - AC-110-1: Given VPS bersih dengan Docker, When mengikuti `docs/DEPLOYMENT.md`, Then aplikasi dapat diakses via HTTPS dan login Admin berhasil.
  - AC-110-2: Given request HTTP port 80, Then 301 ke HTTPS.
  - AC-110-3: Given refresh di `/data-saya`, Then Nginx mengembalikan index.html (bukan 404).
  - AC-110-4: Container `app` restart → sesi user tetap valid (session driver database).

#### FR-111 — Backup terenkripsi & restore
- **Status:** **Ditunda (v1.1)** bersama Phase 11 — belum ada server. Selama dev lokal hanya dipakai data dummy, jadi tidak ada data pribadi yang perlu di-backup. · **Priority:** Must (saat ada server) · **Actor:** admin server
- **Description:** skrip `deploy/backup.sh` (dijalankan cron host harian 01:00 WIB): `pg_dump -Fc` dari container `db` → dienkripsi `gpg --encrypt --recipient <PRISM_BACKUP_GPG_RECIPIENT>` (kunci publik; kunci privat disimpan di luar VPS) → `/var/backups/prism/prism_YYYYMMDD_HHMM.dump.gpg` (permission 600) → retensi 14 harian + 12 bulanan (tanggal 1). Skrip `deploy/restore.sh` + prosedur di `docs/DEPLOYMENT.md`.
- **Acceptance criteria:**
  - AC-111-1: Given backup dibuat, Then file berekstensi `.gpg` dan tidak dapat dibaca `pg_restore` tanpa dekripsi.
  - AC-111-2: Given backup terdekripsi, When `restore.sh` ke DB kosong, Then jumlah baris `audit_logs`, `dataset_baris`, `pernyataan_unduhan` sama dengan sumber.
  - AC-111-3: Tidak ada file dump tak terenkripsi tersisa setelah skrip selesai (termasuk saat gagal — `trap` cleanup).

#### FR-112 — Health check & application log
- **Status:** Partial (`/up` bawaan Laravel ada) · **Priority:** Must · **Actor:** admin server
- **Description:** `/up` juga memeriksa koneksi DB (listener `DiagnosingHealth` menjalankan `select 1`); dipakai healthcheck Docker. Log aplikasi ke stderr container (`LOG_CHANNEL=stderr`, `LOG_LEVEL=notice` di production) + rotasi Docker (`json-file`, max-size 10m, max-file 5).
- **Acceptance criteria:**
  - AC-112-1: Given DB mati, When `GET /up`, Then 500.
  - AC-112-2: Given exception di production, Then respons JSON hanya `{"message":"Terjadi kesalahan pada server."}` tanpa stack trace, dan detail ada di log container.

---

## 10. BUSINESS RULES

### 10.1 Divisi & entitas
**BR-001** — Rule: divisi tidak pernah dihapus permanen; hanya `is_active = false`. Rationale: direferensikan audit log & pernyataan [USER]. Affected: FR-003. Edge cases: tidak ada route DELETE; FK tanpa `cascadeOnDelete`.

**BR-002** — Rule: nama divisi dinormalisasi `UPPERCASE(trim)` dan unik per `entitas_id`. Rationale: mencegah duplikat (kasus "DIVISI NIAGA DAN PEMASARAN"). Affected: FR-003. Edge cases: spasi ganda di tengah tidak dinormalisasi oleh kode saat ini → [REKOMENDASI] tambahkan `preg_replace('/\s+/', ' ')` di TASK-005.

**BR-003** — Rule: `kode` divisi opsional, maks 20 karakter, unik global bila diisi. Affected: FR-003.

**BR-004** — Rule: perubahan nama divisi menulis `divisi_riwayat` di transaksi yang sama dengan update. Affected: FR-003, FR-004. Edge: perubahan kode saja tidak menulis riwayat (hanya audit).

**BR-005** — Rule: semua divisi berada di entitas "PLN Pusat"; `direktorat_id` selalu NULL di v1; UI entitas/direktorat tidak ditampilkan. Rationale: [USER]. Affected: skema `divisi`.

**BR-006** — Rule: setiap tampilan event historis (audit log, riwayat unduhan, rekap) memakai nama divisi **yang berlaku saat event**. Implementasi: (a) snapshot `divisi_nama` disimpan di `pernyataan_unduhan` dan di `metadata.divisi_nama` audit yang menyangkut divisi; (b) untuk data tanpa snapshot, `Divisi::namaPada(Carbon $waktu)` = `nama_lama` dari riwayat pertama dengan `berlaku_mulai > $waktu`, atau nama sekarang bila tidak ada. Affected: FR-004, FR-063, FR-080, FR-090.

**BR-007** — Rule: divisi nonaktif → PIC-nya tidak dapat login/akses API (401), tidak menerima distribusi baru (FR-053), dan unduhan ditolak (410). Distribusi tidak diubah statusnya; bila divisi diaktifkan lagi sebelum `berlaku_sampai`, unduhan kembali bisa. Rationale: A-13; tanpa side effect yang sulit dibatalkan. Affected: FR-001, FR-053, FR-061.

### 10.2 User & autentikasi
**BR-010** — Rule: email disimpan lowercase dan unik. Affected: FR-010. Edge: login dengan huruf besar → dinormalisasi lowercase sebelum `Auth::attempt`.

**BR-011** — Rule: `pic_divisi` wajib punya `divisi_id` divisi aktif; `admin_hr`/`pimpinan` wajib `divisi_id = NULL`. Edge: mengubah peran PIC → pimpinan otomatis mengosongkan `divisi_id`.

**BR-012** — Rule: Admin HR tidak dapat menonaktifkan, mengubah peran, atau me-reset password dirinya sendiri melalui manajemen user.

**BR-013** — Rule: minimal satu `admin_hr` aktif harus selalu ada. Edge: dua admin saling menonaktifkan bersamaan → cek dilakukan dalam transaksi dengan `lockForUpdate()` pada baris admin aktif.

**BR-014** — Rule: password minimal 12 karakter, mengandung huruf dan angka; password baru ≠ password lama. Rationale: data pribadi; tanpa 2FA. Affected: FR-010, FR-011, FR-012.

**BR-015** — Rule: user baru, user hasil reset, dan Admin hasil seeder memiliki `must_change_password = true`; selama true, hanya whitelist FR-012 yang dapat diakses (403 `PASSWORD_HARUS_DIGANTI`). Rationale: A-17.

**BR-016** — Rule: setiap request terautentikasi memeriksa `user.is_active` dan (untuk PIC) `divisi.is_active`; bila gagal, sesi di-logout & 401. Rationale: penonaktifan harus efektif segera. Affected: semua API.

**BR-017** — Rule: login dibatasi 5 percobaan/menit per kombinasi (email lowercase + IP) dan 20/menit per IP. Affected: FR-001.

**BR-018** — Rule: reset password oleh Admin menghapus semua sesi user target (`DB::table('sessions')->where('user_id', ...)->delete()`).

### 10.3 Master Kolom
**BR-020** — Rule: `master_kolom.kode` (slug snake_case ASCII) dibuat sekali, unik, immutable; dipakai sebagai key di `dataset_baris.data`. Rationale: rename tidak merusak data lama.

**BR-021** — Rule: normalisasi header = `trim` → ganti semua whitespace beruntun (termasuk NBSP, newline) dengan satu spasi → `mb_strtolower`. Nilai ternormalisasi `nama_normal` dari setiap alias unik global di `master_kolom_alias`. Setiap kolom memiliki alias untuk nama resminya sendiri. Header dicocokkan hanya dengan `nama_normal` (exact match setelah normalisasi; tidak ada fuzzy match). Rationale: deterministik dan dapat diaudit. Edge: tanda baca berbeda ("No. KTP" vs "No KTP") dianggap berbeda → muncul sebagai `baru` → Admin memilih `alias`.

**BR-022** — Rule: mengganti nama resmi kolom menambahkan nama lama sebagai alias (bila belum ada) dalam transaksi yang sama.

**BR-023** — Rule: kolom baru (via UI atau via unggahan) default `klasifikasi = sensitif` dan tidak masuk paket mana pun.

**BR-024** — Rule: kolom tidak dihapus. Kolom `is_active = false`: (a) bila muncul di file, statusnya `nonaktif` dan **tidak diimpor**; (b) tidak dapat ditambahkan ke paket; (c) tidak ikut file unduhan walaupun masih tercantum di paket lama.

**BR-025** — Rule: klasifikasi:
- `umum` — atribut organisasi/jabatan yang tidak spesifik individu (company code, unit, posisi, jenjang, organisasi 1–13).
- `pribadi` — data pribadi yang bersifat umum menurut UU PDP atau melekat pada individu (NIP, nama, tanggal lahir, jenis kelamin, pendidikan, email kantor, tanggal-tanggal kepegawaian, status pernikahan).
- `sensitif` — data pribadi spesifik/berisiko tinggi: identitas negara (No KTP, NPWP), keuangan (rekening, bank, DPLK, pajak, skala gaji), kesehatan (golongan darah), alamat & telepon rumah, agama, sanksi/hukuman, serta kolom yang maknanya belum dikonfirmasi.
Klasifikasi bersifat informatif untuk Admin HR (badge + peringatan), **tidak** memblokir penambahan kolom ke paket. Rationale: keputusan kewenangan tetap pada Admin HR.

**BR-026** — Rule: kolom baru tidak dibagikan ke divisi mana pun sampai Admin HR menambahkannya ke paket kolom [USER]. Konsekuensi langsung dari BR-023 + BR-054.

### 10.4 Paket Kolom
**BR-031** — Rule: paket minimal memuat 1 kolom aktif.

**BR-033** — Rule: perubahan daftar kolom paket hanya berlaku untuk akses divisi pemiliknya, pada unduhan berikutnya divisi itu (A-09). UI menampilkan konfirmasi sebelum menyimpan. Unduhan yang sudah terjadi tetap tersimpan di `pernyataan_unduhan.kolom_diunduh`.

### 10.5 Dataset
**BR-034** — Rule: maksimal satu dataset `terbit` per `periode` (partial unique index `WHERE status = 'terbit'`). Rationale: single source of truth. Edge: koreksi → Tarik dulu lalu terbitkan pengganti.

**BR-035** *(diubah addendum v3, Bagian 38: semua sheet dibaca, ≤ 100 MB, batas baris/kolom per sheet)* — Rule: file harus `.xlsx` (dicek ekstensi + MIME + dapat dibuka PhpSpreadsheet), ≤ 20 MB, header di baris 1 sheet pertama, ≥ 1 baris data, ≤ 20.000 baris data, ≤ 300 kolom. Baris yang semua selnya kosong dilewati. Kolom dengan header kosong: bila seluruh selnya kosong diabaikan diam-diam; bila ada isi → 422 `HEADER_KOSONG` (nomor kolom).

**BR-036** — Rule: dua header yang sama setelah normalisasi, atau dua header berbeda yang terpetakan ke kolom master yang sama (mis. nama resmi + alias), → 422 `HEADER_DUPLIKAT`.

**BR-037** — Rule: harus ada header yang terpetakan ke kolom master ber-`kode = nip` (`is_kunci = true`); bila tidak → 422 `KOLOM_NIP_TIDAK_ADA`.

**BR-038** — Rule: impor hanya boleh dijalankan bila semua header `baru` sudah diberi keputusan (`kolom_baru` / `alias` / `abaikan`).

**BR-039** — Rule konversi nilai:
- Semua nilai disimpan sebagai **string** (atau `null` untuk sel kosong) setelah `trim`.
- Kolom `tanggal`: serial Excel → `Y-m-d`; string `d/m/Y`, `d-m-Y`, `d.m.Y`, `Y-m-d`, `d/m/Y H:i:s` → `Y-m-d`; gagal parse → simpan string asli + tambah `tanggal_tidak_valid`.
- Kolom `teks`/`angka`: sel numerik ditulis tanpa notasi ilmiah dan tanpa `.0` untuk bilangan bulat; bila bilangan ≥ 1e15 → tambah peringatan `angka_presisi_hilang` (Excel sudah membulatkan; mis. No KTP yang disimpan sebagai angka).
- Formula: dipakai nilai terhitung (calculated value).

**BR-040** — Rule: dataset tidak dihapus. `dibatalkan` menghapus `dataset_baris`; `terbit`/`ditarik` mempertahankan semua baris. File sementara dihapus saat `terbit`/`dibatalkan` atau oleh pembersih harian (24 jam). Dataset `terbit` tidak dapat diubah isinya.

### 10.6 Pemberian Akses & Distribusi
**BR-041** — Rule: `mode = recurring` → `dataset_id = NULL`; `mode = sekali` → `dataset_id` wajib, dataset berstatus `terbit`.

**BR-042** — Rule: maksimal satu akses `recurring` berstatus `aktif` per divisi — partial unique index. Satu paket kolom hanya dimiliki satu akses (unique index).

**BR-043** — Rule: pembuatan pemberian akses untuk banyak divisi bersifat atomik; satu item gagal → semua dibatalkan, respons menyebut divisi bermasalah.

**BR-044** — Rule: akses hanya untuk divisi aktif, dengan kolom yang aktif.

**BR-045** — Rule: saat dataset terbit, distribusi dibuat hanya untuk pemberian `recurring` + `aktif` dengan divisi aktif, satu per pemberian (unique `(pemberian_akses_id, dataset_id)`).

**BR-046** — Rule: pemberian `recurring` baru langsung menghasilkan distribusi untuk dataset `terbit` terbaru (berdasarkan `diterbitkan_pada`) bila ada (A-05).

**BR-047** — Rule: pencabutan pemberian akses memerlukan alasan 10–500 karakter, mengubah semua distribusi `aktif` miliknya menjadi `dicabut`, dan bersifat final untuk baris itu. Mengaktifkan kembali (FR-054) membuat baris akses baru dengan salinan paket; data pencabutan pada baris lama tetap utuh.

**BR-048** — Rule: penarikan dataset mengubah semua distribusinya yang `aktif` menjadi `dicabut` dan pemberian `sekali` yang menunjuk dataset itu menjadi `selesai`.

**BR-049** — Rule: maksimal satu distribusi `aktif` per (dataset, divisi) — partial unique index. Pemberian `sekali` yang akan menduplikasi distribusi aktif → 409; saat terbit, duplikasi dilewati (tidak error) dan dicatat di log aplikasi.

### 10.7 Unduh, Kedaluwarsa, Pernyataan
**BR-050** — Rule: `berlaku_sampai = tersedia_pada + 7 hari` (7×24 jam) [USER + A-01]. Konstanta `config('prism.masa_berlaku_hari') = 7` (env `PRISM_MASA_BERLAKU_HARI`).

**BR-051** — Rule: unduh ulang diizinkan tanpa batas jumlah selama distribusi berlaku [USER], dibatasi rate limit BR-059.

**BR-052** — Rule: endpoint unduh memeriksa **semua** syarat berikut pada setiap request, tanpa bergantung pada scheduler:
1. user aktif, role `pic_divisi`, `must_change_password = false`; (v1.1: aturan setara untuk role `pimpinan` ditetapkan di FR-065 setelah OQ-11 — syarat 2–3 tidak berlaku untuk Pimpinan karena tidak terikat divisi)
2. `distribusi.divisi_id = user.divisi_id`;
3. divisi aktif;
4. `distribusi.status = aktif` dan `berlaku_sampai > now()`;
5. dataset `status = terbit`;
6. paket kolom memiliki ≥1 kolom aktif yang ada di dataset.
Gagal 2 → 403 `BUKAN_DIVISI_ANDA`; gagal 3–5 → 410 `DISTRIBUSI_TIDAK_AKTIF`; gagal 6 → 409 `PAKET_KOLOM_TIDAK_VALID`.

**BR-053** — Rule: setiap unduhan wajib: `setuju = true`; `tujuan_penggunaan` diketik (frontend tidak mengisi otomatis dari unduhan sebelumnya, tidak memakai `autocomplete`), 20–500 karakter setelah trim, minimal 3 kata; `pernyataan_template_id` = template aktif. Satu event unduh = satu baris `pernyataan_unduhan`.

**BR-054** — Rule: isi file = semua baris `dataset_baris` dataset (urut `nomor_baris`); kolom = (kolom paket yang aktif) ∩ (kolom yang ada di `dataset_kolom` dengan status `dikenal`/`kolom_baru`/`alias`), urut `master_kolom.urutan`; header = nama resmi kolom saat unduh. Kolom lain **tidak pernah** dibaca ke memori exporter (proyeksi dilakukan sebelum menulis).

**BR-055** — Rule: semua sel ditulis bertipe string eksplisit (`DataType::TYPE_STRING`), sehingga nilai berawalan `=`, `+`, `-`, `@` tidak dieksekusi sebagai formula; kolom `tanggal` boleh ditulis sebagai string `Y-m-d`.

**BR-056** — Rule: `audit_logs` dan `pernyataan_unduhan` append-only (model + trigger DB).

**BR-057** — Rule: tepat satu `pernyataan_template` aktif. Template tidak dapat diubah/dihapus; perubahan redaksi = versi baru [USER].

**BR-058** — Rule: scheduler menandai distribusi lewat masa berlaku menjadi `kedaluwarsa` dan pemberian `sekali` yang semua distribusinya tidak aktif menjadi `selesai`; data tidak dihapus [USER].

**BR-059** — Rule: unduh dibatasi 10 request/menit per user (429).

### 10.8 Audit
**BR-060** — Rule: audit log hanya dapat ditambah; tidak ada endpoint/UI ubah/hapus [USER].

**BR-061** — Rule: audit metadata tidak boleh memuat password, hash password, token, cookie, isi `dataset_baris`, atau nilai kolom data pegawai (termasuk NIP). Boleh memuat: id objek, nama divisi/kolom/paket, nama file, hash file, jumlah, kode alasan, teks tujuan penggunaan (di `pernyataan_unduhan`, bukan di audit).

**BR-062** — (dihapus 2026-11-09 bersama pratinjau baris. Baris audit `dataset_dilihat` yang sudah ada tetap tersimpan dan ditampilkan.)

**BR-063** — Rule: audit log dapat dilihat Admin HR & Pimpinan; PIC tidak.

### 10.9 Lokalisasi
**BR-080** — Rule: bahasa default `id`; alternatif `en`; nilai lain di `Accept-Language` → `id`. Data domain (nama divisi/kolom/paket, nilai data) tidak diterjemahkan.

---

## 11. PERMISSION & AUTHORIZATION MATRIX

Keterangan: ✅ boleh · 👁 baca saja · ❌ tidak boleh (403). "Scope" = pembatasan data tambahan di query.

| Capability | admin_hr | pimpinan | pic_divisi | API |
|---|---|---|---|---|
| Login/logout, lihat profil sendiri, ganti password sendiri | ✅ | ✅ | ✅ | API-001…003, API-015 |
| Master Divisi: lihat, riwayat | ✅ | 👁 | ❌ | API-004, API-008 |
| Master Divisi: tambah/ubah/aktif-nonaktif | ✅ | ❌ | ❌ | API-005…007 |
| Hapus divisi | ❌ (tidak ada) | ❌ | ❌ | — |
| Kelola user (lihat/tambah/ubah/status) | ✅ (kecuali diri sendiri untuk status/peran) | ❌ | ❌ | API-010…013 |
| Reset password user lain | ✅ | ❌ | ❌ | API-014 |
| Master Kolom & alias | ✅ | ❌ | ❌ | API-020…025 |
| Paket kolom: lihat | ✅ | 👁 | ❌ | API-054 |
| Paket kolom: ubah, aktifkan kembali akses | ✅ | ❌ | ❌ | API-055, API-056 |
| Dataset: unggah/impor/terbit/batal/tarik | ✅ | ❌ | ❌ | API-040, 043, 045…047 |
| Dataset: daftar & detail metadata | ✅ | 👁 | ❌ | API-041, 042 |
| Pemberian akses: lihat | ✅ | 👁 | ❌ | API-050, 053 |
| Pemberian akses: beri/cabut | ✅ | ❌ | ❌ | API-051, 052 |
| Data Saya & unduh (dengan pernyataan) | ❌ | ✅ v1.1 — wajib tujuan + pernyataan; **kolom & endpoint menunggu OQ-11** (FR-065) | ✅ scope: divisinya | API-060, 062 (Pimpinan: ditetapkan v1.2) |
| Template pernyataan aktif: baca | ✅ | ✅ | ✅ | API-061 |
| Template pernyataan: daftar versi | ✅ | 👁 | ❌ | API-064 |
| Template pernyataan: buat versi baru | ✅ | ❌ | ❌ | API-065 |
| Riwayat unduhan | ✅ semua | 👁 semua | 👁 scope: divisinya | API-063 |
| Audit log | 👁 | 👁 | ❌ | API-080 |
| Ubah/hapus audit log atau pernyataan | ❌ (tidak ada) | ❌ | ❌ | — |
| Rekap | ✅ | ✅ | ❌ | API-090…092 |

**Prinsip penegakan:**
1. Semua otorisasi ditegakkan di backend: middleware `auth:sanctum` → `active` (BR-016) → `password.changed` (BR-015) → `role:...` (sudah ada, `EnsureRole`) pada grup route; scope data (divisi PIC) ditegakkan di query controller/service, bukan dari parameter klien.
2. `RoleGuard` dan penyaringan menu di `MainLayout` hanya kenyamanan UI, **bukan** kontrol keamanan.
3. Test otorisasi wajib untuk setiap endpoint: minimal satu test 403 per peran yang tidak berhak (TEST-134 menyapu seluruh route).
4. Model binding UUID: akses ke objek milik divisi lain menghasilkan 403 (bukan 404) untuk distribusi, karena keberadaan id sudah diketahui oleh PIC hanya bila ia memperolehnya; untuk objek admin, non-admin selalu 403 sebelum binding dievaluasi.

---

## 12. DATA MODEL

Konvensi (mengikuti kode yang ada): nama tabel Bahasa Indonesia singular (`divisi`, `entitas`, `divisi_riwayat`), kecuali tabel bawaan/sudah ada (`users`, `sessions`, `audit_logs`). Entitas yang id-nya tampil di URL memakai UUID (`HasUuids`); tabel bervolume/internal memakai `bigint` auto-increment. Timestamp `timestamptz` (Laravel `timestampsTz` tidak wajib; `timestamp` di PostgreSQL + app timezone UTC sudah konsisten — **jangan** mengubah kolom yang ada). JSON baru memakai `jsonb`.

### 12.1 ER Diagram

```mermaid
erDiagram
    ENTITAS ||--o{ DIVISI : memiliki
    DIVISI ||--o{ DIVISI_RIWAYAT : "riwayat nama"
    DIVISI ||--o{ USERS : "PIC"
    USERS ||--o{ AUDIT_LOGS : aktor
    MASTER_KOLOM ||--o{ MASTER_KOLOM_ALIAS : alias
    PAKET_KOLOM ||--o{ PAKET_KOLOM_ISI : berisi
    MASTER_KOLOM ||--o{ PAKET_KOLOM_ISI : dipakai
    DATASET ||--o{ DATASET_KOLOM : header
    MASTER_KOLOM ||--o{ DATASET_KOLOM : dipetakan
    DATASET ||--o{ DATASET_BARIS : baris
    DIVISI ||--o{ PEMBERIAN_AKSES : menerima
    PAKET_KOLOM ||--o{ PEMBERIAN_AKSES : "dipakai di"
    DATASET ||--o{ PEMBERIAN_AKSES : "mode sekali"
    PEMBERIAN_AKSES ||--o{ DISTRIBUSI : menghasilkan
    DATASET ||--o{ DISTRIBUSI : didistribusikan
    DISTRIBUSI ||--o{ PERNYATAAN_UNDUHAN : "event unduh"
    USERS ||--o{ PERNYATAAN_UNDUHAN : menandatangani
    PERNYATAAN_TEMPLATE ||--o{ PERNYATAAN_UNDUHAN : "versi disetujui"
```

### 12.2 Entitas yang sudah ada (tidak diubah kecuali dicatat)

**Entity: `entitas`** (ada) — Purpose: badan usaha; v1 hanya "PLN Pusat".
| Field | Type | Nullable | Default | Description | Validation |
|---|---|---|---|---|---|
| id | uuid | no | generated | PK | — |
| nama | varchar(255) | no | — | nama entitas | unik |
| created_at/updated_at | timestamp | yes | — | — | — |
PK: id · Unique: nama · Retention: permanen · Audit: tidak ada UI di v1.

**Entity: `divisi`** (ada)
| Field | Type | Nullable | Default | Description | Validation |
|---|---|---|---|---|---|
| id | uuid | no | generated | PK | — |
| kode | varchar(20) | yes | null | kode singkat | unik |
| nama | varchar(255) | no | — | nama UPPERCASE | unik per entitas |
| entitas_id | uuid | no | — | FK entitas | exists |
| direktorat_id | uuid | yes | null | disiapkan, belum dipakai | — |
| is_active | boolean | no | true | nonaktif menggantikan hapus | — |
| created_at/updated_at | timestamp | yes | — | — | — |
PK: id · FK: entitas_id → entitas.id · Unique: (entitas_id, nama), kode · Index: [REKOMENDASI] `is_active` tidak perlu (89 baris) · Retention: permanen · Audit: `divisi_*`.

> **Konflik yang diselesaikan — kolom paket di tabel divisi.** Lampiran A prompt menyarankan FK paket langsung di tabel divisi. PRD **tidak** menambahkannya. Alasan: (1) keputusan [USER] mewajibkan mode recurring/sekali per *pemberian akses*, sehingga relasi divisi–paket perlu atribut (mode, dataset, status, pemberi, alasan cabut) yang tidak muat di satu FK; (2) satu divisi mungkin punya lebih dari satu akses (mis. recurring + sekali tambahan), masing-masing dengan paketnya sendiri; (3) riwayat pemberian/pencabutan harus tersimpan. Relasi divisi–paket sepenuhnya melalui `pemberian_akses`.

**Entity: `divisi_riwayat`** (ada) — id bigint, divisi_id uuid FK, nama_lama, nama_baru, diubah_oleh bigint FK users nullable, berlaku_mulai timestamp, timestamps. Index: [REKOMENDASI baru] `(divisi_id, berlaku_mulai)` untuk `namaPada()` — migration baru TASK-006. Retention: permanen.

**Entity: `users`** (ada + kolom baru)
| Field | Type | Nullable | Default | Description | Validation |
|---|---|---|---|---|---|
| id | bigint | no | auto | PK | — |
| name | varchar(255) | no | — | nama lengkap | max 255 |
| email | varchar(255) | no | — | login, lowercase | unik, email |
| email_verified_at | timestamp | yes | — | bawaan Laravel, tidak dipakai | — |
| password | varchar(255) | no | — | bcrypt | BR-014 |
| remember_token | varchar(100) | yes | — | tidak dipakai (tanpa "ingat saya") | — |
| role | varchar(20) | no | 'pic_divisi' | admin_hr / pic_divisi / pimpinan | in list |
| divisi_id | uuid | yes | null | FK divisi | BR-011 |
| is_active | boolean | no | true | — | — |
| **must_change_password** | boolean | no | **true** | BARU — BR-015 | — |
| **password_changed_at** | timestamp | yes | null | BARU | — |
| **last_login_at** | timestamp | yes | null | BARU — untuk daftar user | — |
| created_at/updated_at | timestamp | yes | — | — | — |
Migration baru: `add_password_flags_to_users_table` (TASK-015). Default kolom `true` untuk setiap user **baru** — termasuk Admin HR dari seeder pada instalasi baru (A-17 tetap berlaku). User yang **sudah ada** saat migration dijalankan diisi `false` (keputusan v1.1, TASK-015): di production tidak ada user sebelum migration ini (instalasi baru menjalankan semua migration lalu seeder), sehingga yang terdampak hanya database development, dan aplikasi lokal tidak terkunci selama Phase 2. `CHECK (role IN ('admin_hr','pic_divisi','pimpinan'))` ditambahkan (`users_role_check`). Index: `divisi_id` (sudah dari FK di PostgreSQL? **Tidak** — PostgreSQL tidak membuat index FK otomatis; tambahkan index `users(divisi_id)`). Retention: permanen (tidak dihapus).

**Entity: `audit_logs`** (ada)
| Field | Type | Nullable | Default | Description |
|---|---|---|---|---|
| id | bigint | no | auto | PK |
| user_id | bigint | yes | — | FK users; NULL untuk system/anonim |
| action | varchar(50) | no | — | katalog 24.2 |
| object_type | varchar(50) | yes | — | `class_basename` model |
| object_id | varchar(64) | yes | — | id objek |
| metadata | json | yes | — | konteks (BR-061) |
| ip_address | varchar(45) | yes | — | IP klien (dari `X-Forwarded-For` via TrustProxies) |
| created_at | timestamp | no | now() | — |
Index: (object_type, object_id), created_at (ada); [baru] `(action, created_at)`, `(user_id, created_at)`. Trigger append-only (FR-081). Retention: permanen. Kolom `metadata` tetap `json` (tidak dikonversi ke jsonb — tidak ada kebutuhan query di dalamnya; menghindari migrasi data).

**Entity: `sessions`** (bawaan) — sesi database; dibersihkan oleh garbage collector Laravel.

**Tabel bawaan tidak dipakai:** `password_reset_tokens` (tanpa lupa password via email), `personal_access_tokens` (Sanctum mode SPA tidak memakai token) — dibiarkan, tidak dihapus (menghapus = migration tanpa manfaat). `cache`, `jobs` tetap (cache store database).

### 12.3 Entitas baru

**Entity: `master_kolom`** — Purpose: daftar kolom resmi.
| Field | Type | Nullable | Default | Description | Validation |
|---|---|---|---|---|---|
| id | bigint | no | auto | PK | — |
| kode | varchar(80) | no | — | slug immutable, key JSONB | unik, `^[a-z0-9_]+$` |
| nama | varchar(255) | no | — | nama resmi (header export) | BR-021 |
| klasifikasi | varchar(10) | no | 'sensitif' | umum/pribadi/sensitif | CHECK |
| tipe_data | varchar(10) | no | 'teks' | teks/tanggal/angka | CHECK |
| kategori | varchar(30) | no | 'lainnya' | kelompok tema di checklist paket kolom | CHECK |
| urutan | integer | no | — | urutan tampil & export | ≥1 |
| is_kunci | boolean | no | false | true hanya untuk NIP | maks 1 true (partial unique) |
| is_active | boolean | no | true | — | — |
| keterangan | text | yes | null | catatan Admin | max 1000 |
| dibuat_dari_dataset_id | uuid | yes | null | FK dataset; asal kolom dari unggahan. **Ditambahkan di migration TASK-030** (bersama tabel `dataset`), karena FK ke tabel yang belum ada tidak bisa dibuat di TASK-021 | — |
| klasifikasi_ditinjau | boolean | no | true | false bila dibuat dari unggahan & belum diubah Admin (FR-091) | — |
| created_at/updated_at | timestamp | yes | — | — | — |
PK: id · Unique: kode; partial unique `is_kunci WHERE is_kunci` · Index: urutan · Retention: permanen · Audit: `kolom_*`.

**Entity: `master_kolom_alias`** — Purpose: semua nama header yang dikenali.
| Field | Type | Nullable | Default | Description | Validation |
|---|---|---|---|---|---|
| id | bigint | no | auto | PK | — |
| master_kolom_id | bigint | no | — | FK master_kolom | — |
| nama | varchar(255) | no | — | header asli (untuk tampilan) | max 255 |
| nama_normal | varchar(255) | no | — | hasil normalisasi BR-021 | unik global |
| sumber | varchar(20) | no | 'manual' | seed/manual/rename/unggahan | — |
| created_at | timestamp | no | now() | — | — |
Unique: nama_normal · Index: master_kolom_id · Retention: permanen (hapus alias manual diizinkan, dicatat audit).

**Entity: `paket_kolom`** — daftar kolom milik satu akses divisi; tidak punya nama atau status sendiri.
| Field | Type | Nullable | Default | Description | Validation |
|---|---|---|---|---|---|
| id | uuid | no | generated | PK | — |
| dibuat_oleh | bigint | yes | — | FK users | — |
| created_at/updated_at | timestamp | yes | — | — | — |

**Entity: `paket_kolom_isi`** (pivot) — paket_kolom_id uuid FK, master_kolom_id bigint FK, created_at. PK komposit (paket_kolom_id, master_kolom_id). Index: master_kolom_id.

**Entity: `dataset`**
| Field | Type | Nullable | Default | Description | Validation |
|---|---|---|---|---|---|
| id | uuid | no | generated | PK | — |
| judul | varchar(150) | no | — | mis. "Data Pegawai Oktober 2026" | — |
| periode | date | no | — | tanggal 1 bulan periode | dari `Y-m` |
| status | varchar(12) | no | 'draft' | draft/siap/terbit/dibatalkan/ditarik | CHECK |
| nama_file_asli | varchar(255) | no | — | nama file unggahan (disanitasi) | — |
| ukuran_file | integer | no | — | byte | — |
| hash_file | char(64) | no | — | SHA-256 | — |
| path_file_sementara | varchar(255) | yes | — | path di disk `local` (privat); NULL setelah dihapus | — |
| jumlah_baris | integer | yes | — | terisi setelah impor | — |
| ringkasan_validasi | jsonb | yes | — | FR-042 | — |
| kolom_hilang | jsonb | yes | — | daftar `{master_kolom_id, kode, nama}` | — |
| diunggah_oleh | bigint | no | — | FK users | — |
| diimpor_pada | timestamp | yes | — | — | — |
| diterbitkan_oleh | bigint | yes | — | FK users | — |
| diterbitkan_pada | timestamp | yes | — | — | — |
| ditutup_oleh | bigint | yes | — | FK users (batal/tarik) | — |
| ditutup_pada | timestamp | yes | — | — | — |
| alasan_tutup | text | yes | — | alasan tarik | 10–500 |
| created_at/updated_at | timestamp | yes | — | — | — |
Unique: partial `(periode) WHERE status = 'terbit'` · Index: (status, periode), diterbitkan_pada · Retention: permanen (OQ-05).

**Entity: `dataset_kolom`** — Purpose: header file & pemetaannya.
| Field | Type | Nullable | Default | Description |
|---|---|---|---|---|
| id | bigint | no | auto | PK |
| dataset_id | uuid | no | — | FK dataset |
| posisi | smallint | no | — | indeks kolom di file (1-based) |
| header_asli | varchar(255) | no | — | teks header apa adanya |
| status_pemetaan | varchar(12) | no | — | `dikenal` / `baru` / `nonaktif` (saat unggah) → setelah keputusan: `kolom_baru` / `alias` / `abaikan` |
| master_kolom_id | bigint | yes | — | FK master_kolom; NULL bila `baru` belum diputuskan atau `abaikan` |
Unique: (dataset_id, posisi); partial unique (dataset_id, master_kolom_id) WHERE master_kolom_id IS NOT NULL.

**Entity: `dataset_baris`**
| Field | Type | Nullable | Default | Description |
|---|---|---|---|---|
| id | bigint | no | auto | PK |
| dataset_id | uuid | no | — | FK dataset (`cascadeOnDelete` tidak dipakai; hapus eksplisit saat batal) |
| nomor_baris | integer | no | — | nomor baris di Excel (≥2) |
| data | jsonb | no | — | `{"nip":"…","nama_lengkap":"…", …}` berkunci `master_kolom.kode`; hanya kolom yang diimpor |
Index: (dataset_id, nomor_baris) unique. Tidak ada GIN index (tidak ada query ke isi JSON). Ukuran perkiraan: 3.000 × ~3 KB ≈ 9 MB/bulan → ~110 MB/tahun. Retention: permanen sampai kebijakan OQ-05. Audit: akses isi hanya melalui pratinjau (diaudit) & unduh (diaudit).

**Entity: `pemberian_akses`**
| Field | Type | Nullable | Default | Description |
|---|---|---|---|---|
| id | uuid | no | generated | PK |
| divisi_id | uuid | no | — | FK divisi |
| paket_kolom_id | uuid | no | — | FK paket_kolom |
| mode | varchar(10) | no | — | recurring / sekali (CHECK) |
| dataset_id | uuid | yes | — | FK dataset; wajib bila sekali (CHECK `(mode='sekali') = (dataset_id IS NOT NULL)`) |
| status | varchar(10) | no | 'aktif' | aktif / dicabut / selesai (CHECK) |
| catatan | varchar(500) | yes | — | — |
| diberikan_oleh | bigint | no | — | FK users |
| dicabut_oleh | bigint | yes | — | FK users |
| dicabut_pada | timestamp | yes | — | — |
| alasan_cabut | varchar(500) | yes | — | — |
| created_at/updated_at | timestamp | yes | — | — |
Unique: partial `(divisi_id) WHERE mode='recurring' AND status='aktif'`; `paket_kolom_id` · Index: (status, mode), divisi_id · Retention: permanen.

**Entity: `distribusi`** — Purpose: hak unduh konkret satu divisi atas satu dataset dengan satu paket, berlaku 7 hari.
| Field | Type | Nullable | Default | Description |
|---|---|---|---|---|
| id | uuid | no | generated | PK (dipakai di URL unduh) |
| pemberian_akses_id | uuid | no | — | FK pemberian_akses |
| dataset_id | uuid | no | — | FK dataset |
| divisi_id | uuid | no | — | denormalisasi dari pemberian (query scope cepat) |
| paket_kolom_id | uuid | no | — | denormalisasi |
| tersedia_pada | timestamp | no | — | — |
| berlaku_sampai | timestamp | no | — | BR-050 |
| status | varchar(12) | no | 'aktif' | aktif / kedaluwarsa / dicabut (CHECK) |
| status_berubah_pada | timestamp | yes | — | — |
| created_at/updated_at | timestamp | yes | — | — |
Unique: (pemberian_akses_id, dataset_id); partial `(dataset_id, divisi_id) WHERE status='aktif'` · Index: (divisi_id, status), (status, berlaku_sampai) · Retention: permanen.

**Entity: `pernyataan_template`**
| Field | Type | Nullable | Default | Description |
|---|---|---|---|---|
| id | uuid | no | generated | PK |
| versi | integer | no | — | 1, 2, 3 … unik |
| isi_id | text | no | — | teks Bahasa Indonesia |
| isi_en | text | no | — | teks English |
| is_active | boolean | no | false | partial unique `WHERE is_active` |
| dibuat_oleh | bigint | yes | — | FK users (NULL untuk seed) |
| created_at | timestamp | no | now() | — |
Immutable (model menolak update kecuali `is_active` true→false; tidak ada endpoint ubah). Retention: permanen.

**Entity: `pernyataan_unduhan`** — Purpose: bukti pernyataan + event unduh (satu baris per unduhan).
| Field | Type | Nullable | Default | Description |
|---|---|---|---|---|
| id | uuid | no | generated | PK; dicantumkan di file (FR-064) |
| distribusi_id | uuid | no | — | FK distribusi |
| user_id | bigint | no | — | FK users — individu penandatangan |
| divisi_id | uuid | no | — | FK divisi (saat event) |
| divisi_nama | varchar(255) | no | — | snapshot nama divisi (BR-006) |
| dataset_id | uuid | no | — | FK dataset |
| paket_kolom_id | uuid | no | — | FK paket |
| pernyataan_template_id | uuid | no | — | FK template |
| pernyataan_versi | integer | no | — | snapshot versi |
| bahasa | varchar(2) | no | — | id / en (teks yang ditampilkan) |
| setuju | boolean | no | — | selalu true (CHECK) |
| tujuan_penggunaan | text | no | — | 20–500 karakter |
| kolom_diunduh | jsonb | no | — | `[{"kode":"nip","nama":"NIP"}, …]` |
| jumlah_baris | integer | no | — | — |
| nama_file | varchar(255) | no | — | nama file yang dikirim |
| hash_file | char(64) | no | — | SHA-256 file yang dikirim |
| ip_address | varchar(45) | no | — | — |
| user_agent | varchar(500) | yes | — | dipotong 500 |
| created_at | timestamp | no | now() | = waktu tanda tangan/unduh |
Index: (divisi_id, created_at), (user_id, created_at), (dataset_id), distribusi_id · Trigger append-only · Retention: permanen.
> **v1.1 — sudah diterapkan (keputusan 2026-11-05, TASK-041):** struktur untuk unduhan Pimpinan dibuat sekarang walau OQ-11 belum dijawab, karena cocok untuk opsi A maupun B: `distribusi_id`, `divisi_id`, `divisi_nama`, **dan `paket_kolom_id`** (opsi B tidak memakai paket) nullable, ditambah `peran_pengunduh` varchar(12) (`pic_divisi`/`pimpinan`) dengan CHECK `pernyataan_unduhan_pic_check`: baris `pic_divisi` wajib mengisi keempat kolom itu. Fitur unduh Pimpinan (FR-065) tetap **Blocked** sampai OQ-11 dijawab.

### 12.4 Relasi & konsistensi
- `users.divisi_id` → `divisi.id` (nullable). PIC pindah divisi: update `divisi_id`; bukti lama tetap menyimpan `divisi_id`/`divisi_nama` saat event.
- `pemberian_akses` 1—N `distribusi`; recurring menghasilkan satu distribusi per dataset terbit; sekali menghasilkan tepat satu.
- `distribusi` 1—N `pernyataan_unduhan` (unduh berkali-kali).
- Semua FK tanpa `ON DELETE CASCADE` (tidak ada penghapusan entitas inti); pengecualian: tidak ada.
- Satu-satunya penghapusan fisik: `dataset_baris` saat dataset `dibatalkan` dan saat impor ulang dalam status `draft`.

### 12.5 Konfigurasi aplikasi (`config/prism.php`, baru)
`masa_berlaku_hari` (7), `maks_ukuran_unggah_kb` (20480), `maks_baris` (20000), `maks_kolom` (300), `chunk_impor` (500), `rate_limit_unduh_per_menit` (10), `zona_waktu_tampilan` ('Asia/Jakarta'). Semua dibaca dari env dengan default di atas.

---

## 13. STATE MODEL

### 13.1 Dataset

```mermaid
stateDiagram-v2
    [*] --> draft: unggah (FR-040)
    draft --> siap: impor sukses (FR-042)
    draft --> draft: impor gagal (rollback)
    draft --> dibatalkan: batalkan (FR-045)
    siap --> terbit: terbitkan (FR-044)
    siap --> dibatalkan: batalkan (FR-045)
    terbit --> ditarik: tarik (FR-046)
    dibatalkan --> [*]
    ditarik --> [*]
```

| Transition | Siapa | Prerequisite | Side effect | Audit |
|---|---|---|---|---|
| — → draft | admin_hr | file valid (BR-035…037) | simpan file sementara, `dataset_kolom` | `dataset_diunggah` |
| draft → siap | admin_hr | semua header `baru` diputuskan; file sementara ada; lock baris | terapkan keputusan kolom/alias; insert `dataset_baris`; `ringkasan_validasi` | `dataset_diimpor` (+ `kolom_dibuat`/`kolom_alias_ditambah`) |
| draft/siap → dibatalkan | admin_hr | — | hapus `dataset_baris`, hapus file sementara | `dataset_dibatalkan` |
| siap → terbit | admin_hr | tidak ada `terbit` lain untuk periode sama | hapus file sementara; buat distribusi recurring (FR-053) | `dataset_diterbitkan`, `distribusi_dibuat`×N |
| terbit → ditarik | admin_hr | alasan 10–500 | distribusi aktif → dicabut; pemberian sekali → selesai | `dataset_ditarik` |

Transisi lain → 409 `STATUS_TIDAK_SESUAI`. Semua transisi memakai `lockForUpdate()` pada baris dataset di dalam transaksi.

### 13.2 Pemberian Akses

```mermaid
stateDiagram-v2
    [*] --> aktif: beri akses (FR-050)
    aktif --> dicabut: cabut (FR-052)
    aktif --> selesai: [sekali] distribusi kedaluwarsa (FR-070) / dataset ditarik (FR-046)
    dicabut --> [*]
    selesai --> [*]
```

| Transition | Siapa | Prerequisite | Side effect | Audit |
|---|---|---|---|---|
| — → aktif | admin_hr | BR-041…044 | distribusi awal (BR-046 / sekali) | `akses_diberikan`, `distribusi_dibuat` |
| aktif → dicabut | admin_hr | alasan | distribusi aktif → dicabut | `akses_dicabut` |
| aktif → selesai | SYSTEM / admin_hr (via tarik) | mode sekali; distribusinya tidak aktif | — | `akses_selesai` |

Recurring tidak pernah `selesai`; hanya `dicabut`.

### 13.3 Distribusi

```mermaid
stateDiagram-v2
    [*] --> aktif: terbit (recurring) / beri akses
    aktif --> kedaluwarsa: berlaku_sampai lewat (scheduler)
    aktif --> dicabut: cabut pemberian / tarik dataset
    kedaluwarsa --> [*]
    dicabut --> [*]
```

**Status efektif** (dipakai di semua respons API & penegakan): `aktif` hanya bila `status='aktif' AND berlaku_sampai > now()`; bila `status='aktif'` tapi waktu lewat → dilaporkan `kedaluwarsa`. Scheduler hanya menyelaraskan kolom `status` dengan kenyataan waktu.

| Transition | Siapa | Side effect | Audit |
|---|---|---|---|
| — → aktif | SYSTEM (saat terbit) / admin_hr (beri akses) | — | `distribusi_dibuat` |
| aktif → kedaluwarsa | SYSTEM | `status_berubah_pada` | `distribusi_kedaluwarsa` |
| aktif → dicabut | admin_hr | `status_berubah_pada` | tercakup di `akses_dicabut` / `dataset_ditarik` (metadata jumlah + id) |

### 13.4 User

`aktif` ⇄ `nonaktif` (admin_hr, BR-012/013; audit `user_diaktifkan`/`user_dinonaktifkan`). Flag ortogonal `must_change_password`: `true` → (ganti password) → `false`; `false` → (reset oleh admin) → `true`.

### 13.5 Divisi, Kolom, Template
- Divisi: `aktif` ⇄ `nonaktif` (admin_hr; BR-007).
- Master Kolom: `aktif` ⇄ `nonaktif` (admin_hr; BR-024).
- Pernyataan Template: `aktif` → `nonaktif` (otomatis saat versi baru dibuat); tidak pernah kembali aktif (versi baru dibuat bila perlu teks lama).

---

## 14. API CONTRACT

### 14.1 Konvensi umum
- Base path `/api`; JSON (`Accept: application/json`); request tulis memakai `Content-Type: application/json` kecuali unggah (multipart).
- **Autentikasi:** Sanctum SPA — cookie sesi + `X-XSRF-TOKEN` (axios `withCredentials` & `withXSRFToken` sudah diset di `services/api.js`). Semua endpoint kecuali API-001 dan `/up` memerlukan `auth:sanctum` + `active` + `password.changed` (kecuali whitelist BR-015).
- **Locale:** header `Accept-Language: id|en`.
- **Format sukses:** objek/array langsung (mengikuti kode yang ada, tanpa envelope `data` untuk objek tunggal). Daftar berpaginasi memakai format paginator Laravel `LengthAwarePaginator`:
  ```json
  { "data": [ ... ], "current_page": 1, "last_page": 4, "per_page": 25, "total": 87, "from": 1, "to": 25 }
  ```
  Query: `page` (≥1), `per_page` (default 25, maks 100). Daftar kecil yang tidak dipaginasi: divisi (≤ ~100), kolom (≤ 300), paket, template.
- **Format error** (Bagian 23): `{"message": "...", "code": "KODE_OPSIONAL", "errors": {"field": ["..."]}}` — `errors` hanya untuk 422.
- **Serialisasi:** pakai Eloquent API Resource untuk entitas baru (mengontrol field yang keluar; mencegah kebocoran `password` dll.). Endpoint yang sudah ada tetap mengembalikan model (sudah aman lewat `#[Hidden]`).
- **Waktu:** ISO 8601 UTC (`2026-10-28T03:15:00.000000Z`), ditampilkan WIB di frontend.
- **Idempotensi:** endpoint transisi status (terbitkan/batalkan/tarik/cabut/status) aman diulang: request kedua mengembalikan 409 `STATUS_TIDAK_SESUAI` tanpa side effect; `PATCH .../status` dengan nilai sama → 200 tanpa audit baru.

### 14.2 Endpoint yang sudah ada

**API-001 — `POST /api/login`** (Done; diubah TASK-008, TASK-017)
- Auth: guest. Rate limit: limiter `login` (BR-017) menggantikan `throttle:5,1`.
- Request: `{"email":"admin.hr@contoh.test","password":"••••"}`
- Response 200: `{"id":1,"name":"Admin HR","email":"…","role":"admin_hr","divisi_id":null,"divisi":null,"is_active":true,"must_change_password":true,"last_login_at":"…"}`
- Status: 200, 422 (kredensial/akun/divisi tidak aktif), 429.
- Sebelumnya frontend wajib `GET /sanctum/csrf-cookie` (sudah di `authAPI.login`).

**API-002 — `POST /api/logout`** (Done) — 204.

**API-003 — `GET /api/user`** (Done) — 200 objek user seperti API-001; 401 bila tidak login. Termasuk dalam whitelist BR-015.

**API-004 — `GET /api/divisi`** (Done) — Authz: admin_hr, pimpinan. 200 array `[{id,kode,nama,entitas_id,direktorat_id,is_active,created_at,updated_at}]` urut nama. Tanpa paginasi (filter & cari di klien).

**API-005 — `POST /api/divisi`** (Done) — admin_hr. Request `{"kode":"KOM","nama":"Divisi Komunikasi"}` → 201 objek divisi. 422 nama/kode kembar.

**API-006 — `PUT /api/divisi/{id}`** (Done) — admin_hr. Request `{"kode":null,"nama":"…"}` → 200. Riwayat ditulis bila nama berubah.

**API-007 — `PATCH /api/divisi/{id}/status`** (Done) — admin_hr. `{"is_active":false}` → 200.

**API-008 — `GET /api/divisi/{id}/riwayat`** (Done) — admin_hr, pimpinan → 200 `[{id,nama_lama,nama_baru,berlaku_mulai,pengubah:{id,name}}]`.

### 14.3 User & password

**API-010 — `GET /api/users`** — admin_hr. Query: `q` (nama/email, ILIKE), `role`, `divisi_id`, `status` (`aktif|nonaktif`), `page`, `per_page`. Response paginator; item: `{id,name,email,role,is_active,must_change_password,last_login_at,divisi:{id,nama}|null,created_at}`.

**API-011 — `POST /api/users`** — admin_hr.
```json
{"name":"Budi PIC","email":"budi@contoh.test","role":"pic_divisi","divisi_id":"9f0c…","password":"Sementara2026","password_confirmation":"Sementara2026"}
```
201 objek user. 422 validasi (FR-010).

**API-012 — `PUT /api/users/{id}`** — admin_hr. `{"name","email","role","divisi_id"}` (tanpa password). 200. 422 `TIDAK_BOLEH_UBAH_DIRI_SENDIRI` (ubah peran sendiri), `ADMIN_TERAKHIR`.

**API-013 — `PATCH /api/users/{id}/status`** — admin_hr. `{"is_active":false}` → 200; nonaktif juga menghapus sesi user. 422 BR-012/013.

**API-014 — `POST /api/users/{id}/reset-password`** — admin_hr. `{"password":"…","password_confirmation":"…"}` → 204. 422 bila target = diri sendiri.

**API-015 — `PUT /api/user/password`** — semua peran (whitelist BR-015). `{"password_lama":"…","password":"…","password_confirmation":"…"}` → 200 objek user (`must_change_password:false`). 422.

### 14.4 Master Kolom

**API-020 — `GET /api/kolom`** — admin_hr. Query: `q` (cari di nama & alias), `klasifikasi`, `status`. Tanpa paginasi (≤300). Item: `{id,kode,nama,klasifikasi,tipe_data,kategori,urutan,is_kunci,is_active,klasifikasi_ditinjau,keterangan,alias:[{id,nama,sumber}],jumlah_paket}`.

> Form Akses Divisi (admin_hr) memakai API-020. Pimpinan melihat isi paket melalui API-054 (tidak perlu API-020).

**API-021 — `POST /api/kolom`** — admin_hr. `{"nama":"Nomor BPJS","klasifikasi":"sensitif","tipe_data":"teks","urutan":133,"keterangan":null}` → 201. `kode` dibangkitkan.

**API-022 — `PUT /api/kolom/{id}`** — admin_hr. Field sama dengan API-021; `kode`/`is_kunci` diabaikan bila dikirim. Rename → alias otomatis. Mengubah `klasifikasi` men-set `klasifikasi_ditinjau=true`. 200.

**API-023 — `PATCH /api/kolom/{id}/status`** — admin_hr. `{"is_active":false}`. 422 bila `is_kunci` (NIP tidak dapat dinonaktifkan).

**API-024 — `POST /api/kolom/{id}/alias`** — admin_hr. `{"nama":"Tgl Lahir"}` → 201 alias. 422 bentrok.

**API-025 — `DELETE /api/kolom/{id}/alias/{aliasId}`** — admin_hr. 204. 422 bila alias = nama resmi kolom saat ini (`ALIAS_NAMA_RESMI`). (Ini satu-satunya DELETE di aplikasi; yang dihapus hanya data konfigurasi pencocokan, dicatat audit.)

### 14.5 Paket Kolom

Paket kolom dikelola lewat Akses Divisi, lihat API-054…API-056 di 14.7. Tidak ada endpoint terpisah.

### 14.6 Dataset

**API-040 — `POST /api/dataset`** — admin_hr. `multipart/form-data`: `judul`, `periode` (`2026-10`), `file`.
Response 201:
```json
{
  "id":"0b6e…","judul":"Data Pegawai Oktober 2026","periode":"2026-10","status":"draft",
  "nama_file_asli":"pegawai_okt.xlsx","ukuran_file":2840211,"jumlah_kolom_file":134,
  "pemetaan":[
    {"posisi":1,"header_asli":"Personel Number","status_pemetaan":"dikenal","master_kolom":{"id":1,"kode":"personel_number","nama":"Personel Number","klasifikasi":"pribadi"}},
    {"posisi":133,"header_asli":"Nomor BPJS","status_pemetaan":"baru","master_kolom":null}
  ],
  "kolom_hilang":[{"id":65,"kode":"golongan_darah","nama":"Golongan Darah"}],
  "peringatan":[{"code":"FILE_PERNAH_DIUNGGAH","dataset_id":"…"}]
}
```
422 codes: `FILE_TIDAK_VALID`, `FILE_KOSONG`, `HEADER_KOSONG`, `HEADER_DUPLIKAT` (`errors.file` berisi daftar), `KOLOM_NIP_TIDAK_ADA`, `MELEBIHI_BATAS`. Rate limit: 10/menit per user. Timeout: header parsing ≤ 15 detik.

**API-041 — `GET /api/dataset`** — admin_hr, pimpinan. Query `status`, `periode_dari`, `periode_sampai`, `page`. Item: `{id,judul,periode,status,jumlah_baris,diunggah_oleh:{id,name},diterbitkan_pada,jumlah_distribusi_aktif,created_at}`.

**API-042 — `GET /api/dataset/{id}`** — admin_hr, pimpinan. Objek lengkap seperti API-040 + `ringkasan_validasi`, `distribusi_ringkas:{aktif,kedaluwarsa,dicabut}`, `alasan_tutup`, aktor & waktu tiap transisi.

**API-043 — `POST /api/dataset/{id}/impor`** — admin_hr.
```json
{"keputusan":[
  {"posisi":133,"aksi":"kolom_baru","nama":"Nomor BPJS","klasifikasi":"sensitif","tipe_data":"teks"},
  {"posisi":134,"aksi":"alias","master_kolom_id":28},
  {"posisi":135,"aksi":"abaikan"}
]}
```
200 objek dataset (`status:"siap"`, `ringkasan_validasi`). 409 `STATUS_TIDAK_SESUAI`, `FILE_SEMENTARA_HILANG`, `SEDANG_DIPROSES`; 422 `PEMETAAN_BELUM_LENGKAP`, `IMPOR_GAGAL`. Waktu proses s.d. 60 detik (Nginx `proxy_read_timeout 120s`, PHP `max_execution_time 120`). Idempotensi: lock baris + status; request kedua saat proses → 409 `SEDANG_DIPROSES` (lock `NOWAIT`).

**API-044** — dihapus 2026-11-09 (sebelumnya pratinjau isi baris dataset).

**API-045 — `POST /api/dataset/{id}/terbitkan`** — admin_hr. Body kosong. 200 `{…dataset, "distribusi_dibuat": 42}`. 409 `STATUS_TIDAK_SESUAI`, `PERIODE_SUDAH_TERBIT`.

**API-046 — `POST /api/dataset/{id}/batalkan`** — admin_hr. 200. 409.

**API-047 — `POST /api/dataset/{id}/tarik`** — admin_hr. `{"alasan":"File salah periode, diganti versi koreksi."}` → 200 `{…, "distribusi_dicabut": 40}`. 409/422.

### 14.7 Pemberian Akses & Distribusi

**API-050 — `GET /api/pemberian-akses`** — admin_hr, pimpinan. Query `divisi_id`, `mode`, `status`, `page`. Item: `{id,mode,status,divisi:{id,nama,is_active},paket_kolom:{id,jumlah_kolom},dataset:{id,judul,periode}|null,catatan,diberikan_oleh:{id,name},created_at,dicabut_pada,alasan_cabut,bisa_diaktifkan,distribusi_aktif:{id,berlaku_sampai}|null,masa_berlaku:{status,berlaku_sampai,sisa_hari}|null}`.

**API-051 — `POST /api/pemberian-akses`** — admin_hr.
```json
{"kolom_ids":[2,3,18],"divisi_ids":["…","…"],"mode":"recurring","dataset_id":null,"catatan":"Sesuai nota dinas 12/2026"}
```
201 `{"dibuat":[{id,divisi_id,distribusi:{id,berlaku_sampai}|null}]}`. 409 `AKSES_SUDAH_ADA` dengan `divisi_bermasalah:[{id,nama,alasan}]`. 422.

**API-052 — `POST /api/pemberian-akses/{id}/cabut`** — admin_hr. `{"alasan":"…"}` → 200 `{…, "distribusi_dicabut":1}`. 409 bila bukan `aktif`.

**API-054 — `GET /api/pemberian-akses/{id}`** dan **`GET /api/pemberian-akses/{id}/kolom`** — admin_hr, pimpinan. Detail satu akses, dan isi paketnya `[{id,kode,nama,klasifikasi,kategori,is_active,urutan}]`.

**API-055 — `PUT /api/pemberian-akses/{id}/kolom`** — admin_hr. `{"kolom_ids":[…],"catatan":"…"}`. Daftar kolom diganti seluruhnya, hanya untuk akses ini. 409 `STATUS_TIDAK_SESUAI` bila bukan `aktif`.

**API-056 — `POST /api/pemberian-akses/{id}/aktifkan-kembali`** — admin_hr. `{"alasan":"…"}` → 201, akses baru (FR-054).

**API-053 — `GET /api/distribusi`** — admin_hr, pimpinan. Query `dataset_id`, `divisi_id`, `status_efektif` (`aktif|kedaluwarsa|dicabut`), `page`. Item: `{id,dataset:{id,judul,periode},divisi:{id,nama},paket_kolom:{id,jumlah_kolom},mode,tersedia_pada,berlaku_sampai,status_efektif,jumlah_unduhan,unduhan_terakhir_pada}`.

### 14.8 Data Saya, Pernyataan, Unduh

**API-060 — `GET /api/data-saya`** — pic_divisi. Scope otomatis `user.divisi_id`. Query `riwayat=1` untuk menyertakan non-aktif 90 hari. Item: `{id,dataset:{id,judul,periode},jumlah_kolom,tersedia_pada,berlaku_sampai,status_efektif,jumlah_unduhan_divisi}`.

**API-060b — `GET /api/data-saya/{id}`** — pic_divisi; 403 bila bukan divisinya. `{…item API-060, kolom:[{kode,nama,klasifikasi}], kolom_tidak_tersedia:[{kode,nama}], jumlah_baris}`.

**API-061 — `GET /api/pernyataan/aktif`** — semua peran. `{"id":"…","versi":1,"isi_id":"…","isi_en":"…","created_at":"…"}`.

**API-062 — `POST /api/data-saya/{id}/unduh`** — pic_divisi.
- Request: `{"pernyataan_template_id":"…","setuju":true,"tujuan_penggunaan":"Penyusunan daftar undangan town hall Divisi Komunikasi November 2026","bahasa":"id"}`
- Response 200: binary `application/vnd.openxmlformats-officedocument.spreadsheetml.sheet`; header `Content-Disposition: attachment; filename="PRISM_2026-10_KOMUNIKASI-KORPORAT-DAN-TJSL_20261028T1015.xlsx"`, `X-Pernyataan-Id: <uuid>`, `Cache-Control: no-store`. (Nginx: `Access-Control-Expose-Headers` tidak diperlukan karena same-origin.)
- Error: 403 `BUKAN_DIVISI_ANDA`, 409 `PERNYATAAN_BERUBAH` / `PAKET_KOLOM_TIDAK_VALID`, 410 `DISTRIBUSI_TIDAK_AKTIF`, 422, 429 (BR-059). Error dikembalikan sebagai JSON; frontend memanggil dengan `responseType: "blob"` dan mem-parse blob JSON saat status ≥ 400.
- Idempotensi: tidak idempoten — setiap request sukses adalah event unduh baru (sesuai [USER]); frontend menonaktifkan tombol selama request untuk mencegah double click.
- Timeout: ≤ 15 detik untuk 3.000 × 132 (NFR-P04).

**API-063 — `GET /api/unduhan`** — semua peran; scope PIC = divisinya. Query `dari`, `sampai` (tanggal WIB), `divisi_id`, `user_id`, `dataset_id`, `page`. Item: `{id,created_at,user:{id,name,email},divisi_id,divisi_nama,dataset:{id,judul,periode},pernyataan_versi,bahasa,tujuan_penggunaan,jumlah_kolom,jumlah_baris,ip_address}`.

**API-063b — `GET /api/unduhan/{id}`** — sama scope. Tambahan: `kolom_diunduh`, `hash_file`, `nama_file`, `user_agent`, `pernyataan_teks` (teks versi & bahasa yang disetujui).

**API-064 — `GET /api/pernyataan-template`** — admin_hr, pimpinan. Array semua versi (terbaru dulu) `{id,versi,is_active,isi_id,isi_en,dibuat_oleh,created_at,jumlah_dipakai}`.

**API-065 — `POST /api/pernyataan-template`** — admin_hr. `{"isi_id":"…","isi_en":"…"}` → 201 versi baru (aktif).

### 14.9 Audit & Rekap

**API-080 — `GET /api/audit-log`** — admin_hr, pimpinan. Query: `dari`, `sampai` (default 7 hari; rentang maks 366 hari → 422), `action[]`, `user_id`, `object_type`, `object_id`, `page`, `per_page` (default 50, maks 100). Item: `{id,created_at,user:{id,name,email}|null,action,object_type,object_id,metadata,ip_address}`.

**API-090 — `GET /api/rekap/ringkasan`** — admin_hr, pimpinan. `{"dataset_terbaru":{id,judul,periode,diterbitkan_pada,jumlah_baris}|null,"distribusi":{"total":45,"aktif":40,"sudah_unduh":31,"belum_unduh":14},"unduhan_30_hari":118,"pengguna_aktif":97}`.

**API-091 — `GET /api/rekap/divisi`** — admin_hr, pimpinan. Query `dataset_id` (default terbaru), `page`. Item: `{divisi:{id,nama},paket_kolom:{id,jumlah_kolom},mode,status_efektif,berlaku_sampai,jumlah_unduhan,pengunduh_terakhir:{id,name}|null,unduhan_terakhir_pada}`.

**API-092 — `GET /api/rekap/pengguna`** — admin_hr, pimpinan. Query `dari`, `sampai` (default 30 hari), `divisi_id`, `page`. Item: `{user:{id,name,email},divisi:{id,nama},jumlah_unduhan,jumlah_dataset,unduhan_terakhir_pada}`.

**API-093 — `GET /api/rekap/beranda`** — admin_hr, pimpinan (2026-11-08, Dashboard). `{statistik:{dataset_terbit, divisi_berakses, contoh_divisi[≤3 nama], unduhan_7_hari}, aktivitas:[{id, created_at, action, pelaku:{id,nama,peran,divisi}|null, objek:{jenis: unduhan|dataset|akses|pernyataan|lain, id, label, dataset_id?}}]}` — 5 audit terakhir dari aksi `data_diunduh`, `dataset_diunggah/diterbitkan/dibatalkan/ditarik`, `akses_diberikan/dicabut`, `pernyataan_template_dibuat`; label dimuat per jenis tanpa N+1; `pelaku.divisi` = snapshot nama divisi pengunduh (BR-006).

### 14.10 Operasional

**API-110 — `GET /up`** — publik (hanya dari jaringan internal Docker/Nginx; [REKOMENDASI] Nginx membatasi `/up` ke `127.0.0.1` dan jaringan docker). 200 / 500 (FR-112).

### 14.11 Ringkasan rate limit
| Limiter | Batas | Endpoint |
|---|---|---|
| `login` | 5/menit per email+IP; 20/menit per IP | API-001 |
| `unggah` | 10/menit per user | API-040, API-043 |
| `unduh` | 10/menit per user | API-062 |
| `api` | 120/menit per user | semua lainnya |

---

## 15. UI / UX SPECIFICATION

### 15.1 Prinsip
- **Desain visual final mengikuti desain Figma dari desainer tim.** Tampilan di repository saat ini sementara. PRD ini hanya menetapkan screen, route, peran, komponen, data, aksi, alur, dan state.
- Warna, font, ukuran, radius, dan bayangan didefinisikan sebagai token `@theme` di `frontend/src/index.css` (sudah ada: `--color-utama`, `--color-utama-muda`, `--color-latar`). Token tambahan dari Figma ditambahkan di sana (mis. `--color-bahaya`, `--color-sukses`, `--color-peringatan`, `--font-sans`), lalu komponen memakai kelas token (`bg-utama`, `text-bahaya`), bukan nilai hex langsung. Mengganti tampilan tidak boleh mengubah logika.
- Konvensi wajib (sudah dipakai): `React.lazy` + `Suspense`, `ProtectedRoute` → `MainLayout` → `RoleGuard`, `useOutletContext()` untuk user, satu `dataForm` + `handleChange` generik, state `loading`/`error`/`success`, komponen `LoadingSpinner`, `AlertBox`, `EmptyState`, `GenericTable`, `ErrorPage`; satu file service per fitur di `services/`.
- Semua teks via `t()` (FR-100).
- Desktop-first: lebar minimum yang didukung 1280 px; tabel lebar memakai scroll horizontal di dalam kartu (sudah di `GenericTable`). Tidak ada layout mobile khusus (NG-06), tetapi halaman tidak boleh rusak di 1024 px.
- Komponen modal memakai elemen native `<dialog>` (focus trap & Esc bawaan browser). **shadcn/ui tidak ditambahkan di v1** kecuali desain Figma memerlukan komponen kompleks yang tidak dapat dibuat sederhana (combobox/date-range picker); bila ditambahkan, catat keputusan di PRD (Bagian 20) — mengikuti [USER] "ditambahkan saat fiturnya dibutuhkan".

### 15.2 Komponen reusable

| Komponen | Status | Dipakai di | Spesifikasi singkat |
|---|---|---|---|
| `Loading` | ada | Suspense fallback, ProtectedRoute | layar penuh |
| `LoadingSpinner` | ada | semua daftar | prop `text` |
| `AlertBox` | ada | semua form/daftar | `type`: success/error/info; [baru] tambah `warning` |
| `EmptyState` | ada | semua daftar | prop `text`; [baru] prop opsional `action` (tombol) |
| `GenericTable` | ada | semua tabel | `columns`, `data`, `renderRow`; [baru] prop opsional `keyField` (default `id`) |
| `ErrorPage` | ada | 403/404, route `*` | `code`, `description` |
| `ProtectedRoute` | ada | App | [ubah] redirect ke `/ganti-password` bila `must_change_password` |
| `RoleGuard` | ada | App | `roles` |
| `Modal` | **baru** | riwayat divisi, reset password, keputusan kolom, pernyataan, cabut, tarik, konfirmasi | `<dialog>`; props `open`, `title`, `onClose`, `children`, `footer`; Esc menutup kecuali `busy` |
| `ConfirmDialog` | **baru** | aksi status/destruktif | di atas `Modal`; props `message`, `confirmText`, `danger`, `requireReason` (textarea alasan 10–500) |
| `Pagination` | **baru** | daftar berpaginasi | props `meta` (paginator Laravel), `onPageChange`; tombol sebelumnya/berikutnya + info "x–y dari z" |
| `StatusBadge` | **baru** | divisi, user, dataset, pemberian, distribusi | props `status`; peta status → label i18n + token warna |
| `KlasifikasiBadge` | **baru** | kolom, paket, modal unduh | `umum`/`pribadi`/`sensitif` |
| `ChecklistPicker` | **baru** | pilih kolom (paket), pilih divisi (pemberian akses) | props `items`, `selected`, `onChange`, `groupBy` (opsional), `searchPlaceholder`; cari, pilih semua hasil cari, hitung terpilih |
| `FilterBar` | **baru** (opsional) | daftar dengan filter | wadah input cari + select; boleh inline seperti `Divisi.jsx` |
| `DateTime` | **baru** | semua tabel | format WIB `dd MMM yyyy HH:mm` via `Intl.DateTimeFormat(locale, {timeZone:'Asia/Jakarta'})` |
| `LanguageSwitcher` | **baru** | MainLayout, AuthLayout | ID/EN |

### 15.3 Screens

Kolom "State" berlaku untuk seluruh screen: **Loading** = `LoadingSpinner` di area konten (form tetap terlihat tetapi `disabled`); **Error** = `AlertBox type=error` dengan pesan dari `getErrorMessage` (+ tombol "Coba lagi" untuk gagal muat); **Success** = `AlertBox type=success` 3 detik; **Disabled** = tombol submit `disabled` selama request dan berlabel "Menyimpan…"/"Memproses…".

**SCR-01 Login** — Route `/login` · Roles: guest · Status: ada (ubah: i18n, LanguageSwitcher, 429 sudah ditangani).
- Components: AuthLayout, form email/password, AlertBox. Primary: Masuk. Secondary: teks "Lupa password? Hubungi Admin HR".
- Data: — · Validation: HTML `required`, `type=email`; error backend generik.
- Navigation: sukses → `/` atau `/ganti-password`.
- A11y: label terhubung `htmlFor` (sudah), `autocomplete` username/current-password (sudah).

**SCR-02 Ganti Password** — `/ganti-password` · semua peran (di bawah ProtectedRoute, tanpa MainLayout menu bila wajib ganti).
- Components: form 3 field, AlertBox. Primary: Simpan. Secondary: Logout (bila wajib).
- Validation: min 12, huruf+angka, konfirmasi sama (cek klien + server). Teks bantuan aturan password.
- Navigation: sukses → `/`.

**SCR-03 Beranda** — `/` · semua (konten per peran, FR-091).
- Admin HR: kartu dataset terakhir (status, periode, tombol ke detail), jumlah kolom perlu ditinjau, pintasan Unggah & Beri Akses.
- Pimpinan: ringkasan API-090 + tautan Rekap.
- PIC: jumlah data siap unduh, daftar yang kedaluwarsa < 48 jam, tombol ke Data Saya.
- Empty: "Belum ada dataset terbit."

**SCR-04 Master Divisi** — `/divisi` · admin_hr (tulis), pimpinan (baca) · Status: ada (tambah tombol Riwayat + modal, i18n).
- Data: kode, nama, status; ringkasan jumlah aktif.
- Modal Riwayat: tabel nama lama → baru, oleh, waktu. Empty: "Belum ada perubahan nama."

**SCR-05 Pengguna** — `/pengguna` · admin_hr.
- Components: FilterBar (cari, peran, divisi, status), GenericTable, Pagination, Modal form tambah/ubah, Modal reset password, ConfirmDialog status.
- Data: nama, email, peran, divisi, status, wajib ganti password (ikon), login terakhir.
- Primary: Tambah Pengguna. Row actions: Ubah, Reset Password, Aktifkan/Nonaktifkan (disembunyikan untuk baris diri sendiri).
- Validation: divisi wajib & hanya tampil bila peran PIC; password hanya saat tambah.
- Empty: "Belum ada pengguna yang cocok."

**SCR-06 Master Kolom** — `/kolom` · admin_hr.
- Components: FilterBar (cari nama/alias, klasifikasi, status, "perlu ditinjau"), tabel (urutan, nama, kode, klasifikasi badge, tipe, alias (ringkas, +N), jumlah paket, status), Modal form, panel/modal alias (daftar + tambah + hapus).
- Primary: Tambah Kolom. Row: Ubah, Alias, Aktif/Nonaktif (NIP: aksi nonaktif disabled + tooltip).
- Warning: mengubah nama menampilkan info "Nama lama akan disimpan sebagai alias."

**SCR-09 Dataset (daftar)** — `/dataset` · admin_hr, pimpinan (baca).
- Data: judul, periode, status badge, jumlah baris, diunggah oleh, diterbitkan pada, distribusi aktif.
- Primary (admin): Unggah Dataset. Filter: status, periode.
- Empty: "Belum ada dataset. Unggah file Excel bulanan untuk memulai."

**SCR-10 Unggah Dataset** — `/dataset/unggah` · admin_hr.
- Components: input judul, input `type=month` periode, input file (`accept=".xlsx"`), info batas (xlsx, ≤20 MB, header baris 1, sheet pertama).
- Primary: Unggah. Loading: "Membaca header…" (tombol disabled; navigasi keluar memunculkan `beforeunload`).
- Error 422: tampilkan pesan per code (HEADER_DUPLIKAT menampilkan daftar header).
- Navigation: sukses → `/dataset/:id`.

**SCR-11 Detail Dataset** — `/dataset/:id` · admin_hr (aksi), pimpinan (baca).
Bagian berurutan, tampil sesuai status:
1. Header: judul, periode, status badge, metadata file, aktor & waktu transisi, peringatan (`FILE_PERNAH_DIUNGGAH`).
2. **Pemetaan kolom** (draft): tiga kelompok — *Kolom baru (perlu keputusan)* dengan pilihan radio per baris (Daftarkan baru → field nama & klasifikasi & tipe; Nama baru dari kolom lama → select kolom (hanya kolom aktif yang belum dipakai header lain); Abaikan); *Kolom hilang* (AlertBox warning, daftar); *Kolom dikenal* (collapsible, header asli → kolom master). Primary: **Konfirmasi & Impor** (disabled sampai semua keputusan terisi). Loading: "Mengimpor 3.000 baris… jangan tutup halaman" (perkiraan ≤ 60 detik).
3. **Ringkasan validasi** (siap/terbit): jumlah baris, NIP kosong/duplikat (daftar nomor baris), tanggal tidak valid, angka presisi hilang.
4. **Distribusi** (terbit/ditarik): tabel API-053 terfilter dataset.
- Aksi per status: draft → Konfirmasi & Impor, Batalkan; siap → Terbitkan (ConfirmDialog menyebut jumlah divisi recurring yang akan menerima), Batalkan; terbit → Tarik (ConfirmDialog `requireReason`).
- Error 409 `PERIODE_SUDAH_TERBIT`: AlertBox dengan tautan ke dataset terbit periode tsb.

**SCR-12 Akses Divisi (daftar)** — `/pemberian-akses` · admin_hr, pimpinan (baca).
- Tabs: **Daftar Akses** (API-050) & **Distribusi** (API-053).
- Data akses: Divisi, Paket Kolom (jumlah field, klik untuk daftar field per kategori), Jenis Akses (dataset bila Sekali), Masa Berlaku, Status, Tindakan.
- Tindakan (admin_hr): Ubah, Nonaktifkan (`requireReason`), Aktifkan Kembali (`requireReason`, hanya bila `bisa_diaktifkan`). Pimpinan: tanpa Tindakan dan tanpa tombol tambah, tetap bisa melihat daftar field.
- Data distribusi: dataset, divisi, paket kolom, tersedia, berlaku sampai, status efektif, jumlah unduhan.
- Filter: divisi, jenis akses, status. Primary: Tambah Akses.

**SCR-13 Akses Divisi (form)** — `/pemberian-akses/baru`, `/pemberian-akses/:id/ubah` · admin_hr.
- Bagian atas: Nama Divisi (checklist di dalam dropdown, bisa beberapa divisi) dan Mode Akses sejajar. Select dataset muncul bila Sekali.
- Legenda: hijau Rendah, oranye Sedang, merah Tinggi. Checklist field dua kolom per kategori, nama dari Master Kolom (132 baris), titik warna mengikuti klasifikasi dengan teks untuk pembaca layar dan tooltip.
- Tombol "Salin paket kolom dari divisi lain". Hasil salinan berdiri sendiri.
- Saat mengubah: divisi dan mode terkunci; simpan lewat ConfirmDialog ("hanya berlaku untuk unduhan berikutnya divisi ini").
- Error 409: daftar divisi bermasalah ditampilkan, pilihan tetap dipertahankan.

**SCR-14 Data Saya** — `/data-saya` · pic_divisi. (v1.1: Pimpinan juga mengunduh data; apakah memakai screen ini atau varian sendiri ditetapkan setelah OQ-11 — SCR-15 modal pernyataan dipakai ulang apa pun opsinya.)
- Data: kartu/tabel distribusi aktif (judul, periode, paket, jumlah kolom, tersedia, berlaku sampai, sisa waktu "6 hari 3 jam", jumlah unduhan divisi); bagian "Riwayat 90 hari" (kedaluwarsa/dicabut, tanpa tombol).
- Primary: Unduh → SCR-15.
- Empty: "Belum ada data yang dibagikan ke divisi Anda. Hubungi Admin HR bila Anda memerlukan data."
- Sisa waktu < 24 jam → badge peringatan.

**SCR-15 Modal Pernyataan & Unduh** — modal di SCR-14 · pic_divisi.
- Memuat paralel: API-061 & API-060b. Loading: spinner dalam modal; tombol disabled.
- Konten: judul dataset & periode; teks pernyataan versi aktif (bahasa UI) dalam area scroll; label "Versi n"; daftar kolom yang akan diunduh (badge klasifikasi) + jumlah baris; AlertBox info bila `kolom_tidak_tersedia` tidak kosong; textarea **Tujuan penggunaan** (kosong, `autocomplete="off"`, penghitung karakter 0/500, bantuan "Minimal 20 karakter, jelaskan keperluan spesifik"); checkbox "Saya telah membaca, memahami, dan menyetujui pernyataan di atas."
- Primary: **Setuju & Unduh** (disabled sampai checkbox + tujuan valid + tidak sedang memproses). Secondary: Batal.
- Sukses: file diunduh via blob + `URL.createObjectURL` + nama dari `Content-Disposition`; modal tertutup; AlertBox success "File berhasil diunduh. Bukti pernyataan tersimpan."; daftar dimuat ulang. Form direset (tujuan tidak disimpan untuk unduhan berikutnya).
- Error: 409 `PERNYATAAN_BERUBAH` → muat ulang teks, kosongkan checkbox, pesan "Pernyataan diperbarui, mohon baca kembali."; 410 → tutup modal, pesan, muat ulang daftar; 429 → pesan tunggu.
- A11y: fokus awal ke judul modal; textarea & checkbox berlabel; `aria-describedby` untuk aturan; pesan error diumumkan `role="alert"`.

**SCR-16 Riwayat Unduhan** — `/riwayat-unduhan` · semua peran (PIC: divisinya).
- Filter: rentang tanggal (`input type=date` ×2), divisi & user (admin/pimpinan), dataset. Tabel + Pagination. Klik baris → Modal detail (teks pernyataan yang disetujui, kolom diunduh, hash, IP, user agent).
- Empty: "Belum ada unduhan pada rentang ini."

**SCR-17 Audit Log** — `/audit-log` · admin_hr, pimpinan.
- Filter: rentang tanggal (default 7 hari), aksi (multi-select checkbox dalam dropdown/`ChecklistPicker` ringkas), user, object type. Tabel (waktu, pengguna, aksi (label i18n), objek, IP) + Pagination (50). Klik → Modal metadata JSON (pre-formatted, read-only).
- Tidak ada tombol hapus/ubah/ekspor.

**SCR-18 Rekap** — `/rekap` · admin_hr, pimpinan.
- Ringkasan (kartu angka), select dataset, tabs **Per Divisi** / **Per Individu** (rentang tanggal). Baris → `/riwayat-unduhan?divisi_id=…&dataset_id=…` atau `?user_id=…`.
- Empty: "Belum ada dataset terbit."
- Tanpa grafik di v1 (kartu angka + tabel cukup); grafik boleh ditambahkan bila desain Figma memintanya tanpa library tambahan (CSS bar) — keputusan desainer.

**SCR-19 Template Pernyataan** — `/pernyataan` · admin_hr (buat), pimpinan (baca).
- Daftar versi (versi, status, dibuat oleh/waktu, jumlah dipakai), panel teks ID/EN versi terpilih. Primary (admin): Buat Versi Baru → form 2 textarea → ConfirmDialog "Versi n akan menggantikan versi aktif untuk unduhan berikutnya."

**SCR-20 Error pages** — 403 (RoleGuard), 404 (`*`), 500 umum (ErrorBoundary [baru] di MainLayout menampilkan `ErrorPage code="500"`).

### 15.4 Menu per peran (MainLayout)

> **Penyederhanaan menu (2026-11-09, UI-05):** Admin HR punya 7 menu sejajar — Dashboard, Dataset, Akses Divisi (`/pemberian-akses`; tab Distribusi di dalam halaman, `?tab=distribusi`), Master Divisi (`/divisi`), Manajemen User (`/pengguna`), Template Pernyataan (`/pernyataan`), Riwayat Aktivitas (tab halaman: Unduhan `/riwayat-unduhan`, Audit Log `/audit-log`; Rekap `/rekap` lewat tombol di tab Unduhan). Pimpinan tetap: Dashboard, Dataset, Akses Divisi (tab Daftar Akses, Distribusi), Riwayat Aktivitas (tab Audit Log, Riwayat Unduhan, Rekap), Pernyataan Kerahasiaan, Pengaturan. PIC (UI-06): Dashboard, Dataset Tersedia (`/data-saya`), Riwayat Unduhan Saya (`/riwayat-unduhan`). Master Kolom (UI-07) tidak menjadi menu: Admin HR membukanya dari tombol "Kelola Kolom" di halaman Dataset (`/kolom` tetap; `urutan` tetap global). Pemetaan saat unggah berupa satu tabel Kolom Excel / Dipetakan ke; kolom baru di atas dengan pilihan jadikan kolom baru / alias / abaikan. Label sensitivitas di tampilan (UI-08): umum = Rendah/Low, pribadi = Sedang/Medium, sensitif = Tinggi/High; nilai database, API, dan logika akses tetap `umum`/`pribadi`/`sensitif`. Menu per peran ada di `frontend/src/navigasi.js`. Profil pengguna, Ganti Password, Logout, dan pemilih bahasa di header kanan atas. Tabel di bawah = hak akses per halaman (tidak berubah).

| Menu | Route | admin_hr | pimpinan | pic_divisi |
|---|---|---|---|---|
| Beranda | `/` | ✅ | ✅ | ✅ |
| Data Saya | `/data-saya` | | ⏳ OQ-11 | ✅ |
| Dataset | `/dataset` | ✅ | ✅ | |
| Pemberian Akses | `/pemberian-akses` | ✅ | ✅ | |
| Master Kolom | `/kolom` | ✅ | | |
| Master Divisi | `/divisi` | ✅ | ✅ | |
| Pengguna | `/pengguna` | ✅ | | |
| Riwayat Unduhan | `/riwayat-unduhan` | ✅ | ✅ | ✅ |
| Rekap | `/rekap` | ✅ | ✅ | |
| Audit Log | `/audit-log` | ✅ | ✅ | |
| Pernyataan | `/pernyataan` | ✅ | ✅ | |
| Ganti Password | `/ganti-password` (menu profil) | ✅ | ✅ | ✅ |

### 15.5 Alur antar screen (ringkas)

```mermaid
flowchart LR
    L[SCR-01 Login] -->|must_change_password| GP[SCR-02 Ganti Password]
    L --> B[SCR-03 Beranda]
    GP --> B
    B -->|admin| DS[SCR-09 Dataset] --> U[SCR-10 Unggah] --> DD[SCR-11 Detail Dataset]
    B -->|admin| PA[SCR-12 Pemberian Akses] --> FA[SCR-13 Beri Akses]
    FA -.butuh kolom.-> K[SCR-06 Master Kolom]
    B -->|pic| M[SCR-14 Data Saya] --> MP[SCR-15 Modal Pernyataan] --> RU[SCR-16 Riwayat Unduhan]
    B -->|pimpinan| R[SCR-18 Rekap] --> RU
    R --> AL[SCR-17 Audit Log]
```

### 15.6 Aksesibilitas (semua screen)
- Semantik: `<main>`, `<nav>`, `<table>` dengan `<th scope="col">`, `<button>` untuk aksi (bukan `<a>`/`<div>`), heading berurutan.
- Semua input punya `<label>`; error field terhubung `aria-describedby`; `AlertBox` sudah `role="alert"`.
- Navigasi keyboard penuh; fokus terlihat (`focus:ring` token); `<dialog>` modal mengembalikan fokus ke pemicu saat ditutup.
- Status tidak hanya dibedakan warna (badge memuat teks).
- Kontras teks ≥ 4.5:1 (desainer memverifikasi pada token).

### 15.7 Brief untuk desainer

**Konteks:** aplikasi internal desktop untuk distribusi data pegawai berisi data pribadi. Nuansa: tepercaya, jelas, tidak ramai. Bahasa UI Indonesia (default) & Inggris — sediakan ruang untuk teks Inggris yang lebih panjang ±30%.

**Aturan data mockup:** **jangan** memakai data pegawai asli. Gunakan data dummy (nama fiktif, NIP fiktif mis. `9X12345ZZ`, tanggal acak). Developer dapat membangkitkan file dummy dengan `php artisan prism:dummy-excel` (TASK-029).

**Yang perlu didesain (prioritas berurutan):**

| # | Screen | Tujuan | Peran | Data utama | Aksi | State yang wajib digambar |
|---|---|---|---|---|---|---|
| 1 | Layout utama (sidebar + header bahasa + menu profil) | navigasi | semua | nama user, peran, divisi | menu, ganti bahasa, ganti password, logout | menu per peran (3 varian) |
| 2 | SCR-14 Data Saya + SCR-15 Modal Pernyataan | PIC (dan Pimpinan, v1.1) mengunduh dengan pernyataan | PIC, Pimpinan (varian daftar untuk Pimpinan menyusul OQ-11) | dataset, periode, paket, berlaku sampai, sisa waktu; teks pernyataan, daftar kolom | Unduh; Setuju & Unduh | kosong; < 24 jam; kedaluwarsa; modal: memuat, tombol nonaktif, tujuan terlalu pendek, pernyataan berubah, sukses |
| 3 | SCR-11 Detail Dataset | tinjau pemetaan, impor, terbit | Admin | kolom baru/hilang/dikenal, ringkasan validasi, distribusi | Konfirmasi & Impor, Terbitkan, Batalkan, Tarik | draft (dengan kolom baru), impor berjalan, siap (dengan peringatan validasi), terbit, ditarik |
| 4 | SCR-10 Unggah Dataset | unggah file | Admin | judul, periode, file | Unggah | memuat, error header duplikat/NIP tidak ada |
| 5 | SCR-13 Akses Divisi + SCR-12 daftar | atur kewenangan | Admin | field per kategori, mode, divisi (89, bisa dicari), dataset | Simpan, Nonaktifkan, Aktifkan Kembali | konflik (409 daftar divisi), sukses |
| 7 | SCR-18 Rekap & SCR-03 Beranda (3 varian) | pemantauan | Pimpinan/Admin/PIC | angka ringkasan, tabel per divisi/individu | filter, buka riwayat | kosong |
| 8 | SCR-16 Riwayat Unduhan & SCR-17 Audit Log | akuntabilitas | semua / Admin+Pimpinan | tabel padat + modal detail | filter, paginasi | kosong, error |
| 9 | SCR-05 Pengguna, SCR-06 Master Kolom, SCR-04 Master Divisi, SCR-19 Pernyataan | konfigurasi | Admin | tabel + form modal | tambah/ubah/status/reset/alias | form error, konfirmasi |
| 10 | SCR-01 Login, SCR-02 Ganti Password, SCR-20 Error | — | — | — | — | error, 429 |

**Komponen lintas screen yang perlu varian di Figma:** tombol (primer, sekunder, bahaya, nonaktif, memuat), input/select/textarea/checkbox/radio (normal, fokus, error, disabled), `AlertBox` (success/error/info/warning), `StatusBadge` (aktif, nonaktif, draft, siap, terbit, dibatalkan, ditarik, dicabut, selesai, kedaluwarsa), `KlasifikasiBadge` (umum/pribadi/sensitif — harus dapat dibedakan tanpa warna), tabel (header, baris, hover, kosong, memuat), pagination, modal & confirm dialog (dengan/ tanpa field alasan), `ChecklistPicker`, empty state, kartu angka.

**Serah terima:** token (warna, font, ukuran teks, spasi, radius, bayangan) dalam format yang dapat dipetakan ke `@theme` Tailwind v4 (nama token + nilai).

---

## 16. EDGE CASES

| # | Case | Expected behavior |
|---|---|---|
| EC-01 | **Empty data** — belum ada dataset terbit / divisi tanpa distribusi / filter tanpa hasil | `EmptyState` dengan teks spesifik screen (Bagian 15.3); API mengembalikan `[]` / paginator kosong, bukan 404. |
| EC-02 | **Duplicate submission** — form tambah user/divisi dikirim dua kali | Tombol disabled saat request; backend unique constraint → request kedua 422 "sudah digunakan". |
| EC-03 | **Double click Terbitkan** | `lockForUpdate` + cek status di dalam transaksi; request kedua 409 `STATUS_TIDAK_SESUAI`; distribusi tidak dobel (unique index). |
| EC-04 | **Double click Setuju & Unduh** | Tombol disabled saat request; bila tetap dua request tiba, keduanya valid → dua bukti & dua file (sesuai aturan unduh ulang); tidak dianggap error. |
| EC-05 | **Network timeout saat impor** (browser terputus) | Proses PHP tetap selesai (`ignore_user_abort(true)` di endpoint impor); saat Admin membuka ulang detail, status `siap` atau `draft` + pesan error. Frontend menampilkan "Koneksi terputus. Muat ulang halaman untuk melihat status." |
| EC-06 | **Network timeout saat unduh** | Bukti sudah tercatat tetapi file mungkin tidak diterima; PIC dapat mengunduh ulang (bukti baru). Riwayat menunjukkan dua event — perilaku yang dapat diterima dan dijelaskan di bantuan. |
| EC-07 | **Expired session** (idle > 30 menit) | API 401 (atau 419 untuk CSRF) → interceptor redirect `/login`; input form hilang (diterima). Modal pernyataan yang sedang terbuka tidak mengirim apa pun. |
| EC-08 | **Unauthorized access** — PIC membuka `/dataset` via URL | `RoleGuard` → 403 page; API juga 403. PIC mengubah id distribusi di request → 403 `BUKAN_DIVISI_ANDA` + audit `unduh_ditolak`. |
| EC-09 | **Invalid input** — periode `2026-13`, tujuan 5 karakter, email salah | 422 dengan pesan per field (bahasa aktif); frontend menampilkan di `AlertBox`. |
| EC-10 | **Deleted referenced data** — divisi/kolom dinonaktifkan saat masih direferensikan | Tidak ada hapus fisik; referensi tetap valid. Divisi nonaktif → BR-007; kolom nonaktif → BR-024. |
| EC-11 | **Concurrent update** — dua Admin mengubah paket yang sama | Last-write-wins (skala kecil); audit mencatat keduanya dengan before/after. [REKOMENDASI] tidak perlu optimistic locking di v1. Dua Admin menerbitkan dua dataset periode sama → partial unique index → satu 409. |
| EC-12 | **Stale UI state** — PIC membuka Data Saya, distribusi kedaluwarsa sebelum klik unduh | Backend 410; frontend menutup modal, menampilkan pesan, memuat ulang daftar. Daftar menghitung sisa waktu dari `berlaku_sampai` (bukan status cache). |
| EC-13 | **Stale pernyataan** — Admin membuat versi baru saat modal PIC terbuka | 409 `PERNYATAAN_BERUBAH` → modal memuat teks baru, checkbox direset. |
| EC-14 | **Partial failure saat impor** (error di baris ke-2.501) | Seluruh transaksi rollback termasuk kolom baru/alias dari keputusan; dataset tetap `draft`; pesan menyebut nomor baris. |
| EC-15 | **Partial failure saat terbit** (insert distribusi gagal) | Transaksi rollback; dataset tetap `siap`; 500 dengan pesan umum; log error. |
| EC-16 | **Partial failure saat unduh** (gagal menulis XLSX) | File dibangun **sebelum** transaksi bukti; gagal → 500, tidak ada bukti/audit sukses; log error. Gagal insert bukti setelah file dibangun → file sementara dihapus, 500, tidak ada file terkirim. |
| EC-17 | **Failed external integration** | Tidak ada integrasi eksternal di v1. Ketergantungan eksternal satu-satunya: penerbitan sertifikat TLS (certbot) — gagal perpanjang → alert dari cron `certbot renew` log; sertifikat Let's Encrypt berlaku 90 hari, perpanjang dimulai H-30. |
| EC-18 | **Browser refresh** di halaman route SPA | Nginx `try_files … /index.html`; `ProtectedRoute` memulihkan sesi via `GET /api/user`. Refresh di tengah impor → lihat EC-05. Filter halaman tidak dipertahankan (kecuali query string untuk riwayat unduhan). |
| EC-19 | **Retry** — Admin mengulang impor setelah gagal | Diizinkan dari status `draft` selama file sementara ada; `dataset_baris` lama untuk dataset itu dihapus dulu dalam transaksi. |
| EC-20 | File Excel terproteksi password / rusak / sebenarnya .xls yang di-rename | 422 `FILE_TIDAK_VALID`. |
| EC-21 | Header mengandung spasi ganda, newline, NBSP, huruf berbeda | Normalisasi BR-021 → dikenali. |
| EC-22 | Header "Region (State, Province, Count" (terpotong di sumber) | Dicocokkan apa adanya (seed memakai teks terpotong sebagai nama & alias). |
| EC-23 | Dua header berbeda terpetakan ke kolom master sama (nama resmi + alias lama) | 422 `HEADER_DUPLIKAT` (BR-036). |
| EC-24 | Kolom NIP berisi angka (kehilangan nol di depan karena Excel) | Disimpan sebagaimana nilai sel; tidak dapat dipulihkan aplikasi → ringkasan validasi tidak mendeteksi; [REKOMENDASI] Admin memastikan kolom NIP berformat teks di sumber (dicantumkan di bantuan SCR-10). |
| EC-25 | No KTP 16 digit tersimpan sebagai angka di Excel | Peringatan `angka_presisi_hilang` (BR-039). |
| EC-26 | Sel tanggal berisi teks bebas ("-", "00.00.0000") | Disimpan string asli, dihitung `tanggal_tidak_valid`; `00.00.0000` diperlakukan kosong (`null`). |
| EC-27 | Sel diawali `=`, `+`, `-`, `@` | Disimpan sebagai teks; diekspor sebagai string (BR-055). |
| EC-28 | Header berisi karakter berbahaya (`<script>`) | Disimpan sebagai teks; React meng-escape otomatis; tidak memakai `dangerouslySetInnerHTML`. |
| EC-29 | Kolom baru diputuskan `alias` ke kolom yang juga ada di file | 422 (AC-041-3). |
| EC-30 | Paket memuat kolom yang hilang di dataset bulan ini | Kolom tidak ada di file; ditampilkan di modal (A-26). Bila **semua** kolom paket hilang → 409 `PAKET_KOLOM_TIDAK_VALID`. |
| EC-31 | Divisi berganti nama setelah unduhan | Riwayat & audit menampilkan nama lama (snapshot) (BR-006). |
| EC-32 | PIC dipindah ke divisi lain | Sesi berikutnya hanya melihat distribusi divisi baru; bukti lama tetap atas divisi lama. |
| EC-33 | Admin menonaktifkan divisi yang sedang punya distribusi aktif | PIC tidak bisa login; distribusi tetap `aktif` sampai kedaluwarsa; reaktivasi dalam masa berlaku memulihkan akses (BR-007). |
| EC-34 | Dataset terbit lalu pemberian recurring baru dibuat 6 hari kemudian | Distribusi baru berlaku 7 hari dari saat pemberian (A-05), bukan dari terbit. |
| EC-35 | Akses sekali untuk dataset yang sudah dibagikan ke divisi itu oleh recurring yang masih aktif | 409 (BR-049). |
| EC-36 | Scheduler container mati beberapa hari | Unduh tetap ditolak tepat waktu (BR-052); status tersinkron saat scheduler jalan lagi; healthcheck container memunculkan status unhealthy. |
| EC-37 | Jam server bergeser | Container memakai jam host (NTP via `systemd-timesyncd` di host — prasyarat di DEPLOYMENT.md). |
| EC-38 | Admin HR terakhir lupa password | Tidak ada lupa password; prosedur darurat di DEPLOYMENT.md: `php artisan prism:reset-admin {email}` (command CLI, butuh akses server, dicatat audit `password_direset` dengan aktor system). |
| EC-39 | File unggahan identik diunggah dua kali | Peringatan `FILE_PERNAH_DIUNGGAH`, tidak memblokir. |
| EC-40 | Excel memiliki beberapa sheet | Hanya sheet pertama dibaca; info di SCR-10. |
| EC-41 | 3.000+ baris dengan sel sangat panjang (> 32.767 karakter, batas Excel) | Nilai dipotong 32.767 saat ekspor + log warning (kasus teoretis). |

---

## 17. NON-FUNCTIONAL REQUIREMENTS

**Lingkungan referensi** untuk target performa: VPS 4 vCPU, 8 GB RAM, SSD; satu instance tiap container (A-23).

### Performance
| ID | Requirement | Target |
|---|---|---|
| NFR-P01 | Endpoint baca biasa (daftar, detail) | p95 ≤ 500 ms |
| NFR-P02 | Unggah + baca header (file 3.000 × 132, ±3 MB) | ≤ 15 detik |
| NFR-P03 | Impor 3.000 baris × 132 kolom | ≤ 60 detik; memori PHP ≤ 512 MB |
| NFR-P04 | Unduh 3.000 baris × 132 kolom (kasus terberat) | ≤ 15 detik; 18 kolom ≤ 5 detik |
| NFR-P05 | Pengguna bersamaan | 30 user aktif bersamaan, 10 unduhan bersamaan tanpa error |
| NFR-P06 | Paginasi | semua daftar yang dapat tumbuh tanpa batas (users, dataset, pemberian, distribusi, unduhan, audit, rekap pengguna) wajib server-side pagination |
| NFR-P07 | Bundle frontend | route-level code splitting (sudah: `React.lazy`); JS awal ≤ 300 KB gzip |

### Reliability
- NFR-R01: semua operasi multi-tabel (impor, terbit, tarik, cabut, beri akses bulk, unduh-bukti, ubah nama divisi/kolom) dalam transaksi DB.
- NFR-R02: tidak ada retry otomatis di backend untuk operasi tulis; frontend tidak me-retry otomatis request POST. Request GET boleh di-retry manual via tombol "Coba lagi".
- NFR-R03: container `restart: unless-stopped`; healthcheck `app` (`/up`), `db` (`pg_isready`), `nginx` (`/healthz` statis), `scheduler` (cek proses `schedule:work`).
- NFR-R04: penegakan masa berlaku tidak bergantung scheduler (BR-052).
- NFR-R05: graceful failure — error tak terduga → 500 JSON generik; UI menampilkan `AlertBox`; ErrorBoundary React mencegah layar putih.

### Security (detail Bagian 18)
- NFR-S01: HTTPS wajib (HSTS), cookie `Secure`, `HttpOnly`, `SameSite=Lax`, `SESSION_ENCRYPT=true`.
- NFR-S02: password bcrypt (12 rounds — sudah), kebijakan BR-014, throttle BR-017.
- NFR-S03: otorisasi di backend untuk setiap endpoint (Bagian 11); test 403 per endpoint.
- NFR-S04: CSRF via Sanctum (XSRF-TOKEN cookie + header) — sudah.
- NFR-S05: XSS — React escaping; larangan `dangerouslySetInnerHTML`; CSP ketat di Nginx.
- NFR-S06: SQL injection — Eloquent/query builder dengan binding; tidak ada raw SQL dengan input user (raw hanya untuk trigger migration).
- NFR-S07: secret hanya di `.env` server (permission 600) — tidak di repo/frontend.
- NFR-S08: secure headers (Bagian 18.2).
- NFR-S09: validasi input via Form Request di setiap endpoint tulis.

### Privacy
- NFR-PR01: jenis data pribadi: identitas (nama, NIP, tanggal/tempat lahir, jenis kelamin, agama, status nikah), kontak & alamat, identitas negara (KTP, NPWP), keuangan (rekening, bank, DPLK, pajak), kesehatan (golongan darah), kepegawaian & disiplin (sanksi/hukuman). Klasifikasi per kolom: Lampiran B.
- NFR-PR02: minimisasi: divisi hanya menerima kolom paket (BR-054); kolom baru tidak dibagikan (BR-026); kolom `abaikan`/nonaktif tidak disimpan; file sementara dihapus (A-25).
- NFR-PR03: akses isi data di aplikasi hanya lewat unduhan PIC (diaudit + pernyataan).
- NFR-PR04: log aplikasi & audit tidak boleh memuat nilai data pegawai (BR-061). Exception handler tidak boleh me-log isi request unggah/unduh (`dontFlash`, tidak ada `Log::info($request->all())`).
- NFR-PR05: file Excel asli/hasil ekspor tidak boleh di-commit (`.gitignore` root sudah memblokir `*.xlsx`, `*.xls`, `*.csv`); fixture test dibangkitkan saat test berjalan.
- NFR-PR06: data dummy saja untuk dev, test, dan desainer.

### Accessibility
- NFR-A01: target WCAG 2.1 AA untuk komponen inti (form, tabel, modal) — Bagian 15.6.
- NFR-A02: semua aksi dapat dilakukan dengan keyboard; diuji manual TEST-136.

### Maintainability
- NFR-M01: backend mengikuti konvensi repo: controller di `App\Http\Controllers\Api`, komentar singkat Bahasa Indonesia, `AuditLog::record()`, Pint (`vendor/bin/pint`), Pest.
- NFR-M02: logika domain yang dipakai > 1 controller atau bertransaksi kompleks ditempatkan di `app/Services` (mis. `DistribusiService`, `ImporDatasetService`, `EksporDistribusiService`, `HeaderMatcher`) — **tidak** membuat repository pattern/abstraksi generik.
- NFR-M03: frontend JavaScript (bukan TypeScript), tanpa state management library, ESLint (`npm run lint`) bersih.
- NFR-M04: dependency baru hanya yang tercantum di Bagian 20; penambahan lain wajib dicatat di PRD dengan alasan.
- NFR-M05: setiap migration baru reversible (`down()`), tidak mengedit migration yang sudah di-commit.

### Compatibility
- NFR-C01: Chrome, Edge, Firefox, Safari — dua versi mayor terakhir, desktop. Resolusi ≥ 1280×720.
- NFR-C02: file XLSX hasil unduh dapat dibuka Microsoft Excel 2016+ dan LibreOffice Calc 7+.

### Localization
- NFR-L01: Bahasa Indonesia (default), English.
- NFR-L02: zona waktu tampilan WIB (Asia/Jakarta); penyimpanan UTC (`APP_TIMEZONE=UTC`).
- NFR-L03: format tanggal tampilan `dd MMM yyyy HH:mm` via `Intl.DateTimeFormat` sesuai locale (`id-ID` → "28 Okt 2026 10.15", `en-GB` → "28 Oct 2026 10:15"); angka via `Intl.NumberFormat` (`3.000` vs `3,000`).
- NFR-L04: periode ditampilkan "Oktober 2026" / "October 2026".

### Observability
- NFR-O01: log aplikasi JSON-ish satu baris ke stderr container (`LOG_CHANNEL=stderr`); production level `warning`.
- NFR-O02: error 5xx tercatat dengan request id (`X-Request-Id` dari Nginx diteruskan & dicantumkan di log context).
- NFR-O03: healthcheck `/up` + DB.
- NFR-O04: scheduler mencatat jumlah distribusi yang dikedaluwarsakan per run (level `info` → hanya terlihat bila level diturunkan; [REKOMENDASI] gunakan `notice` agar tetap tercatat — sesuaikan `LOG_LEVEL=notice` di production).
- NFR-O05: Nginx access log dengan request id, tanpa query string sensitif (tidak ada data sensitif di query string karena unduh memakai POST).

### Backup
- NFR-B01: backup DB harian terenkripsi GPG (FR-111); retensi 14 harian + 12 bulanan.
- NFR-B02: RPO ≤ 24 jam; RTO ≤ 4 jam.
- NFR-B03: uji restore minimal sekali per bulan ke DB terpisah (checklist di DEPLOYMENT.md).
- NFR-B04: [REKOMENDASI] salinan backup ke server/storage lain milik organisasi (offsite) — lokasi OQ-04.
- NFR-B05: storage file tidak perlu backup (hanya file sementara).

---

## 18. SECURITY DESIGN

### 18.1 Threat surface & mitigasi

| Area | Risk | Mitigation |
|---|---|---|
| Authentication | Tebak password / credential stuffing | BR-014 (min 12), BR-017 throttle per email+IP, pesan error generik, audit `login_gagal`; Pimpinan dapat memantau di Audit Log. |
| Authentication | Admin mengetahui password PIC → penyangkalan unduhan | A-17/BR-015 wajib ganti password; audit `password_direset`. |
| Authorization | PIC mengakses endpoint admin | `role:` middleware per grup route (sudah ada pola); test 403 menyeluruh (TEST-134). |
| Privilege escalation | PIC mengirim `role=admin_hr` saat ganti password/profil | Endpoint self-service hanya menerima field password; `role`, `divisi_id`, `is_active` hanya di endpoint admin dengan Form Request `only()`; `$fillable` tidak dipakai langsung dari `$request->all()`. |
| Privilege escalation | Admin menurunkan admin terakhir → lockout | BR-012, BR-013, command darurat EC-38. |
| IDOR | PIC menebak id distribusi/unduhan divisi lain | UUID tidak dapat ditebak + cek `divisi_id` di server (BR-052) + audit `unduh_ditolak`; riwayat unduhan di-scope di query. |
| Input injection | SQL injection | Eloquent binding; `ILIKE` dengan parameter binding; validasi `in:` untuk filter enum. |
| Input injection | CSV/formula injection pada file unduhan | BR-055 sel string eksplisit. |
| Input injection | Header/nilai Excel berbahaya | disimpan sebagai teks; React escaping. |
| XSS | Script di nama divisi/kolom/tujuan penggunaan | React escaping; tanpa `dangerouslySetInnerHTML`; CSP `script-src 'self'`. |
| CSRF | Request lintas situs | Sanctum stateful + XSRF token (sudah); `SameSite=Lax`; SPA & API same-origin di production. |
| File upload | Malicious file (zip bomb, XXE, makro) | Validasi `mimes:xlsx` + ukuran ≤ 20 MB (Laravel) & `client_max_body_size 25m` (Nginx); PhpSpreadsheet `setReadDataOnly(true)`, hanya sheet pertama; batas baris/kolom (BR-035); file disimpan di disk privat dengan nama UUID (bukan nama asli) di luar `public/`; tidak pernah dieksekusi/diserve langsung; makro tidak dijalankan (.xlsx tidak memuat makro, .xlsm ditolak). PhpSpreadsheet versi terbaru (perbaikan XXE historis). |
| File download | File tertinggal di server | file ekspor dibuat di `storage/app/private/ekspor/` lalu `deleteFileAfterSend`; pembersih harian menghapus sisa > 1 jam. |
| Secrets | Secret bocor ke repo/frontend | `.env` di-gitignore (sudah); frontend tidak memerlukan secret; `APP_KEY`, `DB_PASSWORD`, `PRISM_ADMIN_PASSWORD` hanya di server; `PRISM_ADMIN_PASSWORD` dihapus dari `.env` setelah seeding pertama (instruksi DEPLOYMENT.md). |
| Sensitive logs | Data pribadi masuk log | BR-061, NFR-PR04; review di TASK-061. |
| Brute force | Unduh massal oleh akun yang diambil alih | rate limit unduh (BR-059), masa berlaku 7 hari, setiap unduhan butuh tujuan diketik, rekap per individu memperlihatkan anomali. |
| Session hijacking | Pencurian cookie | HTTPS + HSTS + `Secure` + `HttpOnly`; regenerate session saat login & ganti password; idle 30 menit (A-18); logout menghapus sesi; reset/nonaktif menghapus sesi. |
| Dependency vulnerability | Paket rentan | `composer audit` & `npm audit --omit=dev` di checklist rilis (TASK-061); PHP ≥ 8.5.12 [USER] dikunci di `composer.json` (`"php": ">=8.5.12"`) dan Dockerfile (`php:8.5-fpm` dengan tag patch ≥ 8.5.12). |
| Data at rest | Dump DB/disk dicuri | backup GPG (FR-111); [REKOMENDASI] enkripsi disk VPS (LUKS) bila penyedia mendukung; port PostgreSQL tidak diekspos ke host/publik (hanya jaringan Docker internal). |
| Audit tampering | Admin/DB user menghapus jejak | trigger append-only (FR-081); tidak ada endpoint hapus; [REKOMENDASI] app memakai DB role non-superuser (pemilik tabel tetap bisa `DROP TRIGGER` — risiko residual diterima; dokumentasikan bahwa hanya admin server yang memegang superuser). |
| Clickjacking | Halaman di-iframe | `X-Frame-Options: DENY` + CSP `frame-ancestors 'none'`. |

### 18.2 Header keamanan (Nginx, production)
```
Strict-Transport-Security: max-age=31536000; includeSubDomains
X-Content-Type-Options: nosniff
X-Frame-Options: DENY
Referrer-Policy: same-origin
Permissions-Policy: camera=(), microphone=(), geolocation=()
Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; connect-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'
server_tokens off;
```
Font disajikan lokal (tanpa Google Fonts) agar CSP `'self'` cukup dan tanpa ketergantungan eksternal.

### 18.3 Konfigurasi sesi production
`SESSION_DRIVER=database`, `SESSION_LIFETIME=30`, `SESSION_ENCRYPT=true`, `SESSION_SECURE_COOKIE=true`, `SESSION_SAME_SITE=lax`, `SESSION_DOMAIN=` (kosong, host-only), `SANCTUM_STATEFUL_DOMAINS=<domain production>`, `APP_DEBUG=false`. `TrustProxies` dikonfigurasi untuk jaringan Docker agar `request()->ip()` = IP klien asli.

---

## 19. ARCHITECTURE

### 19.1 Ringkasan
Monolith 2-tier yang sudah dimulai di repo: SPA React (statis) + Laravel REST API + PostgreSQL. Tambahan hanya: container scheduler (image sama dengan app) dan Nginx sebagai reverse proxy + penyaji file statis. Tidak ada cache server, queue worker, object storage, atau layanan eksternal.

```mermaid
flowchart LR
    subgraph Client["Browser desktop (Admin HR / PIC / Pimpinan)"]
        SPA["React SPA<br/>(Vite build)"]
    end
    subgraph VPS["VPS Ubuntu — Docker Compose"]
        NGX["nginx<br/>TLS, security headers<br/>static SPA, try_files"]
        APP["app: Laravel 13<br/>php-fpm 8.5<br/>Sanctum SPA session"]
        SCH["scheduler: Laravel<br/>schedule:work"]
        DB[("db: PostgreSQL 17<br/>JSONB dataset_baris")]
        VOL[("volume storage<br/>file sementara")]
    end
    BK[("Backup terenkripsi GPG<br/>/var/backups/prism<br/>(+ offsite opsional)")]

    SPA -- "HTTPS /" --> NGX
    SPA -- "HTTPS /api, /sanctum" --> NGX
    NGX -- "FastCGI" --> APP
    APP --> DB
    SCH --> DB
    APP --> VOL
    SCH --> VOL
    DB -. "pg_dump harian (cron host)" .-> BK
```

### 19.2 Alur data utama

```mermaid
sequenceDiagram
    participant A as Admin HR
    participant API as Laravel API
    participant DB as PostgreSQL
    participant P as PIC Divisi
    A->>API: POST /dataset (xlsx)
    API->>API: simpan file privat, baca header, HeaderMatcher
    API->>DB: dataset(draft), dataset_kolom
    A->>API: POST /dataset/{id}/impor (keputusan)
    API->>DB: TX: kolom/alias baru + dataset_baris (chunk 500) → siap
    A->>API: POST /dataset/{id}/terbitkan
    API->>DB: TX: terbit + distribusi untuk recurring aktif (+7 hari)
    P->>API: GET /data-saya
    P->>API: POST /data-saya/{id}/unduh (pernyataan + tujuan)
    API->>DB: cek BR-052, baca baris → proyeksi kolom paket
    API->>API: tulis XLSX sementara + SHA-256
    API->>DB: TX: pernyataan_unduhan + audit data_diunduh
    API-->>P: file XLSX (stream, lalu dihapus)
```

### 19.3 Komponen backend (baru, minimal)
| Komponen | Tanggung jawab |
|---|---|
| `app/Http/Middleware/EnsureActiveUser` | BR-016 |
| `app/Http/Middleware/EnsurePasswordChanged` | BR-015 |
| `app/Http/Middleware/SetLocale` | FR-100 |
| `app/Exceptions/BusinessRuleException` | error domain berkode (Bagian 23) |
| `app/Http/Requests/*` | validasi per endpoint tulis baru |
| `app/Http/Resources/*` | bentuk respons entitas baru |
| `app/Services/HeaderMatcher` | normalisasi & pencocokan header (BR-021, BR-036) |
| `app/Services/ImporDatasetService` | baca file, terapkan keputusan, konversi nilai, insert chunk, ringkasan validasi |
| `app/Services/DistribusiService` | beri akses, turunkan recurring saat terbit, cabut, tarik, kedaluwarsa, `hitungBerlakuSampai` |
| `app/Services/EksporDistribusiService` | proyeksi kolom + tulis XLSX + hash |
| `app/Console/Commands/*` | `prism:kedaluwarsakan-akses`, `prism:bersihkan-unggahan`, `prism:dummy-excel`, `prism:reset-admin` |

### 19.4 Alasan pemilihan
- **Monolith + satu DB**: skala ±100 user, satu organisasi; transaksi lintas tabel (impor, terbit, unduh+bukti) jauh lebih sederhana dalam satu DB.
- **JSONB untuk baris pegawai** [USER]: kolom berubah bulanan tanpa migrasi; key = `master_kolom.kode` immutable sehingga rename tidak menyentuh data.
- **Sinkron tanpa queue**: 3.000 baris diimpor ≤ 60 detik; queue menambah worker container & penanganan status async tanpa manfaat nyata. Bila volume naik > 20.000 baris, pindah ke queue `database` yang sudah terkonfigurasi (Future).
- **Scheduler container terpisah** [USER]: satu proses `schedule:work`, tanpa cron di dalam container app.
- **Nginx menyajikan SPA dan mem-proxy API pada origin yang sama**: cookie sesi Sanctum tanpa CORS, CSP sederhana.
- **Tanpa Redis**: sesi & cache di PostgreSQL cukup untuk skala ini.

---

## 20. TECHNOLOGY STACK

| Layer | Technology | Version/Range | Reason |
|---|---|---|---|
| Runtime backend | PHP | **≥ 8.5.12** [USER] (terpasang lokal 8.5.12) | patch CVE-2026-109618/109619 |
| Framework | Laravel | ^13.17 (terkunci 13.39.0) | sudah dipakai; versi stabil terbaru |
| Auth | laravel/sanctum | ^4.0 (4.3.3) | sudah dipakai; mode SPA cookie |
| Excel | **maatwebsite/excel** | ^4.0 (terpasang 4.0.6, dengan phpoffice/phpspreadsheet 5.10) — **baru** | [USER]; baca per chunk & tulis XLSX. Keputusan TASK-028: memakai 4.x karena 3.1 tidak mendukung Laravel 13; concern yang direncanakan (`ToArray`, `WithChunkReading`, `WithStartRow`, `FromQuery`, `WithHeadings`, `WithMapping`, dst.) tetap sama, konfigurasi sama dengan 3.1. Kode yang memakai kelas PhpSpreadsheet langsung mengikuti API PhpSpreadsheet 5. |
| DB | PostgreSQL | 17.x (18 boleh) | [USER]; JSONB, partial unique index, trigger |
| Test backend | Pest | ^5.3 (5.3.4) + pest-plugin-laravel | sudah terpasang |
| Formatter | Laravel Pint | ^1.27 | sudah terpasang |
| Frontend | React | ^19.3 | sudah dipakai |
| Build | Vite | ^8.3 | sudah dipakai |
| Styling | Tailwind CSS | ^4.3 (`@tailwindcss/vite`) | sudah dipakai; token `@theme` |
| Routing | react-router-dom | ^7.18 | sudah dipakai |
| HTTP | axios | ^1.21 | sudah dipakai |
| Icons | react-icons | ^5.7 | sudah dipakai |
| i18n | **i18next** + **react-i18next** | i18next ^25, react-i18next ^15 (versi stabil terbaru saat instal) — **baru** | [USER]; standar de-facto React i18n |
| Test frontend | **vitest** + **@testing-library/react** + **jsdom** (dev) | versi stabil terbaru — **baru** | menguji komponen kritis (modal pernyataan, interceptor); terintegrasi Vite tanpa konfigurasi Babel/Jest |
| Lint | ESLint | ^10 | sudah dipakai |
| Web server | Nginx | 1.28 stable (image `nginx:1.28-alpine`) | [USER]; TLS, static, proxy |
| Container | Docker Engine + Compose v2 | Docker ≥ 27 | [USER] |
| TLS | certbot (Let's Encrypt) di host **atau** sertifikat dari IT organisasi | — | gratis; OQ-03 |
| Backup | `pg_dump` + GnuPG | bawaan image postgres + `gnupg` di host | gratis, mature |

**Dependency yang sengaja tidak ditambahkan:** shadcn/ui (lihat 15.1), library state management, TypeScript, date library (pakai `Intl`), library chart, Redis, Laravel Horizon/Telescope, Spatie permission (3 peran cukup dengan middleware yang ada), `laravel-lang/lang` (file `lang/id/validation.php` ditulis/diterjemahkan sekali di repo).

**Dependency dev yang sudah ada & dipertahankan:** `laravel/boost`, `laravel/pail`, `laravel/pao`, `laravel/tinker` (tooling dev; tidak ikut image production karena `composer install --no-dev`).

---

## 21. PROJECT / REPOSITORY STRUCTURE

Struktur aktual dipertahankan; tambahan ditandai `[baru]`.

```
prism/
├── .gitignore                      # sudah memblokir *.xlsx/*.xls/*.csv
├── README.md                       [baru] cara menjalankan dev & test
├── docker-compose.yml              [baru] production (nginx, app, scheduler, db)
├── docker-compose.dev.yml          [baru, opsional] hanya PostgreSQL untuk dev lokal
├── deploy/                         [baru]
│   ├── nginx/prism.conf            # server block TLS, headers, try_files, proxy
│   ├── php/php.ini                 # upload 25M, memory 512M, max_execution_time 120
│   ├── backup.sh / restore.sh
│   └── .env.production.example     # contoh env production (tanpa secret)
├── docs/
│   ├── PRD.md                      # dokumen ini
│   └── DEPLOYMENT.md               [baru]
├── backend/
│   ├── Dockerfile                  [baru] php:8.5-fpm multi-stage
│   ├── app/
│   │   ├── Console/Commands/       [baru]
│   │   ├── Exceptions/             [baru] BusinessRuleException
│   │   ├── Http/Controllers/Api/   # Auth, Divisi (ada) + User, Kolom, Dataset,
│   │   │                           #   PemberianAkses, Distribusi, DataSaya, Pernyataan, Unduhan, AuditLog, Rekap
│   │   ├── Http/Middleware/        # EnsureRole (ada) + EnsureActiveUser, EnsurePasswordChanged, SetLocale
│   │   ├── Http/Requests/          [baru]
│   │   ├── Http/Resources/         [baru]
│   │   ├── Models/                 # Entitas, Divisi, DivisiRiwayat, AuditLog, User (ada) + MasterKolom,
│   │   │                           #   MasterKolomAlias, PaketKolom, Dataset, DatasetKolom, DatasetBaris,
│   │   │                           #   PemberianAkses, Distribusi, PernyataanTemplate, PernyataanUnduhan
│   │   └── Services/               [baru]
│   ├── config/prism.php            [baru]
│   ├── database/migrations/        # migration lama TIDAK diedit; semua perubahan = file baru
│   ├── database/seeders/           # DivisiSeeder, AdminSeeder (ada) + MasterKolomSeeder,
│   │                               #   PernyataanTemplateSeeder
│   ├── database/seeders/daftar/kolom_awal.php [baru] 132 kolom (Lampiran B); bukan folder data/ (di-.gitignore)
│   ├── database/factories/         # UserFactory (ada) + factory entitas baru
│   ├── lang/id/, lang/en/          [baru] validation.php, pesan.php
│   ├── routes/api.php, console.php
│   └── tests/Feature/, tests/Unit/, tests/Support/ExcelFixture.php [baru]
└── frontend/
    ├── Dockerfile                  [baru] node build → artefak dist/ (dipakai image nginx)
    ├── src/
    │   ├── components/             # ada + Modal, ConfirmDialog, Pagination, StatusBadge,
    │   │                           #   KlasifikasiBadge, ChecklistPicker, DateTime, LanguageSwitcher, ErrorBoundary
    │   ├── layouts/                # AuthLayout, MainLayout (ada)
    │   ├── locales/id.json, en.json  [baru]
    │   ├── i18n.js                 [baru]
    │   ├── pages/                  # auth/Login, Dashboard→Beranda, Divisi (ada) + auth/GantiPassword,
    │   │                           #   Pengguna, Kolom, Dataset, DatasetUnggah,
    │   │                           #   DatasetDetail, PemberianAkses, PemberianAksesForm, DataSaya,
    │   │                           #   RiwayatUnduhan, AuditLog, Rekap, Pernyataan
    │   ├── services/               # api.js, authAPI.js, divisiAPI.js (ada) + userAPI, kolomAPI,
    │   │                           #   datasetAPI, pemberianAksesAPI, dataSayaAPI,
    │   │                           #   pernyataanAPI, unduhanAPI, auditLogAPI, rekapAPI
    │   └── utils/format.js         [baru] formatTanggal, formatAngka, formatPeriode, sisaWaktu
    └── src/__tests__/              [baru] vitest
```

**Catatan temuan repo (backend tooling):** `backend/resources/views/welcome.blade.php`, `resources/js`, `resources/css`, `backend/vite.config.js`, `backend/package.json` adalah sisa skeleton Laravel. Sesuai [USER] (API JSON saja, tanpa Blade), route `GET /` di `routes/web.php` diganti respons JSON 404/ringkas dan `welcome.blade.php` dihapus (TASK-004); aset `resources/js|css` + `vite.config.js` backend dibiarkan dulu (tidak berbahaya) dan dicatat untuk dihapus saat hardening bila tidak dipakai Boost. Folder `.claude/`, `.kiro/`, `boost.json`, `.mcp.json`, `AGENTS.md`, `CLAUDE.md` adalah tooling AI dev — dipertahankan, tidak ikut image production (`.dockerignore`).

---

## 22. CONFIGURATION & ENVIRONMENT VARIABLES

### 22.1 Backend (`backend/.env`; contoh di `.env.example` & `deploy/.env.production.example`)

| Variable | Purpose | Required | Default (dev) | Production | Secret |
|---|---|---|---|---|---|
| APP_NAME | nama aplikasi | yes | PRISM | PRISM | no |
| APP_ENV | lingkungan | yes | local | production | no |
| APP_KEY | enkripsi sesi/cookie | yes | (generate) | (generate, simpan aman) | **yes** |
| APP_DEBUG | detail error | yes | true | **false** | no |
| APP_URL | URL dasar | yes | http://localhost:8000 | https://prism.<domain> | no |
| (APP_TIMEZONE) | tidak dipakai — `config/app.php` mengunci `'timezone' => 'UTC'` agar penyimpanan selalu UTC | — | — | — | no |
| APP_LOCALE | locale untuk konteks non-HTTP (command, scheduler). Request API selalu mengikuti header `Accept-Language` (middleware `SetLocale`, default `id`) | yes | id | id | no |
| APP_FALLBACK_LOCALE | fallback bila terjemahan `id` belum ada — `en` karena Laravel hanya membawa pesan bawaan berbahasa Inggris (tanpa ini user melihat key mentah seperti `validation.unique`) | yes | en | en | no |
| APP_FAKER_LOCALE | faker | no | id_ID | — | no |
| LOG_CHANNEL | kanal log | yes | stack | stderr | no |
| LOG_LEVEL | level | yes | debug | notice | no |
| DB_CONNECTION | driver | yes | pgsql | pgsql | no |
| DB_HOST / DB_PORT | host DB | yes | 127.0.0.1 / 5432 | db / 5432 | no |
| DB_DATABASE | nama DB | yes | prism | prism | no |
| DB_USERNAME | user DB | yes | prism | prism | no |
| DB_PASSWORD | password DB | yes | (lokal) | (kuat, acak) | **yes** |
| SESSION_DRIVER | sesi | yes | database | database | no |
| SESSION_LIFETIME | idle menit | yes | 120 | 30 | no |
| SESSION_ENCRYPT | enkripsi payload sesi | yes | false | true | no |
| SESSION_SECURE_COOKIE | cookie HTTPS-only | yes | false | true | no |
| SESSION_SAME_SITE | SameSite | no | lax | lax | no |
| SESSION_DOMAIN | domain cookie | no | null | (kosong) | no |
| SANCTUM_STATEFUL_DOMAINS | domain SPA stateful | yes | localhost:5173 | prism.<domain> | no |
| CACHE_STORE | cache | yes | database | database | no |
| QUEUE_CONNECTION | queue (belum dipakai di v1; dibiarkan seperti sekarang) | no | database | database | no |
| FILESYSTEM_DISK | disk default | yes | local | local | no |
| BCRYPT_ROUNDS | cost hash | no | 12 | 12 | no |
| TRUSTED_PROXIES | IP/CIDR proxy | prod | — | 172.16.0.0/12 (jaringan docker) | no |
| PRISM_ADMIN_EMAIL | email admin awal (seeder) | first install | — | (diisi saat install) | no |
| PRISM_ADMIN_PASSWORD | password awal admin (seeder) | first install | — | **hapus setelah seeding** | **yes** |
| PRISM_MASA_BERLAKU_HARI | BR-050 | no | 7 | 7 | no |
| PRISM_MAKS_UNGGAH_KB | BR-035 | no | 20480 | 20480 | no |
| PRISM_MAKS_BARIS | BR-035 | no | 20000 | 20000 | no |
| PRISM_MAKS_KOLOM | BR-035 | no | 300 | 300 | no |
| PRISM_CHUNK_IMPOR | FR-042 | no | 500 | 500 | no |
| PRISM_RATE_UNDUH | BR-059 | no | 10 | 10 | no |
| PRISM_ZONA_WAKTU_TAMPILAN | A-19 | no | Asia/Jakarta | Asia/Jakarta | no |

Variabel bawaan yang tidak dipakai (MAIL_*, AWS_*, REDIS_*, MEMCACHED_*) dihapus dari `.env.example` agar tidak menyesatkan; `MAIL_MAILER=log` dipertahankan (tidak ada email di v1).

**Temuan:** `.env.example` saat ini masih `DB_CONNECTION=sqlite`, `APP_LOCALE=en`, tanpa `PRISM_*` & `SANCTUM_STATEFUL_DOMAINS` → diperbarui di TASK-002.

### 22.2 Compose/deploy (`/opt/prism/.env` untuk docker compose)
| Variable | Purpose | Required | Secret |
|---|---|---|---|
| PRISM_DOMAIN | server_name Nginx & sertifikat | yes | no |
| POSTGRES_DB / POSTGRES_USER | init DB | yes | no |
| POSTGRES_PASSWORD | init DB | yes | **yes** |
| TLS_CERT_PATH / TLS_KEY_PATH | path sertifikat di host | yes | key: **yes** |
| PRISM_BACKUP_DIR | lokasi backup | yes | no |
| PRISM_BACKUP_GPG_RECIPIENT | id kunci publik GPG | yes | no (kunci privat **tidak** di server) |

### 22.3 Frontend
Tidak ada env yang diperlukan (base URL relatif, same-origin). **Dilarang** menaruh secret/API key di `VITE_*`.

---

## 23. ERROR HANDLING

### 23.1 Format respons
```json
{ "message": "Masa berlaku akses data ini sudah habis.", "code": "DISTRIBUSI_TIDAK_AKTIF" }
```
422 (format Laravel, sudah dipahami `getErrorMessage`):
```json
{ "message": "Tujuan penggunaan minimal 20 karakter.", "errors": { "tujuan_penggunaan": ["Tujuan penggunaan minimal 20 karakter."] } }
```
422 dengan code domain: `{"message": "...", "code": "HEADER_DUPLIKAT", "errors": {"file": ["Header duplikat: NIP, nip (kolom B, G)"]}}`.

Implementasi: `BusinessRuleException(string $code, string $message, int $status = 409, array $extra = [])` dirender di `bootstrap/app.php` `withExceptions` → `{message, code, ...extra}`. Pesan memakai `__('pesan.<code>')` (lokal).

### 23.2 Kategori
| Kategori | HTTP | `code` contoh | Pesan untuk user | Log |
|---|---|---|---|---|
| Validation | 422 | (field) / `PEMETAAN_BELUM_LENGKAP`, `HEADER_DUPLIKAT` | pesan field | tidak |
| Authentication | 401 / 419 | — | "Sesi berakhir, silakan login kembali." | tidak |
| Password wajib diganti | 403 | `PASSWORD_HARUS_DIGANTI` | redirect, tanpa pesan error | tidak |
| Authorization | 403 | — / `BUKAN_DIVISI_ANDA` | "Anda tidak berwenang mengakses fitur ini." (sudah di `EnsureRole`) | audit `unduh_ditolak` untuk unduh saja |
| Not found | 404 | — | "Data tidak ditemukan." | tidak |
| Conflict | 409 | `STATUS_TIDAK_SESUAI`, `PERIODE_SUDAH_TERBIT`, `AKSES_SUDAH_ADA`, `PERNYATAAN_BERUBAH`, `SEDANG_DIPROSES`, `FILE_SEMENTARA_HILANG`, `PAKET_KOLOM_TIDAK_VALID` | pesan spesifik | tidak (kecuali `FILE_SEMENTARA_HILANG`: warning) |
| Gone | 410 | `DISTRIBUSI_TIDAK_AKTIF` | "Masa berlaku akses data ini sudah habis atau telah dicabut." | audit `unduh_ditolak` |
| Payload too large | 413 | — (dari Nginx, HTML) | frontend memetakan 413 → "Ukuran file melebihi 20 MB." | Nginx log |
| Rate limit | 429 | — | "Terlalu banyak permintaan. Coba lagi sebentar lagi." | tidak |
| Server error | 500 | — | "Terjadi kesalahan pada server. Silakan coba lagi atau hubungi Admin HR." | **error** + stack trace + request id (tanpa body request) |
| External integration | — | — | tidak ada integrasi di v1 | — |

### 23.3 Frontend
- `getErrorMessage(err)` (ada) diperluas: (a) bila `err.response.data` adalah `Blob` (unduh) → parse JSON; (b) bila ada `code` dan key i18n `errors.<code>` tersedia → pakai terjemahan; (c) 413/429/500 → pesan i18n generik; (d) network error → "Tidak dapat terhubung ke server."
- Interceptor (ada) diperluas: 401 **dan 419** → redirect `/login`; 403 `PASSWORD_HARUS_DIGANTI` → `/ganti-password`.
- ErrorBoundary di MainLayout menangkap error render.

### 23.4 Informasi yang tidak boleh tampil ke user
Stack trace, query SQL, path file server, nama tabel/kolom DB, isi `.env`, alasan spesifik kegagalan login (akun ada/tidak ada/nonaktif), detail exception PhpSpreadsheet mentah (diganti pesan "File tidak dapat dibaca" + log detail).

---

## 24. LOGGING & AUDIT TRAIL

### 24.1 Application log
| Event | Level | Isi |
|---|---|---|
| Startup container/migrate | info (stdout entrypoint) | versi app, hasil `migrate --force` |
| Unhandled exception | error | class, pesan, trace, request id, user id, route — **tanpa** body request |
| Impor gagal | warning | dataset id, nomor baris, jenis error |
| Distribusi duplikat dilewati saat terbit | notice | dataset id, pemberian id |
| Scheduler run | notice | jumlah distribusi kedaluwarsa, jumlah pemberian selesai, file sementara dihapus |
| Gagal menghapus file sementara | warning | path relatif |
| Integration failure | — | tidak ada integrasi |

### 24.2 Katalog audit (`audit_logs.action`)
Format kolom: `user_id` (aktor), `action`, `object_type`, `object_id`, `metadata`, `ip_address`, `created_at`. "Before/after" disimpan di `metadata.sebelum` / `metadata.sesudah` untuk perubahan konfigurasi.

| Action | Object | Metadata minimal | Status |
|---|---|---|---|
| `login` / `login_gagal` / `logout` | — | `email` (gagal saja) | ada |
| `password_diganti` | User | — | baru |
| `password_direset` | User (target) | `aktor: system` bila via CLI | baru |
| `user_dibuat` / `user_diubah` / `user_diaktifkan` / `user_dinonaktifkan` | User | sebelum/sesudah (name, email, role, divisi_id) | baru |
| `divisi_dibuat` / `divisi_diubah` / `divisi_diaktifkan` / `divisi_dinonaktifkan` | Divisi | nama; sebelum/sesudah | ada |
| `divisi_diseed` | — | `jumlah`, satu baris per proses seeding | baru |
| `kolom_dibuat` / `kolom_diubah` / `kolom_diaktifkan` / `kolom_dinonaktifkan` | MasterKolom | kode, nama, klasifikasi; sebelum/sesudah; `dataset_id` bila dari unggahan | baru |
| `kolom_alias_ditambah` / `kolom_alias_dihapus` | MasterKolom | alias, sumber | baru |
| `paket_kolom_dibuat` / `paket_kolom_diubah` | PemberianAkses | divisi; `kolom[]` atau `kolom_ditambah[]`, `kolom_dihapus[]` (kode) | baru |
| `dataset_diunggah` / `dataset_diimpor` / `dataset_diterbitkan` / `dataset_dibatalkan` / `dataset_ditarik` | Dataset | periode, nama file, hash, jumlah baris/kolom, keputusan, jumlah distribusi, alasan | baru |
| `dataset_dilihat` | Dataset | halaman, kolom | historis: tidak dicatat lagi sejak pratinjau baris dihapus; baris lama tetap ada |
| `akses_diberikan` / `akses_dicabut` / `akses_diaktifkan_kembali` / `akses_selesai` | PemberianAkses | divisi_id, divisi_nama, paket, mode, dataset_id, alasan | baru |
| `distribusi_dibuat` / `distribusi_kedaluwarsa` | Distribusi | divisi_id, divisi_nama, dataset_id, berlaku_sampai | baru |
| `data_diunduh` | PernyataanUnduhan | distribusi_id, dataset_id, divisi_id, divisi_nama, jumlah kolom/baris, versi pernyataan, hash file | baru |
| `unduh_ditolak` | Distribusi | code alasan | baru |
| `pernyataan_template_dibuat` | PernyataanTemplate | versi | baru |

`AuditLog::record()` tidak diubah (dipakai untuk aksi user dari request HTTP). Aksi otomatis (scheduler, command) memakai method baru `AuditLog::recordSystem($action, $object, $metadata)`: `user_id` & `ip_address` NULL, `metadata.aktor = 'system'`.

### 24.3 Yang tidak boleh dicatat
Password (plain/hash), `remember_token`, cookie/sesi, `APP_KEY`, isi `dataset_baris`, nilai kolom data pegawai (termasuk NIP, No KTP, dsb.), isi file. Teks `tujuan_penggunaan` disimpan di `pernyataan_unduhan` (bukan diulang di audit).

---

## 25. TESTING STRATEGY

### 25.1 Lapisan test
| Lapisan | Tool | Cakupan | Lokasi |
|---|---|---|---|
| Unit (backend) | Pest | `HeaderMatcher` (normalisasi, duplikat), konversi nilai (BR-039), `hitungBerlakuSampai`, `Divisi::namaPada`, generator `kode` kolom | `backend/tests/Unit` |
| Integration / API (backend) | Pest + `LazilyRefreshDatabase` + **PostgreSQL test DB** | semua endpoint: sukses, validasi, 401/403/409/410, audit tercatat, transaksi rollback; trigger DB; scheduler command (`travelTo`) | `backend/tests/Feature` |
| Component (frontend) | Vitest + Testing Library + jsdom | modal pernyataan (validasi & tombol), interceptor 401/419/403-password, `getErrorMessage` (blob), `RoleGuard`, filter menu `MainLayout`, `ChecklistPicker`, konsistensi key i18n | `frontend/src/__tests__` |
| End-to-end | **Manual UAT script** (MAN-xx di `docs/DEPLOYMENT.md` lampiran UAT) dijalankan di staging Docker | J-01 … J-11 | — |
| Non-fungsional | skrip artisan + stopwatch, `curl -I`, `composer audit`, `npm audit` | performa, header, dependency | — |

Keputusan: tidak memakai Playwright/Cypress di v1 (menambah dependency & waktu CI besar; flow kritis sudah dijamin di tingkat API). Masuk Future (Bagian 35).

**Test DB:** `phpunit.xml` diubah dari sqlite `:memory:` ke PostgreSQL (`DB_CONNECTION=pgsql`, `DB_DATABASE=prism_test`) karena fitur yang diuji (JSONB, partial unique index, trigger, `ILIKE`, `FOR UPDATE NOWAIT`) tidak tersedia di SQLite. `tests/Pest.php` mengaktifkan `LazilyRefreshDatabase` untuk `Feature`. Kredensial DB test di `backend/.env.testing` (gitignored), bukan di `phpunit.xml`.

**Fixture Excel:** `tests/Support/ExcelFixture.php` membangkitkan .xlsx sementara (PhpSpreadsheet) dengan header & baris dummy; tidak ada file .xlsx di repo (NFR-PR05).

**Perintah:** backend `php artisan test --compact` (CI lokal), `vendor/bin/pint --test`; frontend `npm run lint`, `npm run test` (vitest run), `npm run build`.

### 25.2 Tabel test

| Test ID | Feature | Scenario | Expected Result | Type |
|---|---|---|---|---|
| TEST-001 | FR-001 | login benar | 200, `/api/user` mengembalikan user | API |
| TEST-002 | FR-001 | password salah | 422, audit `login_gagal` tanpa password | API |
| TEST-003 | FR-001 | user nonaktif | 422 generik | API |
| TEST-004 | FR-001 | PIC divisi nonaktif | 422 generik | API |
| TEST-005 | FR-001 | 6 percobaan/menit email sama | ke-6 → 429 | API |
| TEST-006 | FR-002 | logout | `/api/user` → 401, audit `logout` | API |
| TEST-007 | FR-002 | user dinonaktifkan saat sesi aktif | request berikutnya 401 | API |
| TEST-008 | FR-002 | interceptor menerima 419 | redirect `/login` | Component |
| TEST-010 | FR-003 | tambah divisi huruf kecil + spasi | tersimpan UPPERCASE, audit | API |
| TEST-011 | FR-003 | nama kembar beda kapital | 422 | API |
| TEST-012 | FR-003 | ubah nama | `divisi_riwayat` +1 berisi lama/baru/pengubah | API |
| TEST-013 | FR-003 | pimpinan POST divisi | 403 | API |
| TEST-014 | FR-003 | PIC GET divisi | 403 | API |
| TEST-015 | FR-003 | route list | tidak ada DELETE divisi | API |
| TEST-016 | FR-004 | riwayat 2 perubahan | 2 baris urut terbaru | API |
| TEST-017 | FR-004 | `namaPada()` | nama sesuai waktu | Unit |
| TEST-018 | FR-005 | aksi katalog | 1 audit per aksi | API |
| TEST-019 | FR-005 | update/delete via Eloquent | tidak berubah | Unit/API |
| TEST-020 | FR-005 | record dari console | user_id null, aktor system | API |
| TEST-021 | FR-010 | PIC tanpa divisi | 422 | API |
| TEST-022 | FR-010 | pimpinan dengan divisi | 422 | API |
| TEST-023 | FR-010 | email duplikat beda kapital | 422 | API |
| TEST-024 | FR-010 | admin nonaktifkan diri | 422 | API |
| TEST-025 | FR-010 | admin terakhir diturunkan | `User::adalahAdminAktifTerakhir()` benar (tidak bisa dicapai lewat HTTP berurutan: pelaku selalu Admin HR aktif lain & BR-012 melarang ubah diri sendiri; penjagaan untuk dua admin yang saling menonaktifkan bersamaan) | Model |
| TEST-026 | FR-010 | PIC/pimpinan GET users | 403 | API |
| TEST-027 | FR-010 | respons users | tanpa password/remember_token | API |
| TEST-028 | FR-011 | reset → sesi target | sesi target dihapus; login → must_change true | API |
| TEST-029 | FR-011 | reset diri sendiri | 422 | API |
| TEST-030 | FR-011 | audit reset | tanpa password | API |
| TEST-031 | FR-012 | must_change → API lain | 403 `PASSWORD_HARUS_DIGANTI` | API |
| TEST-032 | FR-012 | password lama salah | 422 | API |
| TEST-033 | FR-012 | ganti sukses | flag false, API lain 200 | API |
| TEST-034 | FR-012 | frontend 403 code | redirect `/ganti-password` | Component |
| TEST-035 | FR-020 | rename kolom | alias lama tercipta; header lama terpetakan | API |
| TEST-036 | FR-020 | nama bentrok alias | 422 | API |
| TEST-037 | FR-020 | kirim `kode` saat update | kode tetap | API |
| TEST-038 | FR-020 | default klasifikasi | `sensitif` | API |
| TEST-039 | FR-021 | alias spasi/kapital berbeda | tetap cocok | Unit |
| TEST-040 | FR-021 | alias milik kolom lain | 422 | API |
| TEST-041 | FR-022 | seed | 132 kolom, klasifikasi sesuai Lampiran B | API |
| TEST-042 | FR-022 | seed 2× | tetap 132 | API |
| TEST-043 | FR-030 | isi paket 18 kolom | 18 kolom urut master | API |
| TEST-044 | FR-030 | 2 divisi sekaligus, lalu ubah satu | paket terpisah, divisi lain tidak berubah | API |
| TEST-045 | FR-054 | aktifkan kembali | baris baru, baris lama tetap dicabut | API |
| TEST-046 | FR-030 | kolom dihapus dari paket lalu unduh | kolom tidak ada di file | API |
| TEST-047 | FR-030 | satu paket untuk dua akses | ditolak database | API |
| TEST-048 | FR-040 | unggah file 132 kolom seed | 132 dikenal | API |
| TEST-049 | FR-040 | header tambahan | status `baru` | API |
| TEST-050 | FR-040 | kolom hilang | tercantum di `kolom_hilang` | API |
| TEST-051 | FR-040 | header duplikat | 422, tidak ada dataset, file dihapus | API |
| TEST-052 | FR-040 | csv/xls | 422 | API |
| TEST-053 | FR-040 | tanpa NIP | 422 `KOLOM_NIP_TIDAK_ADA` | API |
| TEST-054 | FR-040 | file identik | peringatan `FILE_PERNAH_DIUNGGAH` | API |
| TEST-055 | FR-041 | keputusan kurang | 422 `PEMETAAN_BELUM_LENGKAP` | API |
| TEST-056 | FR-041 | `kolom_baru` | master +1 sensitif, tak ada paket memuatnya | API |
| TEST-057 | FR-041 | `alias` ke kolom yang juga di file | 422 | API |
| TEST-058 | FR-041 | `abaikan` | nilai tidak ada di JSONB | API |
| TEST-059 | FR-042 | 3.000×132 | 3.000 baris; durasi tercatat | API/Perf |
| TEST-060 | FR-042 | serial tanggal | "1990-01-01" | Unit |
| TEST-061 | FR-042 | NIP teks "00123" | tetap "00123" | Unit |
| TEST-062 | FR-042 | NIP duplikat | ringkasan duplikat=2, status siap | API |
| TEST-063 | FR-042 | error di tengah | rollback total, status draft, kolom baru batal | API |
| TEST-064 | FR-042 | impor bersamaan | satu 409 `SEDANG_DIPROSES` | API |
| TEST-065 | FR-043 | (dihapus 2026-11-09) endpoint isi baris tidak ada | 404 | API |
| TEST-066 | FR-043 | (dihapus 2026-11-09 bersama API-044) | — | — |
| TEST-067 | FR-043 | daftar dataset pimpinan | 200 tanpa isi baris | API |
| TEST-068 | FR-044 | terbitkan siap | terbit, file sementara hilang | API |
| TEST-069 | FR-044 | periode sudah terbit | 409 | API |
| TEST-070 | FR-044 | dua request terbit | satu sukses, distribusi tidak dobel | API |
| TEST-071 | FR-045 | batalkan siap | baris = 0 | API |
| TEST-072 | FR-045 | batalkan terbit | 409 | API |
| TEST-073 | FR-046 | tarik | distribusi dicabut; unduh 410 | API |
| TEST-074 | FR-046 | terbit ulang periode sama setelah tarik | sukses | API |
| TEST-075 | FR-050 | recurring tanpa dataset terbit | 3 pemberian, 0 distribusi | API |
| TEST-076 | FR-050 | recurring dengan dataset terbit | distribusi +7 hari | API |
| TEST-077 | FR-050 | duplikat recurring di bulk | 409 atomik | API |
| TEST-078 | FR-050 | sekali tanpa dataset | 422 | API |
| TEST-079 | FR-050 | sekali dataset belum terbit | 422 | API |
| TEST-080 | FR-050 | divisi nonaktif | 422 | API |
| TEST-081 | FR-051 | status efektif saat lewat waktu | `kedaluwarsa` | API |
| TEST-082 | FR-051 | PIC GET pemberian | 403 | API |
| TEST-083 | FR-052 | cabut | distribusi dicabut; terbit berikutnya tidak menurunkan | API |
| TEST-084 | FR-052 | cabut ulang | 409 | API |
| TEST-085 | FR-053 | terbit dengan 2 recurring (1 divisi nonaktif) | 1 distribusi | API |
| TEST-086 | FR-053 | distribusi lama saat terbit baru | tetap aktif | API |
| TEST-087 | FR-060 | scope PIC | hanya divisinya | API |
| TEST-088 | FR-060 | admin HR (pimpinan: lihat TEST-140…143) | 403 | API |
| TEST-089 | FR-060 | kosong | `data: []` | API |
| TEST-090 | FR-061 | unduh 18 kolom | header = 18 kolom, semua baris, snapshot kolom | API |
| TEST-091 | FR-061 | setuju false / tujuan pendek | 422, tidak ada bukti | API |
| TEST-092 | FR-061 | distribusi divisi lain | 403 + audit `unduh_ditolak` | API |
| TEST-093 | FR-061 | lewat waktu, status masih aktif | 410 | API |
| TEST-094 | FR-061 | versi template lama | 409 | API |
| TEST-095 | FR-061 | unduh 2× | 2 bukti + 2 audit | API |
| TEST-096 | FR-061 | sel `=HYPERLINK(...)` | tipe sel string | API |
| TEST-097 | FR-061 | kolom paket hilang di dataset | tidak di file; `kolom_tidak_tersedia` | API |
| TEST-098 | FR-061 | route list | tidak ada jalur unduh lain/URL statis | API |
| TEST-099 | FR-062 | seed | v1 aktif | API |
| TEST-100 | FR-062 | versi baru | v2 aktif, v1 nonaktif | API |
| TEST-101 | FR-062 | route list | tanpa PUT/DELETE template | API |
| TEST-102 | FR-063 | scope PIC | hanya divisinya | API |
| TEST-103 | FR-063 | rename divisi setelah unduh | nama snapshot | API |
| TEST-104 | FR-064 | sheet Keterangan | id bukti = DB | API |
| TEST-105 | FR-070 | kedaluwarsa | status + audit system | API |
| TEST-106 | FR-070 | jalan 2× | tanpa audit ganda | API |
| TEST-107 | FR-070 | sekali selesai | pemberian `selesai` | API |
| TEST-108 | FR-070 | `schedule:list` | 2 command terjadwal | API |
| TEST-109 | FR-080 | paginasi 50 | 50 terbaru + total | API |
| TEST-110 | FR-080 | PIC | 403 | API |
| TEST-111 | FR-080 | route list | tanpa ubah/hapus audit | API |
| TEST-112 | FR-081 | delete via query builder | exception, baris tetap | API |
| TEST-113 | FR-081 | update audit & pernyataan | exception | API |
| TEST-114 | FR-090 | ringkasan sudah/belum unduh | angka benar | API |
| TEST-115 | FR-090 | PIC | 403 | API |
| TEST-116 | FR-090 | per individu | = hitungan bukti | API |
| TEST-117 | FR-091 | beranda PIC | "1 data siap diunduh" | Component |
| TEST-118 | FR-100 | `Accept-Language: en` validasi | pesan EN | API |
| TEST-119 | FR-100 | default bahasa | ID | Component |
| TEST-120 | FR-100 | unduh EN | `bahasa=en`, teks isi_en | API |
| TEST-121 | FR-100 | key i18n | semua key id ada di en dan sebaliknya | Component |
| TEST-122 | FR-110 | fresh deploy dari dokumen | HTTPS + login admin | Manual |
| TEST-123 | FR-110 | HTTP → HTTPS | 301 | Manual (`curl -I`) |
| TEST-124 | FR-110 | refresh route SPA | index.html | Manual |
| TEST-125 | FR-110 | restart app | sesi tetap | Manual |
| TEST-126 | FR-111 | file backup | terenkripsi `.gpg` | Manual |
| TEST-127 | FR-111 | restore | jumlah baris sama | Manual |
| TEST-128 | FR-111 | backup gagal di tengah | tidak ada dump plaintext tersisa | Manual |
| TEST-129 | FR-112 | DB mati | `/up` 500 | API/Manual |
| TEST-130 | FR-112 | exception production | JSON generik tanpa trace | API |
| TEST-131 | NFR-P03/P04 | 3.000×132 impor & unduh | ≤ 60 s / ≤ 15 s | Perf (manual terukur) |
| TEST-132 | NFR-P05 | 10 unduhan bersamaan (skrip `xargs -P10 curl`) | semua 200 | Perf |
| TEST-133 | NFR-S08 | header keamanan | semua header 18.2 ada | Manual (`curl -I`) |
| TEST-134 | Bagian 11 | sapu semua route × 3 peran + guest | sesuai matriks | API (dataset-driven Pest) |
| TEST-135 | Bagian 18 | `composer audit`, `npm audit --omit=dev` | tanpa high/critical | Manual |
| TEST-136 | NFR-A02 | navigasi keyboard SCR-14/15, SCR-11, SCR-13 | semua aksi dapat dilakukan | Manual |
| TEST-137 | NFR-C01 | 4 browser smoke (login, unduh, unggah) | lulus | Manual |
| TEST-138 | FR-012/BR-015 | admin seeder login pertama | wajib ganti password | API |
| TEST-139 | EC-38 | `prism:reset-admin` | password diganti, must_change true, audit system | API |
| TEST-140 | FR-065 | Pimpinan unduh tanpa setuju / tujuan pendek | 422, tidak ada bukti | API (setelah OQ-11) |
| TEST-141 | FR-065 | Pimpinan unduh sukses | 1 bukti + 1 audit, tampil di riwayat dengan peran Pimpinan | API (setelah OQ-11) |
| TEST-142 | FR-065 | (dihapus 2026-11-09 bersama API-044) | — | — |
| TEST-143 | FR-065 | kolom file Pimpinan | sesuai opsi OQ-11 (A: paket; B: semua kolom aktif) | API (setelah OQ-11) |

---

## 26. MIGRATION STRATEGY

### 26.1 Schema migration
- Migration yang sudah di-commit (`0001_01_01_*`, `2026_10_28_014708_*`, `2026_10_28_015834_create_prism_core_tables`) **tidak diedit**. Semua perubahan = migration baru bertanggal, satu topik per file:
  1. `…_add_password_flags_to_users_table` — `must_change_password` (default true untuk user baru; user lama → false, lihat 12.2), `password_changed_at`, `last_login_at`, index `users(divisi_id)`, CHECK role. **Alasan:** BR-015/A-17.
  2. `…_add_indexes_to_core_tables` — index `divisi_riwayat(divisi_id, berlaku_mulai)`, `audit_logs(action, created_at)`, `audit_logs(user_id, created_at)`. **Alasan:** query `namaPada()` & filter audit log.
  3. `…_make_audit_logs_append_only` — fungsi `prism_tolak_ubah()` + trigger `BEFORE UPDATE OR DELETE` (PostgreSQL saja; `down()` menghapus trigger).
  4. `…_create_master_kolom_tables`
  5. `…_create_paket_kolom_tables`
  6. `…_create_dataset_tables`
  7. `…_create_pemberian_akses_and_distribusi_tables`
  8. `…_create_pernyataan_tables` (+ trigger append-only `pernyataan_unduhan`)
- Partial unique index & CHECK constraint ditulis dengan `DB::statement()` di migration (Blueprint tidak mendukung `WHERE` pada unique).
- Migration memakai PostgreSQL-spesifik; dev & test wajib PostgreSQL (SQLite tidak didukung lagi — dicatat di README).

### 26.2 Backward compatibility
- Endpoint yang ada (API-001…008) mempertahankan bentuk respons; hanya menambah field (`must_change_password`, `last_login_at`) — frontend lama tetap berfungsi.
- `AuditLog::record()` signature diperluas dengan parameter opsional; pemanggilan lama tetap valid.
- `throttle:5,1` pada login diganti limiter bernama dengan batas yang sama atau lebih ketat.

### 26.3 Data migration
- Data yang ada: entitas, 89 divisi, akun admin, audit log dev — tidak perlu transformasi. User lama di-set `must_change_password = false` (hanya ada di database development; lihat 12.2).
- Seeder baru idempoten (`firstOrCreate`/`updateOrCreate` berdasarkan `kode`/`versi`), aman dijalankan di DB yang sudah berisi.
- Tidak ada data pegawai yang dimigrasi (data masuk lewat unggahan pertama di production).

### 26.4 Rollback
- Setiap migration punya `down()` yang membalik strukturnya; rollback produksi = `php artisan migrate:rollback --step=1` **hanya** sebelum ada data penting di tabel baru. Setelah go-live, perbaikan dilakukan dengan migration maju (forward fix), bukan rollback, untuk menjaga audit trail.
- Sebelum setiap deploy yang memuat migration: backup manual (`deploy/backup.sh`) — langkah wajib di DEPLOYMENT.md.

### 26.5 Downtime
Low-downtime cukup (aplikasi internal, ±100 user): deploy di luar jam kerja; `php artisan down --render=…` tidak dipakai (SPA) → Nginx menampilkan halaman pemeliharaan statis bila `app` tidak sehat (`error_page 502 503 /maintenance.html`). Perkiraan downtime < 2 menit per deploy.

---

## 27. DEPLOYMENT ARCHITECTURE

```
Internet / Intranet
      │  443 (80 → redirect)
┌─────▼──────────────────────────── VPS Ubuntu 24.04 LTS ─────────────────────────┐
│  docker compose (network: prism_net, internal)                                   │
│  ┌──────────────┐   FastCGI :9000   ┌──────────────┐        ┌──────────────┐     │
│  │ nginx        │──────────────────▶│ app (php-fpm)│───────▶│ db           │     │
│  │ SPA dist/    │                   │ Laravel 13   │  5432  │ PostgreSQL 17│     │
│  │ TLS, headers │                   └──────┬───────┘        └──────▲───────┘     │
│  └──────────────┘                          │ volume storage         │ volume pgdata│
│                                     ┌──────▼───────┐                │             │
│                                     │ scheduler    │────────────────┘             │
│                                     │ schedule:work│                              │
│                                     └──────────────┘                              │
│  host: cron 01:00 → deploy/backup.sh → /var/backups/prism/*.dump.gpg              │
│  host: certbot renew (bila Let's Encrypt)                                         │
└──────────────────────────────────────────────────────────────────────────────────┘
```

### 27.1 Image
- **`backend/Dockerfile`** (multi-stage): stage `composer` (`composer install --no-dev --optimize-autoloader`) → stage runtime `php:8.5-fpm` (tag patch ≥ 8.5.12, dipin di `ARG PHP_VERSION`), ekstensi `pdo_pgsql`, `zip`, `gd`, `intl`, `opcache`; `deploy/php/php.ini` (`upload_max_filesize=25M`, `post_max_size=25M`, `memory_limit=512M`, `max_execution_time=120`, `expose_php=Off`, opcache on); user non-root `www-data`; entrypoint: `php artisan config:cache route:cache` lalu `php-fpm`. Migration dijalankan manual (`docker compose run --rm app php artisan migrate --force`) sebagai langkah deploy eksplisit.
- **Image nginx**: multi-stage `frontend/Dockerfile` (`node:22-alpine` → `npm ci && npm run build`) → `nginx:1.28-alpine` dengan `dist/` di `/usr/share/nginx/html` dan `deploy/nginx/prism.conf`. Untuk FastCGI, Nginx memerlukan `backend/public/index.php` path — `SCRIPT_FILENAME /var/www/html/public/index.php` (Nginx tidak perlu file PHP lokal karena hanya meneruskan).
- `.dockerignore` di backend/frontend: `vendor`, `node_modules`, `.env`, `storage/logs/*`, `.claude`, `.kiro`, `tests`, `*.xlsx`.

### 27.2 Compose (`docker-compose.yml`)
| Service | Image | Ports | Volume | Restart | Healthcheck |
|---|---|---|---|---|---|
| nginx | build frontend/Dockerfile | 80, 443 (host) | sertifikat (ro) | unless-stopped | `wget -q -O- http://localhost/healthz` |
| app | build backend/Dockerfile | — (internal 9000) | `storage:/var/www/html/storage` | unless-stopped | request FastCGI ke `/up` dengan `cgi-fcgi` (paket `fcgi` dipasang di image): `REQUEST_METHOD=GET SCRIPT_NAME=/up REQUEST_URI=/up SCRIPT_FILENAME=/var/www/html/public/index.php cgi-fcgi -bind -connect 127.0.0.1:9000` |
| scheduler | sama dengan app | — | `storage` | unless-stopped | `pgrep -f schedule:work` |
| db | `postgres:17-alpine` | **tidak diekspos** | `pgdata` | unless-stopped | `pg_isready -U $POSTGRES_USER` |

Env: `app` & `scheduler` membaca `/opt/prism/backend.env` (file `chmod 600`); `db` membaca `POSTGRES_*` dari `/opt/prism/.env`. Logging driver `json-file` (`max-size: 10m`, `max-file: 5`).

### 27.3 Reverse proxy & HTTPS
- `server :80` → `return 301 https://$host$request_uri;` (kecuali `/.well-known/acme-challenge/` bila certbot webroot).
- `server :443 ssl http2`: TLS 1.2/1.3, sertifikat dari `TLS_CERT_PATH`; header 18.2; `client_max_body_size 25m`; `location / { try_files $uri $uri/ /index.html; }`; `location ~ ^/(api|sanctum|up)(/|$) { fastcgi_pass app:9000; include fastcgi_params; fastcgi_param SCRIPT_FILENAME /var/www/html/public/index.php; fastcgi_read_timeout 120s; fastcgi_param HTTP_X_REQUEST_ID $request_id; }`; aset `/assets/` cache 1 tahun (hash nama file), `index.html` `no-cache`.
- Sumber sertifikat: Let's Encrypt (certbot di host, mode webroot/standalone) bila domain publik; sertifikat internal dari IT bila intranet (OQ-03).

### 27.4 Backup
FR-111. Cron host: `0 18 * * * /opt/prism/deploy/backup.sh` (18:00 UTC = 01:00 WIB). Skrip: `docker compose exec -T db pg_dump -Fc -U prism prism | gpg --encrypt --recipient "$PRISM_BACKUP_GPG_RECIPIENT" --trust-model always -o "$DIR/prism_$(date +%Y%m%d_%H%M).dump.gpg"` (streaming — tidak ada plaintext di disk), `set -euo pipefail`, retensi via `find -mtime`, exit code non-zero tercatat di syslog. Restore: `gpg --decrypt file | docker compose exec -T db pg_restore --clean --if-exists -U prism -d prism`.

### 27.5 Prosedur deploy (ringkas — rinci di `docs/DEPLOYMENT.md`)
1. Prasyarat host: Ubuntu 24.04 LTS, Docker Engine + Compose v2, `ufw` (allow 22, 80, 443), NTP aktif, `gnupg`, (certbot).
2. Clone repo ke `/opt/prism`, isi `.env` & `backend.env` dari contoh, impor kunci publik GPG.
3. `docker compose build && docker compose up -d db`.
4. `docker compose run --rm app php artisan key:generate --show` → isi `APP_KEY`.
5. `docker compose run --rm app php artisan migrate --force && … db:seed --force`; lalu hapus `PRISM_ADMIN_PASSWORD` dari env.
6. `docker compose up -d`; cek `docker compose ps` (semua healthy), `curl -I https://…`.
7. Login Admin → ganti password → UAT smoke.
8. Pasang cron backup; jalankan sekali & uji restore ke DB sementara.

---

## 28. DEVELOPMENT WORKFLOW

1. **Setup repository** — clone; `backend`: `composer install`, salin `.env.example`, `php artisan key:generate`; PostgreSQL lokal (native atau `docker compose -f docker-compose.dev.yml up -d`); buat DB `prism` & `prism_test`; `php artisan migrate --seed`; `php artisan serve` (:8000). `frontend`: `npm install`, `npm run dev` (:5173, proxy `/api` & `/sanctum` sudah ada).
2. **Per phase** (Bagian 29): baca PRD bagian terkait → migration + model + factory → service (bila ada) → Form Request + controller + route → test Pest (sukses, validasi, otorisasi, audit) → service frontend → halaman → test komponen bila kritis → `pint`, `npm run lint`, `php artisan test`, `npm run test`, `npm run build`.
3. **Commit** — satu task = satu commit dengan pesan `TASK-xxx: ringkasan singkat` (Bahasa Indonesia); perubahan dokumen memakai awalan `docs:`. Commit dibuat setelah task diverifikasi dan direview pemilik project.
4. **Data** — hanya data dummy (`prism:dummy-excel`); file Excel asli tidak pernah masuk repo/issue/chat desainer.
4a. **Remote repository (v1.1)** — repo boleh di-host di **GitHub private akun pribadi** (keputusan mentor). Aturan: repo tetap *private*; akun GitHub memakai 2FA; sebelum `git push`, pastikan `git status` tidak memuat `.env`, `.env.testing`, atau file `*.xlsx/*.xls/*.csv` (sudah di-`.gitignore`, tetapi cek ulang); jangan menaruh data pegawai di issue/PR/wiki; aktifkan *secret scanning push protection* bila tersedia untuk repo private akun tersebut. Kolaborator hanya pemilik project & mentor.
5. **Review** — sebelum merge: checklist DoD phase + `composer audit` + `npm audit` (minimal sebelum rilis).
6. **Integration** — setiap akhir phase backend+frontend dijalankan bersama dan J-xx terkait diuji manual.
7. **Deployment** — **v1.1: ditunda**, belum ada server. Aplikasi dijalankan & di-UAT di lingkungan lokal developer (`php artisan serve` + `npm run dev` + PostgreSQL lokal) dengan data dummy. Phase 11 dikerjakan saat server tersedia.
8. **Hardening** — Phase 12.

Urutan phase mempertimbangkan dependency: user (PIC harus ada) → kolom → paket (butuh kolom) → dataset (butuh kolom) → pemberian akses & distribusi (butuh paket + dataset) → unduh (butuh distribusi) → scheduler (butuh distribusi) → audit viewer & rekap (butuh data event) → deployment → hardening. i18n diletakkan di **awal** (Phase 1) — lihat catatan konflik di Bagian 29.

---

## 29. IMPLEMENTATION PHASES

> **Konflik yang diselesaikan — urutan i18n.** Prompt mendaftar fitur belum dibuat dengan i18n di akhir ("…, Rekap, i18n, Deployment"), sementara constraint [USER] menyatakan "dua bahasa … dengan i18n sejak awal". PRD menempatkan **fondasi i18n di Phase 1** agar setiap halaman baru langsung memakai `t()` (biaya migrasi teks belakangan lebih besar). Daftar di prompt diperlakukan sebagai daftar fitur, bukan urutan wajib.

> **Status saat ini:** Phase "pra-0" (login 3 peran, master divisi, audit log dasar) sudah selesai di commit `c557e4a`. Phase 0 di bawah melengkapi fondasi yang belum ada (test, konfigurasi, hardening dasar) tanpa membangun ulang.

**PHASE 0 — Foundation & baseline hardening**
- Objective: repo siap dikembangkan dengan aman: test berjalan di PostgreSQL, fitur yang ada teruji, konfigurasi & error handling konsisten.
- Tasks: TASK-001 … TASK-011.
- Files/modules: `backend/composer.json`, `.env.example`, `phpunit.xml`, `tests/`, `routes/web.php`, `bootstrap/app.php`, `app/Models/AuditLog.php`, `app/Http/Middleware/*`, `app/Exceptions/*`, `config/prism.php`, migrations baru (indeks, trigger), `frontend/src/services/api.js`, `frontend/src/components/Modal.jsx`, `frontend/src/pages/Divisi.jsx`, `frontend/package.json` (vitest), `README.md`.
- Dependencies: —
- Verification: `php artisan test` hijau (TEST-001…020), `npm run test` & `npm run lint` & `npm run build` hijau, `vendor/bin/pint --test` bersih.
- DoD: semua task Phase 0 Done; FR-001…FR-005 berstatus Done kecuali bagian yang eksplisit ditunda ke Phase 2.

**PHASE 1 — i18n foundation**
- Objective: UI & pesan backend dwibahasa sejak awal.
- Tasks: TASK-012 … TASK-014.
- Files: `frontend/src/i18n.js`, `locales/*.json`, `components/LanguageSwitcher.jsx`, semua halaman/komponen yang ada, `services/api.js`, `backend/app/Http/Middleware/SetLocale.php`, `backend/lang/{id,en}/*`.
- Dependencies: Phase 0.
- Verification: TEST-118, TEST-119, TEST-121; ganti bahasa manual di Login & Divisi.
- DoD: tidak ada string UI literal tersisa di JSX (cek `grep` pola teks dalam JSX selain `t(`), pesan validasi backend mengikuti bahasa.

**PHASE 2 — Manajemen user & password**
- Objective: Admin HR dapat mengelola akun PIC/Pimpinan; wajib ganti password.
- Tasks: TASK-015 … TASK-020.
- Dependencies: Phase 0, 1.
- Verification: TEST-021…034, TEST-138, TEST-139; J-01 & J-09 manual.
- DoD: FR-010, FR-011, FR-012 Done; Admin seeder dipaksa ganti password.

**PHASE 3 — Master Kolom**
- Objective: daftar kolom resmi + alias + klasifikasi tersedia & dapat dikelola.
- Tasks: TASK-021 … TASK-024.
- Dependencies: Phase 2 (tidak keras; hanya pola UI).
- Verification: TEST-035…042.
- DoD: FR-020…022 Done; seed 132 kolom sesuai Lampiran B.

**PHASE 4 — Paket Kolom**
- Objective: paket kolom milik setiap akses divisi.
- Tasks: TASK-025 (AKSES-02…AKSES-09).
- Dependencies: Phase 3.
- Verification: TEST-043…047.
- DoD: FR-030 Done.

**PHASE 5 — Unggah & impor dataset**
- Objective: Admin mengunggah Excel, meninjau pemetaan, mengimpor, menerbitkan/membatalkan.
- Tasks: TASK-028 … TASK-036.
- Dependencies: Phase 3.
- Verification: TEST-048…072, TEST-059 durasi tercatat; J-03 manual dengan file dummy 3.000×132.
- DoD: FR-040…045 Done (FR-044 tanpa distribusi; distribusi ditambahkan Phase 6).

**PHASE 6 — Pemberian akses & distribusi**
- Objective: kewenangan recurring/sekali, distribusi otomatis saat terbit, cabut, tarik.
- Tasks: TASK-037 … TASK-040.
- Dependencies: Phase 4, 5.
- Verification: TEST-073…086; J-02, J-06, J-07 manual.
- DoD: FR-046, FR-050…053 Done; FR-044 lengkap dengan distribusi.

**PHASE 7 — Unduh + pernyataan kerahasiaan**
- Objective: PIC mengunduh file berkolom terbatas dengan bukti pernyataan berversi.
- Tasks: TASK-041 … TASK-049; TASK-064 (unduh oleh Pimpinan) setelah OQ-11 terjawab.
- Dependencies: Phase 6.
- Verification: TEST-046, TEST-087…104, TEST-120; J-04, J-11 manual; file dibuka di Excel & LibreOffice.
- DoD: FR-060…063 Done (FR-064 bila waktu cukup); G-02 & G-03 terbukti oleh test.

**PHASE 8 — Scheduler kedaluwarsa**
- Objective: status kedaluwarsa & pembersihan file berjalan otomatis.
- Tasks: TASK-050, TASK-051.
- Dependencies: Phase 7.
- Verification: TEST-105…108; `php artisan schedule:work` lokal.
- DoD: FR-070 Done.

**PHASE 9 — Audit log viewer**
- Tasks: TASK-052, TASK-053. Dependencies: Phase 7 (agar katalog event lengkap). Verification: TEST-109…113. DoD: FR-080, FR-081 Done.

**PHASE 10 — Rekap & beranda**
- Tasks: TASK-054, TASK-055. Dependencies: Phase 7. Verification: TEST-114…117; J-08 manual. DoD: FR-090, FR-091 Done.

**PHASE 11 — Deployment — ⏸ DITUNDA (v1.1)**
- Status: ditunda karena belum ada server (OQ-02/OQ-03). Aplikasi dijalankan lokal dulu. Spesifikasi di bawah dipertahankan; dikerjakan setelah server tersedia. Phase 12 tidak menunggu phase ini (lihat catatan Phase 12).
- Objective: fresh deployment Docker Compose di VPS Ubuntu dengan HTTPS, scheduler, backup terenkripsi.
- Tasks: TASK-056 … TASK-060.
- Dependencies: server tersedia (OQ-02/OQ-03); secara teknis Phase 0.
- Verification: TEST-122…130 di VM/VPS staging bersih.
- DoD: FR-110…112 Done; `docs/DEPLOYMENT.md` diikuti orang lain tanpa bantuan.

**PHASE 12 — Production hardening & UAT**
- Objective: keamanan, performa, aksesibilitas, UAT pengguna.
- Tasks: TASK-061 … TASK-063.
- Dependencies: Phase 0–10. **v1.1:** dijalankan di lingkungan lokal; item yang membutuhkan Nginx/Docker (TEST-133 header keamanan, pengukuran di staging) ditandai *ditunda bersama Phase 11*.
- Verification: TEST-131…137 (lokal; TEST-133 ditunda); UAT J-01…J-12 oleh Admin HR, Pimpinan & 1–2 PIC uji dengan data dummy.
- DoD: Bagian 32 terpenuhi.

---

## 30. IMPLEMENTATION TASK BREAKDOWN

Format ringkas; setiap task harus lulus "Verification" sebelum dianggap Done.

### Phase 0

**TASK-001 — Kunci versi PHP & config PRISM**
- Requirement: constraint PHP [USER], 12.5 · Dependencies: —
- Files: `backend/composer.json`, `backend/config/prism.php` (baru)
- Notes: `"php": ">=8.5.12"`; `config.platform-check` default; `config/prism.php` membaca env `PRISM_*` (12.5).
- Verification: `composer validate`; `php artisan config:show prism`.
- Done when: composer menolak PHP < 8.5.12; config terbaca.

**TASK-002 — Perbarui `.env.example`**
- Requirement: Bagian 22 · Files: `backend/.env.example`
- Notes: pgsql, `APP_LOCALE=id`, `APP_FALLBACK_LOCALE=id`, `APP_FAKER_LOCALE=id_ID`, `SANCTUM_STATEFUL_DOMAINS=localhost:5173`, `PRISM_*` (tanpa nilai secret), hapus blok AWS/REDIS/MEMCACHED; komentar singkat.
- Done when: setup baru dari README memakai file ini tanpa edit selain secret.

**TASK-003 — Infrastruktur test PostgreSQL**
- Requirement: 25.1 · Files: `backend/phpunit.xml`, `backend/.gitignore`, `backend/.env.testing.example`, `tests/Pest.php`, `database/factories/{EntitasFactory,DivisiFactory}.php`, `UserFactory` (default PIC aktif + state `adminHr()`, `pic(Divisi)`, `pimpinan()`, `nonaktif()`), `tests/Feature/DatabaseTestEnvironmentTest.php`.
- Notes: `phpunit.xml` hanya `DB_CONNECTION=pgsql`, `DB_DATABASE=prism_test`; host/user/**password** DB test & `APP_KEY` test di `.env.testing` (gitignored, diisi developer; contoh di `.env.testing.example`). Aktifkan `->use(LazilyRefreshDatabase::class)` (migrasi hanya untuk test yang menyentuh DB). Login di test cukup `actingAs()` — tidak perlu helper `tests/Support`.
- Verification: `php artisan test` berjalan di PostgreSQL.

**TASK-004 — Hilangkan halaman Blade welcome**
- Requirement: constraint "REST API JSON saja" · Files: `routes/web.php`, `resources/views/welcome.blade.php`, `tests/Feature/ExampleTest.php`
- Notes: **Diputuskan: route `GET /` dihapus** (bukan JSON) — di production `/` disajikan SPA oleh Nginx, Laravel tidak pernah menerimanya. `routes/web.php` dipertahankan berisi komentar karena masih direferensikan `bootstrap/app.php`. ExampleTest diganti `tests/Feature/ApiOnlyTest.php` (`/up` 200, `/` 404).
- Done when: tidak ada view Blade yang dirender.

**TASK-005 — Test fitur yang sudah ada**
- Requirement: FR-001…FR-004 · Files: `tests/Feature/AuthControllerTest.php`, `tests/Feature/DivisiControllerTest.php` (nama `{Class}Test.php`; nama awal `AuthTest.php`/`DivisiTest.php` diblokir antivirus AVG di mesin dev), `DivisiController` (normalisasi spasi ganda BR-002)
- Verification: TEST-001…003, TEST-006, TEST-010…016.

**TASK-006 — Audit log: indeks, trigger append-only, aktor system**
- Requirement: FR-005, FR-081, BR-056 · Files: migration `add_indexes_to_core_tables`, migration `make_audit_logs_append_only`, `app/Models/AuditLog.php`
- Notes: fungsi PL/pgSQL `prism_tolak_ubah()` `RAISE EXCEPTION 'append-only'`; trigger `BEFORE UPDATE OR DELETE` (per baris) **dan `BEFORE TRUNCATE`** (per statement). Aksi system dicatat lewat method eksplisit **`AuditLog::recordSystem()`** (`user_id`/`ip_address` NULL, `metadata.aktor='system'`) — **bukan** deteksi `runningInConsole()`, karena test Pest juga berjalan di console sehingga audit dari test HTTP akan salah tercap "system". Indeks `divisi_riwayat(divisi_id, berlaku_mulai)`, `audit_logs(action, created_at)`, `audit_logs(user_id, created_at)`. Test: `tests/Feature/AuditLogTest.php`.
- Verification: TEST-018…020, TEST-112 (bagian audit_logs).

**TASK-007 — Format error & penanganan di frontend**
- Requirement: Bagian 23 · Files: `app/Exceptions/BusinessRuleException.php`, `bootstrap/app.php`, `lang/id/pesan.php` (awal), `frontend/src/services/api.js`
- Notes: render `{message, code, ...extra}`; production 500 generik; interceptor 401/419 → `/login`, 403 `PASSWORD_HARUS_DIGANTI` → `/ganti-password`; `getErrorMessage` mendukung Blob & `code`.
- Verification: TEST-130 + `tests/Feature/BusinessRuleExceptionTest.php`; TEST-008 (test frontend interceptor 419) ditulis di TASK-009 karena Vitest baru dipasang di sana.
- Realisasi: `BusinessRuleException` me-render dirinya sendiri (method `render()`) dan memakai `ShouldntReport` (tidak masuk log); pesan default dari `lang/{id,en}/pesan.php` berdasarkan kode — file bahasa hanya berisi `SERVER_ERROR` dulu, kode lain ditambahkan oleh task yang memakainya. `bootstrap/app.php` → `respond()` mengganti 500 di production dengan pesan umum. Frontend: interceptor 401/419 → `/login`, 403 `PASSWORD_HARUS_DIGANTI` → `/ganti-password`, error Blob di-parse otomatis; terjemahan kode error via i18n menyusul di TASK-012/013 (sementara memakai `message` dari backend yang sudah sesuai bahasa).

**TASK-008 — User aktif, divisi aktif, limiter login**
- Requirement: FR-001, FR-002, BR-007, BR-010, BR-016, BR-017 · Files: `app/Http/Middleware/EnsureActiveUser.php`, `bootstrap/app.php` (alias `active`), `routes/api.php`, `AuthController`, `AppServiceProvider` (RateLimiter `login`)
- Notes: email `mb_strtolower(trim())` sebelum attempt; PIC divisi nonaktif → logout + 422 generik; middleware `active` di grup `auth:sanctum` → 401 + invalidate session.
- Realisasi: aturan "boleh masuk" ada di satu method `User::bolehMasuk()` (aktif + divisi aktif untuk PIC), dipakai login lewat `Auth::attemptWhen()` (user tidak pernah ter-login bila gagal) dan oleh middleware `EnsureActiveUser`. `AdminSeeder` ikut menyimpan email huruf kecil. Helper test `lanjutkanSesi()` dipindah ke `tests/Pest.php`.
- Verification: TEST-004, TEST-005, TEST-007 (`AuthControllerTest`, `EnsureActiveUserTest`).

**TASK-009 — Infrastruktur test frontend**
- Requirement: 25.1 · Files: `frontend/package.json` (dev: vitest, @testing-library/react, @testing-library/jest-dom, jsdom), `vite.config.js` (`test: {environment:'jsdom'}`), `src/__tests__/api.test.js`
- Realisasi: vitest 5.0.5, @testing-library/react 16.3.3, @testing-library/jest-dom 7.0.1, jsdom 30.1.3 (devDependencies saja). Setup `src/__tests__/setup.js` (jest-dom + cleanup). Redirect di `api.js` lewat objek `navigasi.ke()` yang dapat diamati test (jsdom tidak mendukung pindah halaman). Test: `api.test.js` (TEST-008 + interceptor & `getErrorMessage`) dan `RoleGuard.test.jsx` (bukti infrastruktur test komponen).
- Verification: `npm run test` hijau (TEST-008).

**TASK-010 — UI riwayat divisi & `namaPada()`**
- Requirement: FR-004, BR-006 · Files: `components/Modal.jsx` (baru), `pages/Divisi.jsx`, `services/divisiAPI.js` (`fetchRiwayat`), `app/Models/Divisi.php` (`namaPada`)
- Notes: sekalian perbaiki error lint yang sudah ada sejak commit awal `c557e4a` di `Divisi.jsx` baris 38 (`react-hooks/set-state-in-effect`: `loadDivisi()` memanggil setState langsung di dalam `useEffect`) — syarat DoD Phase 0 "`npm run lint` hijau".
- Verification: TEST-016, TEST-017; `npm run lint` tanpa error; manual: modal dapat ditutup Esc & fokus kembali.
- Realisasi: TEST-017 di `tests/Feature/Models/DivisiTest.php`; test komponen `src/__tests__/Modal.test.jsx`. Tombol **Riwayat** tampil untuk Admin HR & Pimpinan (kolom Aksi kini selalu ada; Ubah/Nonaktifkan tetap hanya Admin HR). Perbaikan lint: `loading` awal `true` dan `loadDivisi()` tidak mengubah state sebelum `await`.

**TASK-011 — README root**
- Requirement: G-07, DoD · Files: `README.md` (root); ganti isi `frontend/README.md` boilerplate dengan rujukan ke root.
- Notes: prasyarat (PHP ≥ 8.5.12, Composer, Node 22, PostgreSQL 17), setup backend/frontend, membuat DB test, menjalankan test, akun admin dari env, larangan commit data asli.
- Done when: developer lain menjalankan app lokal hanya dari README.
- Realisasi: README root (prasyarat dengan versi minimum & versi teruji: PHP 8.5.12, Composer 2.10, PostgreSQL 18.6, Node 24.21; pembuatan DB `prism` & `prism_test`; setup backend/frontend; `.env.testing`; test; alur kerja; tabel masalah yang pernah terjadi termasuk karantina antivirus). `backend/README.md` & `frontend/README.md` (boilerplate) diganti rujukan ke README root. Diverifikasi pada **clone bersih**: `composer install` → `migrate --seed` (89 divisi, email admin tersimpan huruf kecil) → login HTTP nyata (csrf-cookie 204, login 200, `/api/user` 200) → 48 test backend, 16 test frontend, lint 0 error, build sukses.

### Phase 1

**TASK-012 — Setup i18n frontend**
- Requirement: FR-100 · Files: `package.json` (i18next, react-i18next), `src/i18n.js`, `src/main.jsx`, `src/locales/{id,en}.json`, `components/LanguageSwitcher.jsx`, `layouts/*`, `services/api.js` (header `Accept-Language`), `index.html` (`lang="id"`)
- Notes: bahasa dari `localStorage['prism.lang']` (try/catch), default `id`; `document.documentElement.lang` di-update saat ganti.
- Realisasi: i18next 26.5.11 + react-i18next 17.1.9 (`initAsync: false` karena terjemahan ada di bundle). `src/i18n.js` mengekspor `BAHASA`, `bacaBahasaTersimpan()`, `gantiBahasa()`. `LanguageSwitcher` (select) di AuthLayout (pojok kanan atas) & MainLayout (sidebar). File locale baru berisi key `bahasa.*`; teks halaman lain dipindah di TASK-013. `<title>` diganti "PRISM". Bundle awal 123 KB gzip (< 300 KB, NFR-P07). Test: `src/__tests__/i18n.test.jsx`.
- Verification: TEST-119.

**TASK-013 — Migrasi teks UI yang ada ke `t()`**
- Requirement: FR-100 · Files: `pages/auth/Login.jsx`, `pages/Dashboard.jsx`, `pages/Divisi.jsx`, `layouts/*`, `components/*`; `src/__tests__/i18n-keys.test.js`
- Realisasi: semua teks UI + pesan `getErrorMessage` (via `i18n.t`) dipindah ke `locales/{id,en}.json`, key dikelompokkan per layar (`umum`, `peran`, `menu`, `error`, `login`, `dashboard`, `divisi`). Format tanggal riwayat mengikuti bahasa (`id-ID`/`en-GB`). Sengaja tidak diterjemahkan (BR-080): "PRISM", nama produk berbahasa Inggris, "PLN Pusat". `setup.js` memuat `../i18n` agar test sama dengan aplikasi. Test: `i18n-keys.test.js` (TEST-121: key sama, tidak kosong, placeholder sama) dan `Login.test.jsx` (tampilan ID & EN).
- Verification: TEST-121; tampilan EN manual.

**TASK-014 — Locale backend**
- Requirement: FR-100, BR-080 · Files: `app/Http/Middleware/SetLocale.php` (global api middleware), `lang/id/validation.php`, `lang/en/validation.php` (`php artisan lang:publish` lalu terjemahkan id), `lang/{id,en}/pesan.php`; ganti string literal di `AuthController`, `EnsureRole` ke `__()`.
- Realisasi: `SetLocale` di-*prepend* ke grup `api` dan memakai `getPreferredLanguage(['id','en'])` (header browser seperti `en-US,en;q=0.9` → `en`; tidak didukung/tanpa header → `id`). Tidak memakai `lang:publish`: Laravel menggabungkan file bahasa aplikasi dengan bawaan framework, jadi `lang/en/validation.php` cukup berisi `attributes` (nama → name, kode → code), sedangkan `lang/id/validation.php` menerjemahkan **semua** rule framework + `attributes`. Pesan `AuthController`, `EnsureRole`, `EnsureActiveUser` dipindah ke `pesan.php` (`LOGIN_GAGAL`, `TIDAK_BERWENANG`, `SESI_TIDAK_AKTIF`). Catatan test: test client Laravel diam-diam mengirim `Accept-Language: en-us`, jadi `tests/Pest.php` mengirim `id` secara default (meniru frontend). Test: `tests/Feature/SetLocaleTest.php`.
- Verification: TEST-118.

### Phase 2

**TASK-015 — Migration & model flag password user**
- Requirement: FR-010…012, 12.2 · Files: migration `add_password_flags_to_users_table`, `app/Models/User.php` (casts, fillable tidak memuat `must_change_password` dari request publik), `UserFactory`, `AdminSeeder` (`must_change_password=true`)
- Realisasi: kolom ditambah dengan default `false` (mengisi user lama) lalu default diubah ke `true`; `AdminSeeder` mengandalkan default `true` (diuji). Factory default `false` + state `wajibGantiPassword()`. Diverifikasi dengan menjalankan migration (+ rollback) pada **salinan** database dev (`CREATE DATABASE … TEMPLATE prism`): 3 user lama tetap `false`, data utuh. Test: `tests/Feature/Models/UserTest.php`, `tests/Feature/Seeders/AdminSeederTest.php`.
- **Keamanan database lokal selama Phase 2:** `php artisan migrate` di database `prism` aman dijalankan kapan saja setelah TASK-015; user lama tidak terkunci. User baru yang dibuat lewat API (TASK-016) wajib ganti password dan baru bisa dipakai penuh setelah TASK-020.
- Verification: migrate fresh + seed; TEST-138 (setelah TASK-017).

**TASK-016 — API kelola user**
- Requirement: FR-010, API-010…013 · Files: `UserController`, `Http/Requests/{SimpanUserRequest,UbahUserRequest}`, `Http/Resources/UserResource`, `routes/api.php`
- Notes: BR-012/013 dengan `lockForUpdate`; nonaktif → hapus sesi user; audit before/after.
- Realisasi: BR-013 di `User::adalahAdminAktifTerakhir()` — mengunci **semua** baris Admin HR aktif termasuk target (`FOR UPDATE`), sehingga dua admin yang saling menonaktifkan diproses bergantian. `must_change_password = true` di-set eksplisit untuk akun baru. Status sama dengan sebelumnya → 200 tanpa audit. `JsonResource::withoutWrapping()` global (objek tunggal tanpa `{"data":…}`, sama dengan endpoint lama). Label validasi ditambah (`name`→nama, `role`→peran, `divisi_id`→divisi, nilai `pic_divisi`→"PIC Divisi"). Kode error baru: `TIDAK_BOLEH_UBAH_DIRI_SENDIRI`, `ADMIN_TERAKHIR` (422). Tanpa migration — aman untuk database `prism`. Test: `tests/Feature/UserControllerTest.php`.
- Verification: TEST-021…027.

**TASK-017 — Reset & ganti password, middleware wajib ganti**
- Requirement: FR-011, FR-012, API-014, API-015 · Files: `UserController@resetPassword`, `PasswordController` (self), `EnsurePasswordChanged`, `AuthController` (respons + `last_login_at`), routes
- Realisasi: aturan password BR-014 satu sumber via `Password::defaults()` (AppServiceProvider), dipakai tambah akun, reset, dan ganti password. Middleware alias `password.changed` membungkus semua route kecuali `GET /api/user`, `PUT /api/user/password`, `POST /api/logout`; menolak dengan 403 `PASSWORD_HARUS_DIGANTI`. Login & logout memakai guard `web` secara eksplisit. **Bug laten diperbaiki:** `User::bolehMasuk()` dulu membaca `divisi->is_active` dari relasi yang bisa sudah dimuat sebagian (`load('divisi:id,nama')`) sehingga PIC aktif terbaca nonaktif; kini selalu bertanya ke database (test regresi di `Models/UserTest`). Dampak ke database dev: akun lama (`must_change_password=false`) tidak terdampak; akun baru/hasil reset baru bisa dipakai penuh setelah TASK-020. Test: `PasswordControllerTest`, `EnsurePasswordChangedTest`, tambahan di `UserControllerTest` & `AuthControllerTest`.
- Verification: TEST-028…033, TEST-138.

**TASK-018 — Command darurat `prism:reset-admin`**
- Requirement: EC-38 · Files: `app/Console/Commands/ResetAdmin.php`
- Notes: argumen email; password dibaca via `secret()` prompt (tidak lewat argumen agar tidak masuk shell history); hanya untuk user `admin_hr`; set must_change; audit system.
- Realisasi: password diketik dua kali (konfirmasi) dan divalidasi `Password::defaults()`; email tidak membedakan kapital; menolak akun bukan Admin HR, tidak terdaftar, atau nonaktif; mengakhiri semua sesi admin (BR-018); audit via `AuditLog::recordSystem('password_direset', …, ['melalui' => 'prism:reset-admin'])`. Prosedur dicantumkan di README (tabel masalah) sampai `docs/DEPLOYMENT.md` dibuat di Phase 11. Test: `tests/Feature/Console/Commands/ResetAdminTest.php`.
- Verification: TEST-139.

**TASK-019 — Frontend halaman Pengguna**
- Requirement: FR-010, FR-011, SCR-05 · Files: `components/{Pagination,StatusBadge,ConfirmDialog}.jsx`, `services/userAPI.js`, `pages/Pengguna.jsx`, `App.jsx`, `MainLayout.jsx` (menu)
- Realisasi: modal form & reset dipisah ke `components/pengguna/{FormPenggunaModal,ResetPasswordModal}.jsx` (dirender hanya saat terbuka sehingga state form selalu segar, tanpa `useEffect`). `ConfirmDialog` belum punya prop `requireReason` — ditambahkan saat dibutuhkan (cabut akses/tarik dataset, Phase 5–6). `StatusBadge` baru mengenal `aktif`/`nonaktif`. Formatter waktu WIB dipindah ke `utils/format.js` (dipakai Divisi & Pengguna). Cari nama/email dikirim saat submit; filter peran/divisi/status langsung diterapkan dan kembali ke halaman 1; respons lama diabaikan. Stub `<dialog>` jsdom dipindah ke `setup.js`. Test: `Pagination.test.jsx`, `ConfirmDialog.test.jsx`, `Pengguna.test.jsx` (API di-mock).
- Verification: manual J-09; lint & build.

**TASK-020 — Frontend Ganti Password & redirect wajib ganti**
- Requirement: FR-012, SCR-02 · Files: `pages/auth/GantiPassword.jsx`, `services/authAPI.js` (`gantiPassword`), `ProtectedRoute.jsx`, `MainLayout.jsx` (menu profil)
- Realisasi: `/ganti-password` berada di dalam MainLayout; selama `must_change_password` MainLayout menyembunyikan semua menu fitur (tersisa bahasa, Ganti Password, Logout) dan `ProtectedRoute` mengarahkan semua route lain ke `/ganti-password`. `ProtectedRoute` meneruskan `{ user, setUser }`; `MainLayout` & `RoleGuard` kini meneruskan seluruh context. Setelah sukses: `setUser(data terbaru)` → `/` dengan pesan sukses (Dashboard membaca `location.state.pesan`). Konfirmasi dicek di klien sebelum dikirim. TEST-034 (403 `PASSWORD_HARUS_DIGANTI` → `/ganti-password`) ada di `api.test.js`; alur J-01 di `GantiPassword.test.jsx`.
- Verification: TEST-034; manual J-01.

### Phase 3

**TASK-021 — Tabel & model Master Kolom + normalisasi**
- Requirement: FR-020, FR-021, BR-020…022 · Files: migration `create_master_kolom_tables`, `Models/{MasterKolom,MasterKolomAlias}`, `Services/HeaderMatcher.php` (method `normalisasi()`), factory
- Notes: generator `kode` (`Str::slug($nama, '_')` ASCII + sufiks unik); CHECK klasifikasi & tipe; partial unique `is_kunci`.
- Realisasi: CHECK juga untuk format `kode` (`^[a-z0-9_]+$`), `urutan >= 1`, dan `sumber` alias. `HeaderMatcher::normalisasi()` juga membuang karakter tak terlihat (`\p{Cf}`: BOM, zero-width) dan memperlakukan semua spasi Unicode (NBSP dll.) sebagai spasi. `MasterKolomAlias` mengisi `nama_normal` otomatis saat disimpan (tidak pernah diisi manual). `MasterKolom::kodeUnikDari()` (slug maks 70 karakter, fallback `kolom`, sufiks `_2`, `_3`). `kode` & `is_kunci` sengaja tidak fillable. Kolom `dibuat_dari_dataset_id` ditunda ke TASK-030. Migration diuji pada salinan database dev (migrate → rollback → migrate; data lama utuh). Test: `tests/Unit/Services/HeaderMatcherTest.php`, `tests/Feature/Models/MasterKolomTest.php`.
- Verification: TEST-039 (unit normalisasi).

**TASK-022 — Seeder 132 kolom**
- Requirement: FR-022, Lampiran B · Files: `database/seeders/daftar/kolom_awal.php` (bukan `data/` — nama folder itu di-.gitignore root sebagai pengaman data pegawai), `MasterKolomSeeder.php`, `DatabaseSeeder.php`
- Notes: array `[urutan, nama, klasifikasi, tipe_data]` persis Lampiran B; NIP `is_kunci=true`; alias sumber `seed`; idempoten berdasarkan `kode`.
- Realisasi: data `[nama, klasifikasi, tipe_data]` (urutan = posisi di daftar). Kode = `Str::slug(nama, '_')` (132 kode unik, mis. `nip`, `birth_date`). Seeder bisa dijalankan sendiri: `php artisan db:seed --class=MasterKolomSeeder`. Idempoten & tidak menimpa perubahan Admin: entri **dilewati seluruhnya** bila kode sudah ada **atau** namanya sudah dikenali sebagai nama/alias kolom lain; tidak ada update. 10 kolom OQ-06 diberi `keterangan`. `nama_normal` alias diisi eksplisit karena `DatabaseSeeder` memakai `WithoutModelEvents` (event model mati). Tidak menulis audit log (data instalasi). Diverifikasi pada salinan database dev: jalan pertama 132 dibuat, jalan kedua 0 dibuat. Test: `tests/Feature/Seeders/MasterKolomSeederTest.php`.
- Verification: TEST-041, TEST-042.

**TASK-023 — API Master Kolom & alias**
- Requirement: FR-020, FR-021, API-020…025 · Files: `KolomController`, Form Requests, `KolomResource`, routes
- Realisasi: keunikan nama/alias dicek setelah normalisasi lewat rule `App\Rules\NamaKolomUnik` (rule `unique` bawaan membandingkan teks mentah); saat ubah, nama/alias milik kolom itu sendiri boleh dipakai lagi. Ganti nama → nama lama menjadi alias bersumber `rename` (bila belum ada) dan nama baru menjadi alias `manual`. Tambah kolom tanpa `klasifikasi`/`tipe_data`/`urutan` → `sensitif`/`teks`/urutan terakhir+1; saat ubah, field kosong berarti tidak berubah. Mengirim `klasifikasi` saat ubah menandai `klasifikasi_ditinjau = true`. Filter tambahan `perlu_ditinjau=1`. Kode error baru: `KOLOM_KUNCI_WAJIB_AKTIF`, `ALIAS_NAMA_RESMI` (422); alias milik kolom lain → 404. Field `jumlah_paket` ditambahkan di TASK-025. Tanpa migration. Test: `tests/Feature/KolomControllerTest.php`.
- Verification: TEST-035…038, TEST-040.

**TASK-024 — Frontend Master Kolom**
- Requirement: SCR-06 · Files: `services/kolomAPI.js`, `components/KlasifikasiBadge.jsx`, `pages/Kolom.jsx`, App/menu
- Realisasi: semua kolom dimuat sekali; cari (nama, kode, **alias**) & filter (klasifikasi, status, perlu ditinjau) di browser. Modal di `components/kolom/{FormKolomModal,AliasModal}.jsx`; info rename muncul begitu nama diubah; alias nama resmi tidak bisa dihapus (tombol nonaktif, backend tetap menolak). Tombol Nonaktifkan untuk NIP dinonaktifkan. Pemuatan ulang lewat penghitung `muatUlang` (pola yang lolos aturan lint `set-state-in-effect`). Kolom "jumlah paket" di tabel menyusul TASK-025. Test: `src/__tests__/Kolom.test.jsx`.
- Verification: manual: rename menampilkan alias baru; lint/build.

### Phase 4

**TASK-025 — Paket kolom per akses divisi (AKSES-02…AKSES-09)**
- Requirement: FR-030, FR-022, FR-050…FR-054, BR-031, BR-033, BR-042, BR-047, BR-049, SCR-12, SCR-13 · Files: migration `create_paket_kolom_tables`, `Models/PaketKolom`, `Services/DistribusiService`, `PemberianAksesController`, `pages/{PemberianAkses,PemberianAksesForm}.jsx`, `components/{ChecklistFieldKategori,PilihDivisi,PaketKolomModal}.jsx`
- Realisasi: skema langsung ke bentuk akhir karena aplikasi belum pernah di-deploy. Satu paket untuk satu akses ditegakkan unique index, dan test skema memastikan indeks serta trigger terpasang. Setiap divisi menerima salinan paketnya. Aktifkan kembali membuat baris baru. Kategori ada di daftar seeder dan Kelola Kolom.
- Verification: TEST-043…047.

### Phase 5

**TASK-028 — Pasang Laravel Excel**
- Requirement: constraint [USER], R-01 · Files: `composer.json/lock`, `config/excel.php` (publish; temp path `storage/app/private/excel-temp`)
- Notes: `composer require maatwebsite/excel`; bila konflik dengan Laravel 13/PHP 8.5, pakai versi rilis yang mendukung; bila belum ada sama sekali, **berhenti dan laporkan** — fallback yang disarankan: `phpoffice/phpspreadsheet` langsung (dependency inti Laravel Excel) dengan `ReadFilter` per chunk; catat keputusan di PRD Bagian 20.
- Realisasi: `maatwebsite/excel` **^4.0** (4.0.6) + `phpoffice/phpspreadsheet` 5.10.0; paket lain di `composer.lock` tidak berubah versi. `config/excel.php` dipublish dengan `temporary_files.local_path` = `storage/app/private/excel-temp` (diabaikan Git oleh `storage/app/private/.gitignore`). Catatan Windows: `composer.bat` berjalan lewat cmd.exe yang menelan karakter `^`, jadi constraint ditulis langsung di `composer.json` lalu `composer update maatwebsite/excel`. `composer require` juga menjalankan `boost:update` yang menambah aturan "Test Enforcement" ke `backend/AGENTS.md`/`CLAUDE.md` (dibiarkan, dibuat otomatis oleh Boost). Smoke test: `tests/Feature/LaravelExcelTest.php` (membaca xlsx dummy 3 baris, memastikan tidak ada file sementara tertinggal).
- Verification: `composer show maatwebsite/excel`; smoke baca file kecil.

**TASK-029 — Data dummy: command & fixture test**
- Requirement: NFR-PR06, 15.7 · Files: `Console/Commands/BuatDummyExcel.php` (`prism:dummy-excel {--baris=3000} {--kolom-tambahan=} {--tanpa=} {--output=}`), `tests/Support/ExcelFixture.php`
- Notes: header dari Master Kolom aktif; nilai faker `id_ID`; NIP format fiktif; tanggal sebagai serial Excel untuk kolom tanggal; output default `storage/app/private/dummy/` (ter-gitignore).
- Realisasi: logika di `app/Services/DummyExcel.php` (dipakai command & fixture): `baris()` membuat pegawai fiktif yang konsisten (jenis kelamin ↔ Gen., umur ↔ tanggal lahir, Organisasi 1…5 bertingkat), dikenali lewat **kode** Master Kolom; NIP `9X00001ZZ`…, Personel Number `9xxxxxxx`, No KTP berawalan `99`, email `@contoh.test`; kolom hukuman disiplin/ADT/alamat tambahan ±95% kosong seperti file asli. `tulis()`: teks selalu sel teks (NIP `00123` tetap teks), angka sebagai angka, tanggal sebagai serial Excel berformat `dd/mm/yyyy`. Command: tambahan opsi `--seed` (isi bisa diulang); `--tanpa` cocok ke nama (ternormalisasi) atau kode dan menolak nama yang tidak dikenal; `--baris` 1–20.001 (20.001 untuk menguji batas BR-035); kolom tambahan diisi teks acak. PhpSpreadsheet butuh ±1 KB/sel (3.000×132 ≈ 330 MB, ±10 detik), jadi command menaikkan `memory_limit` seperlunya hanya untuk dirinya. `tests/Support/ExcelFixture.php`: `buat()` (header/baris persis, untuk kasus salah), `unggahan()` (`UploadedFile`), `pegawai()` (dari Master Kolom); file dihapus otomatis lewat `afterEach` di `tests/Pest.php`. Hasil verifikasi: 3.000×132 terbentuk (2,0 MB, 9,8 detik) dan terbaca ulang utuh oleh PhpSpreadsheet; **LibreOffice belum tersedia di mesin dev, jadi pembukaan di LibreOffice/Excel perlu dicek manual**. Test: `tests/Feature/Console/Commands/BuatDummyExcelTest.php`, `tests/Feature/ExcelFixtureTest.php`.
- Verification: file 3.000×132 terbentuk dan dapat dibuka LibreOffice.

**TASK-030 — Tabel & model dataset**
- Requirement: 12.3 · Files: migration `create_dataset_tables`, `Models/{Dataset,DatasetKolom,DatasetBaris}`, factory
- Notes: partial unique `periode WHERE status='terbit'`; CHECK status; `data` jsonb cast `array`. **Juga** tambahkan kolom `master_kolom.dibuat_dari_dataset_id` (uuid nullable, FK `dataset`) yang ditunda dari TASK-021.
- Realisasi: migration `2026_11_02_033600_create_dataset_tables`. CHECK tambahan selain status: `periode` harus tanggal 1 (`dataset_periode_awal_bulan`); `dataset_kolom.status_pemetaan` 6 nilai; konsistensi `(status_pemetaan IN ('baru','abaikan')) = (master_kolom_id IS NULL)`; `posisi >= 1`; `nomor_baris >= 2`. Index `hash_file` untuk peringatan `FILE_PERNAH_DIUNGGAH`. Model `Dataset` (HasUuids; cast `periode` date, `ringkasan_validasi`/`kolom_hilang` array; relasi `kolom` urut posisi, `baris`, `pengunggah`, `penerbit`, `penutup`) — **status, hasil impor, dan data terbit/tutup sengaja tidak fillable**, hanya diubah lewat transisi. `DatasetKolom`, `DatasetBaris` tanpa timestamps. `MasterKolom::datasetAsal()`. Factory state `siap()`, `terbit()`, `ditarik()`, `dibatalkan()`. **Catatan untuk unduhan (BR-054):** JSONB tidak menyimpan urutan key, jadi urutan kolom file unduhan harus diambil dari `master_kolom.urutan`, bukan dari urutan key `data`. Migration diuji pada salinan database dev (migrate → rollback → migrate; data lama utuh). Test: `tests/Feature/Models/DatasetTest.php`.
- Verification: migrate fresh.

**TASK-031 — HeaderMatcher: pencocokan & duplikat**
- Requirement: BR-021, BR-024, BR-036, BR-037 · Files: `Services/HeaderMatcher.php`, `tests/Unit/HeaderMatcherTest.php`
- Notes: input array header → output per posisi `{status_pemetaan, master_kolom}` + error duplikat/NIP/header kosong. Satu query memuat semua alias (bukan per header).
- Realisasi: `HeaderMatcher::cocokkan(array $header)` (indeks 0 = kolom A) → `HasilPencocokanHeader` (readonly): `pemetaan` (header terisi: posisi, header_asli apa adanya, status `dikenal`/`baru`/`nonaktif`, `master_kolom`), `headerKosong` (posisi saja — keputusan BR-035 "abaikan diam-diam vs 422 `HEADER_KOSONG`" ada di pembaca file TASK-032 karena perlu melihat isi sel), `duplikat` (dikelompokkan per kolom master bila dikenal, per nama ternormalisasi bila belum), `adaNip` (kolom ber-`is_kunci`), `kolomHilang` (kolom **aktif** yang tidak ada, urut posisi; kolom nonaktif tidak dihitung hilang), `jumlahPerStatus()`. `pastikanSah()` melempar 422 `HEADER_DUPLIKAT` (lebih dulu) lalu `KOLOM_NIP_TIDAK_ADA`; `errors.file` berisi rincian per kelompok dengan **huruf kolom Excel**, mis. "Header duplikat: NIP, nip (kolom A, C)" (PRD contoh memakai nomor; huruf lebih mudah dicari di Excel). Total 3 query berapa pun jumlah header. Test pencocokan butuh database, jadi berada di `tests/Feature/Services/HeaderMatcherTest.php`; test normalisasi tetap di `tests/Unit/Services/HeaderMatcherTest.php`.
- Verification: unit test kasus EC-21…23.

**TASK-032 — API unggah dataset**
- Requirement: FR-040, API-040 · Files: `DatasetController@store`, `UnggahDatasetRequest`, `DatasetResource`, routes, limiter `unggah`
- Notes: baca header saja (`HeadingRowImport` dengan formatter `none` atau PhpSpreadsheet `ReadFilter` baris 1); hapus file bila 422; `kolom_hilang`; peringatan hash.
- Realisasi: header dibaca dengan PhpSpreadsheet langsung (`Services/PembacaHeaderExcel.php`), bukan `HeadingRowImport`, karena perlu `listWorksheetInfo` dan `ReadFilter`: (1) `listWorksheetInfo` sheet pertama → `FILE_TIDAK_VALID` / `FILE_KOSONG` (< 2 baris) / `MELEBIHI_BATAS` (> 20.001 baris di XML); (2) muat baris 1 saja; > 300 header terisi atau header > 255 karakter → `MELEBIHI_BATAS` (`errors.file` berisi rincian, huruf kolom); (3) bila ada header kosong, pass kedua hanya untuk kolom itu → `HEADER_KOSONG` dengan huruf kolom bila ada isinya, selain itu diabaikan diam-diam. File 3.000×132: 1,85 detik, memori puncak 32 MB. Urutan cek: validasi request → `FILE_TIDAK_VALID` → `FILE_KOSONG` → `MELEBIHI_BATAS` → `HEADER_KOSONG` → `HEADER_DUPLIKAT` → `KOLOM_NIP_TIDAK_ADA`. Validasi request: `extensions:xlsx` + `mimes:xlsx` (isi file; .xls/.csv/.xlsm dan file yang diganti nama ditolak dengan pesan "File harus berformat Excel .xlsx"), `max:20480`. File disimpan `unggahan/{uuid}.xlsx` di disk `local` (privat) dan **dihapus pada kegagalan apa pun** (termasuk error database). Nama file asli: tanpa folder & karakter kontrol. Respons 201 = `DatasetResource` + `peringatan` (`FILE_PERNAH_DIUNGGAH` berisi `dataset_id` & `judul`, hanya dataset yang tidak dibatalkan). Limiter `unggah` 10/menit per user. Audit `dataset_diunggah` tanpa isi file. Test: `tests/Feature/DatasetControllerTest.php`; fixture ditambah `ExcelFixture::fileMentah()` (file sungguhan, karena `UploadedFile::fake()` melaporkan jenis file dari namanya).
- Verification: TEST-048…054.

**TASK-033 — Impor baris**
- Requirement: FR-041, FR-042, API-043 · Files: `Services/ImporDatasetService.php`, `DatasetController@impor`, `ImporDatasetRequest`, `tests/Unit/KonversiNilaiTest.php`
- Notes: `lockForUpdate()->` + `NOWAIT` untuk `SEDANG_DIPROSES`; `ignore_user_abort(true)`; `set_time_limit(120)`; kelas import Laravel Excel `ToArray` + `WithChunkReading` (500) + `WithStartRow(2)` + `WithCalculatedFormulas`, **tanpa** `ShouldQueue` (sinkron, di dalam transaksi yang dibuka service); `DB::table('dataset_baris')->insert($chunk)`; keputusan diterapkan di transaksi yang sama; ringkasan validasi.
- Notes (dari TASK-032): saat unggah, jumlah baris diambil dari struktur XML (baris kosong berformat ikut terhitung). Impor wajib menghitung ulang secara tepat setelah melewati baris kosong: 0 baris data → `FILE_KOSONG`, > 20.000 → `MELEBIHI_BATAS`. Kolom berheader kosong (yang lolos unggah karena kosong) tidak diimpor.
- Realisasi: `ImporDatasetService` — satu transaksi: `lock('for update nowait')` (PG 55P03 → 409 `SEDANG_DIPROSES`) → cek status/file → `PEMETAAN_BELUM_LENGKAP` (422, `header[]`) → terapkan keputusan → hapus baris lama (EC-19) → baca per chunk → status `siap` + audit. Keputusan: `kolom_baru` (nama default = header; klasifikasi default `sensitif`; **`klasifikasi_ditinjau=false` selalu**, agar muncul di pengingat Beranda FR-091; `dibuat_dari_dataset_id`; alias untuk nama & header bersumber `unggahan`; audit `kolom_dibuat`), `alias` (audit `kolom_alias_ditambah`; kolom itu dikeluarkan dari `kolom_hilang`), `abaikan`. Bila sejak unggah header sudah menjadi alias kolom lain → 409 `PEMETAAN_BERUBAH` (kode baru). Validasi keputusan di `ImporDatasetRequest` (posisi harus header `baru`; alias hanya ke kolom aktif yang belum ada di file & tidak dipilih dua kali; nama kolom baru unik ternormalisasi). Pembacaan: `Imports/BarisDatasetImport` (Laravel Excel `ToArray` + `WithChunkReading` 500 + `WithStartRow(2)` + `WithCalculatedFormulas` + `WithMultipleSheets` **hanya sheet pertama** — tanpa ini Laravel Excel mengimpor semua sheet) + `RemembersChunkOffset` untuk nomor baris. Konversi `Services/KonversiNilai` (BR-039; tanggal mustahil seperti 31/02 ditolak, bukan digeser). Ringkasan `Services/RingkasanValidasi`: `nip_duplikat.jumlah` = jumlah baris yang NIP-nya berulang, `contoh[{nip, baris[]}]`; `baris_kosong_dilewati` = baris kosong di antara header dan baris data terakhir (baris kosong berformat di bawah data tidak dihitung, karena Laravel Excel tidak mengembalikannya). **Temuan keamanan:** Laravel Excel 4 tidak menghapus salinan file sementara lokal bila impor chunk gagal → service memakai `Reader` dengan `TemporaryFileFactory` ke folder `excel-temp/impor-{id}` yang dihapus di `finally`. Error tak terduga → 422 `IMPOR_GAGAL` + `baris`; log hanya jenis error & nomor baris (pesan asli bisa memuat nilai data). Respons = `DatasetResource` (+ `ringkasan_validasi`, `diimpor_pada`). **TEST-059:** 3.000×132 = 15,8 detik, tambahan memori ±49 MB (muat di `memory_limit` 128 MB); test berat ini dijalankan dengan `PRISM_UJI_PERFORMA=1` (`tests/Feature/PerformaTest.php`). Test: `tests/Feature/DatasetImporTest.php`, `tests/Unit/KonversiNilaiTest.php`.
- Verification: TEST-055…064 (TEST-059 dengan 3.000×132, catat durasi di laporan phase).

**TASK-034 — Daftar, detail, pratinjau, batalkan, terbitkan** (pratinjau baris dihapus 2026-11-09: endpoint, tampilan `PratinjauBaris`, dan test-nya; catatan realisasi di bawah bersifat historis)
- Requirement: FR-043…045, API-041, 042, 044, 045, 046 · Files: `DatasetController`, routes
- Notes: `terbitkan` memanggil `DistribusiService::turunkanRecurring()` yang di Phase 5 belum ada → buat method terbitkan di `DatasetController` dengan titik hook jelas (komentar `// Phase 6: distribusi recurring`), diisi di TASK-038.
- Realisasi: semua transisi memakai `Dataset::kunci($id, $statusBoleh)` — `FOR UPDATE NOWAIT` (sedang dikunci → 409 `SEDANG_DIPROSES`, status lain → 409 `STATUS_TIDAK_SESUAI`); impor (TASK-033) di-refactor memakai helper yang sama. Terbitkan: cek terbit lain di periode sama → 409 `PERIODE_SUDAH_TERBIT` + `dataset_id`/`judul`; balapan dua dataset berbeda tertangkap index unik → kode yang sama; respons + `distribusi_dibuat` (0 sampai TASK-038, titik hook dikomentari). Batalkan: hapus baris, `ditutup_oleh/pada`, audit `{status_sebelum, baris_dihapus}`. File sementara dihapus **setelah** transaksi commit (gagal → file tetap). Daftar: filter `status`, `periode_dari/sampai` (`Y-m`), `per_page` ≤100 (default 25), urut periode terbaru; tanpa `pemetaan`/`ringkasan_validasi`. Detail: + pelaku tiap transisi (`diunggah_oleh`, `diterbitkan_oleh`, `ditutup_oleh` = `{id,name}`) & waktunya. **Keputusan:** `ringkasan_validasi.nip_duplikat.contoh` (berisi NIP) hanya dikirim ke Admin HR; Pimpinan menerima jumlahnya saja (minimisasi data). Pratinjau: hanya `siap`/`terbit`/`ditarik`; kolom dari header `dikenal`/`kolom_baru`/`alias` (nonaktif/abaikan tidak bisa diminta → 422); audit `dataset_dilihat {halaman, per_halaman, kolom[]}` tanpa nilai. `jumlah_distribusi_aktif`/`distribusi_ringkas` & tarik (API-047) di TASK-039. Factory `siap()` kini memakai bentuk ringkasan yang sama dengan hasil impor. Test: `tests/Feature/DatasetKelolaTest.php`; helper `tests/Support/KoneksiKedua.php` untuk test lock.
- Verification: TEST-065…072.

**TASK-035 — Frontend daftar & unggah dataset**
- Requirement: SCR-09, SCR-10 · Files: `services/datasetAPI.js` (multipart, `onUploadProgress`), `pages/{Dataset,DatasetUnggah}.jsx`
- Realisasi: menu "Dataset" (Admin HR & Pimpinan); route `/dataset`, `/dataset/:id` (admin_hr, pimpinan), `/dataset/unggah` (admin_hr). Daftar: filter status + rentang periode (`type=month`), paginasi, tombol "Lanjutkan" untuk draft/siap. Unggah: periode default bulan berjalan (jam lokal), judul terisi otomatis "Data Pegawai {Bulan Tahun}" sampai diubah; cek ringan di browser (.xlsx, ≤ 20 MB) sebelum mengirim; progres unggah % lalu "Membaca header…"; `beforeunload` selama proses; error berkode (HEADER_DUPLIKAT, MELEBIHI_BATAS, HEADER_KOSONG) menampilkan pesan utama + daftar `errors.file`; sukses → detail dengan `peringatan` (FILE_PERNAH_DIUNGGAH + tautan). `StatusBadge` mendapat status dataset; `utils/format` mendapat `formatPeriode`, `formatUkuran`, `formatAngka`. Kolom "distribusi aktif" di daftar menyusul TASK-040. Dikerjakan & di-commit bersama TASK-036 (berbagi route, terjemahan, dan file test `src/__tests__/Dataset.test.jsx`).
- Verification: manual unggah file dummy; error header duplikat tampil.

**TASK-036 — Frontend detail dataset**
- Requirement: SCR-11 · Files: `pages/DatasetDetail.jsx` (boleh dipecah ke `components/dataset/{PemetaanKolom,RingkasanValidasi,PratinjauBaris}.jsx` bila > ~300 baris)
- Realisasi: `pages/DatasetDetail.jsx` + `components/dataset/{PemetaanKolom,RingkasanValidasi,PratinjauBaris}.jsx`. Pemetaan: per header baru radio kolom baru (nama default = header, klasifikasi default sensitif, tipe) / nama baru dari kolom lama (select hanya kolom aktif yang belum ada di file & belum dipilih header lain) / abaikan; "Konfirmasi & Impor" nonaktif sampai lengkap; kolom hilang sebagai AlertBox warning; kolom dikenal dalam `<details>`. Ringkasan: kartu angka + daftar temuan (contoh NIP hanya bila dikirim server = Admin HR). Pratinjau (Admin HR): **dimuat hanya saat tombol ditekan** karena setiap halaman diaudit; pilih kolom via `ChecklistPicker`, maks 15. Aksi: Terbitkan (siap) & Batalkan (draft/siap) dengan ConfirmDialog; 409 `PERIODE_SUDAH_TERBIT` menampilkan tautan ke dataset terbit; putus koneksi saat impor → pesan "Muat ulang halaman" (EC-05). Pimpinan: tanpa aksi, tanpa pratinjau, pemetaan hanya dibaca. **Menyusul TASK-040:** bagian Distribusi, aksi Tarik, dan jumlah divisi penerima di konfirmasi Terbitkan.
- Verification: manual J-03 lengkap dengan kolom baru, alias, abaikan.

### Phase 6

**TASK-037 — Tabel & model pemberian akses & distribusi**
- Requirement: 12.3, BR-041, BR-042, BR-049 · Files: migration `create_pemberian_akses_and_distribusi_tables`, `Models/{PemberianAkses,Distribusi}` (scope `aktifEfektif()`, accessor `status_efektif`), factories
- Realisasi: migration `2026_11_04_074846_create_pemberian_akses_and_distribusi_tables`. CHECK: mode, status (keduanya), `(mode='sekali') = (dataset_id IS NOT NULL)` (BR-041), pencabutan lengkap `(status='dicabut') = (dicabut_oleh, dicabut_pada, alasan_cabut terisi)` (BR-047), `berlaku_sampai > tersedia_pada`; partial unique `pemberian_akses_recurring_aktif_unik` (BR-042) & `distribusi_aktif_unik` (BR-049); unique `(pemberian_akses_id, dataset_id)` (BR-045). Model `PemberianAkses` (relasi divisi, paketKolom, dataset, pemberi, pencabut, distribusi) & `Distribusi` (accessor `status_efektif`: aktif yang `berlaku_sampai` sudah lewat = `kedaluwarsa`; scope `aktifEfektif()` & `berstatusEfektif($status)` untuk filter API-053). Status & data pencabutan sengaja tidak fillable. `Dataset::distribusi()`. Factory: `PemberianAkses` (`sekali($dataset)`, `dicabut()`), `Distribusi` (`lewatWaktu()`, `kedaluwarsa()`, `dicabut()`; divisi/paket mengikuti pemberiannya; masa berlaku dari `config('prism.masa_berlaku_hari')`). Migration diuji pada salinan database dev. Test: `tests/Feature/Models/PemberianAksesDistribusiTest.php`.
- Verification: migrate fresh; unit test `status_efektif`.

**TASK-038 — DistribusiService**
- Requirement: FR-044 (lengkap), FR-046, FR-050, FR-052, FR-053, BR-043…050 · Files: `Services/DistribusiService.php`, `DatasetController@terbitkan` (isi hook)
- Notes: method `beriAkses(array $data, User $admin)`, `turunkanRecurring(Dataset $d)`, `cabut(PemberianAkses $p, string $alasan, User $admin)`, `tarikDataset(Dataset $d, string $alasan, User $admin)`, `hitungBerlakuSampai(Carbon $mulai)`; semua dalam transaksi; insert distribusi memakai `insertOrIgnore` untuk BR-049 saat terbit.
- Realisasi: `Services/DistribusiService.php`. `beriAkses()` mengembalikan pemberian beserta relasi `distribusi` yang dibuat; konflik dicek sebelum insert (`AKSES_SUDAH_ADA` 409 + `divisi_bermasalah[{id,nama,alasan: recurring_aktif|distribusi_aktif}]`), balapan dua request tertangkap index unik → kode yang sama. Recurring memakai dataset terbit dengan `diterbitkan_pada` terbaru. **Distribusi berstatus `aktif` yang masa berlakunya sudah lewat ditandai `kedaluwarsa` lebih dulu** (sebelum membuat distribusi baru / mencabut) agar tidak menghalangi lewat index BR-049 walau scheduler belum jalan. `turunkanRecurring()` memakai `insertOrIgnore` (dilewati → `Log::info`), audit `distribusi_dibuat` per distribusi. `cabut()`: lock baris pemberian, selain `aktif` → 409 `STATUS_TIDAK_SESUAI`; audit `{alasan, distribusi_dicabut}`. `tarikDataset()`: `Dataset::kunci(['terbit'])`, distribusi aktif → dicabut, pemberian sekali aktif → `selesai`, audit `{alasan, distribusi_dicabut, pemberian_sekali_selesai}`. `DatasetController@terbitkan` kini memanggil `turunkanRecurring()` di transaksi yang sama (gagal → dataset tetap `siap`, EC-15). Validasi isian (divisi & kolom aktif, dataset terbit, alasan 10–500) ada di Form Request TASK-039. Test: `tests/Feature/Services/DistribusiServiceTest.php`, tambahan di `DatasetKelolaTest.php`.
- Verification: TEST-076, TEST-083, TEST-085, TEST-086, TEST-070 (ulang dengan distribusi).

**TASK-039 — API pemberian akses, distribusi, tarik**
- Requirement: API-047, API-050…053 · Files: `PemberianAksesController`, `DistribusiController`, `DatasetController@tarik`, Requests, Resources, routes
- Realisasi: `PemberianAksesController` (index: filter divisi/mode/status, paginasi 25, `distribusi_aktif` = distribusi berlaku terlama yang masih efektif; store → `{dibuat:[{id,divisi_id,distribusi}]}`; cabut), `DistribusiController` (index: filter dataset/divisi/`status_efektif`), `DatasetController@tarik`. Form Request: `BeriAksesRequest` (paket & divisi aktif, `dataset_id` wajib+terbit untuk sekali & dilarang untuk recurring, maks 200 divisi; pesan khusus untuk paket/divisi tidak aktif & dataset belum terbit) dan `AlasanRequest` (dipangkas, 10–500; dipakai cabut & tarik). Resource `PemberianAksesResource`, `DistribusiResource` (`jumlah_unduhan`=0 & `unduhan_terakhir_pada`=null sampai tabel `pernyataan_unduhan` ada di Phase 7). Dataset: daftar + `jumlah_distribusi_aktif`, respons detail (show/impor/terbitkan/batalkan/tarik, helper `muatDetail()`) + `distribusi_ringkas{aktif,kedaluwarsa,dicabut}` berdasarkan status efektif. Relasi `distribusiAktif` sengaja tidak memakai `ofMany()` karena PostgreSQL tidak punya `MAX(uuid)`. Bagian "unduh 410" pada TEST-073 diverifikasi di Phase 7 (endpoint unduh). Test: `tests/Feature/PemberianAksesControllerTest.php`.
- Verification: TEST-073…084, TEST-045.

**TASK-040 — Frontend pemberian akses**
- Requirement: SCR-12, SCR-13, SCR-11 bagian distribusi/tarik · Files: `services/pemberianAksesAPI.js`, `pages/{PemberianAkses,PemberianAksesForm}.jsx`, `DatasetDetail.jsx`
- Realisasi: menu "Pemberian Akses" (Admin HR & Pimpinan); route `/pemberian-akses` (admin_hr, pimpinan) & `/pemberian-akses/baru` (admin_hr). Daftar: tab Pemberian Akses (filter divisi/mode/status, default status `aktif`; kolom distribusi aktif "bisa diunduh sampai…"; Cabut dengan alasan) dan tab Distribusi (komponen `DistribusiTabel`, filter divisi & status efektif). Form: checklist field per kategori (SCR-13), mode recurring/sekali dengan penjelasan, dataset terbit (bila sekali; dikosongkan saat kembali ke recurring), `ChecklistPicker` divisi aktif, catatan; 409 `AKSES_SUDAH_ADA` menyebut tiap divisi bermasalah. `ConfirmDialog` mendapat `requireReason` (textarea 10–500, dikirim terpangkas, kosong setiap dibuka). Detail dataset: konfirmasi Terbitkan menyebut jumlah divisi penerima (**backend tambahan:** `jumlah_penerima_recurring` pada detail dataset `siap`, dihitung dengan aturan yang sama dengan `turunkanRecurring()`), pesan sukses menyebut `distribusi_dibuat`, aksi Tarik (alasan wajib), bagian Distribusi (terbit/ditarik). Daftar dataset: kolom distribusi aktif. Test: `src/__tests__/PemberianAkses.test.jsx` + tambahan di `Dataset`, `ConfirmDialog`.
- Verification: manual J-02, J-06, J-07.

### Phase 7

**TASK-041 — Tabel & model pernyataan + seed v1**
- Requirement: FR-062, 12.3, BR-056, BR-057 · Files: migration `create_pernyataan_tables` (+ trigger `pernyataan_unduhan`), `Models/{PernyataanTemplate,PernyataanUnduhan}`, `PernyataanTemplateSeeder` (Lampiran C)
- Realisasi: migration `2026_11_05_022702_create_pernyataan_tables`. `pernyataan_template`: partial unique `pernyataan_template_satu_aktif`, `versi` unik ≥1, `created_at` saja; trigger `prism_template_hanya_nonaktifkan()` menolak semua UPDATE kecuali `is_active` true→false (pengaktifan ulang ditolak), DELETE & TRUNCATE ditolak (`prism_tolak_ubah`). `pernyataan_unduhan`: struktur v1.1 (lihat catatan di 12.3), CHECK `setuju`, bahasa `id/en`, tujuan 20–500 karakter (`char_length`, disimpan setelah dipangkas), trigger append-only UPDATE/DELETE/TRUNCATE. Model `PernyataanTemplate` (`aktif()`, `isi($bahasa)`, update hanya untuk menonaktifkan, tanpa delete) & `PernyataanUnduhan` (tanpa update/delete). `PernyataanTemplateSeeder`: teks Lampiran C apa adanya (diverifikasi identik), hanya dibuat bila belum ada template sama sekali; dipanggil `DatabaseSeeder`; jalankan sendiri `php artisan db:seed --class=PernyataanTemplateSeeder`. Migration & seeder diuji pada salinan database dev. Test: `tests/Feature/Models/PernyataanTest.php`.
- Verification: TEST-099, TEST-113 (bagian pernyataan).

**TASK-042 — API template pernyataan**
- Requirement: API-061, API-064, API-065 · Files: `PernyataanController`, Request, routes
- Notes: buat versi baru: `lockForUpdate` template aktif → nonaktifkan → insert `versi = max+1`.
- Realisasi: `PernyataanController` — `aktif()` (semua peran yang sudah ganti password; tanpa template aktif → 404 `PERNYATAAN_BELUM_ADA`), `index()` (Admin HR & Pimpinan; terbaru dulu; `jumlah_dipakai` = jumlah bukti unduhan; `dibuat_oleh` null untuk versi seed), `store()` (Admin HR; isi dipangkas, 100–5000 karakter kedua bahasa; transaksi: `lockForUpdate` versi aktif → nonaktifkan → insert `max(versi)+1` aktif; audit `pernyataan_template_dibuat {versi}`). Resource `PernyataanTemplateResource`; relasi `PernyataanTemplate::unduhan()`. Tidak ada route PUT/PATCH/DELETE (dijaga test TEST-101). Test: `tests/Feature/PernyataanControllerTest.php`.
- Verification: TEST-100, TEST-101.

**TASK-043 — API Data Saya**
- Requirement: FR-060, API-060, API-060b · Files: `DataSayaController`, `DistribusiResource`
- Realisasi: `DataSayaController` (route grup `role:pic_divisi`; Pimpinan tetap 403 sampai OQ-11). `index`: scope `divisi_id` dari user login (tidak pernah dari parameter), default hanya distribusi aktif efektif; `riwayat=1` = semua distribusi dengan `tersedia_pada` 90 hari terakhir, yang berlaku tetap di atas. `show`: 403 `BUKAN_DIVISI_ANDA` untuk distribusi divisi lain; + `kolom[{kode,nama,klasifikasi}]`, `kolom_tidak_tersedia[{kode,nama}]` (kolom aktif paket yang tidak ada di file), `jumlah_baris`. Perhitungan kolom BR-054 di `Services/KolomDistribusi::untuk()` (kolom aktif paket ∩ header `dikenal`/`kolom_baru`/`alias`, urut Master Kolom) — dipakai juga oleh ekspor (TASK-044). Resource `DataSayaResource`; relasi `Distribusi::unduhan()`. API-053 kini mengisi `jumlah_unduhan` & `unduhan_terakhir_pada` dari bukti unduhan. Test: `tests/Feature/DataSayaControllerTest.php`.
- Verification: TEST-087…089.

**TASK-044 — EksporDistribusiService**
- Requirement: BR-054, BR-055, FR-064 (opsional) · Files: `Services/EksporDistribusiService.php`, `tests/Unit/EksporTest.php`
- Notes: tentukan kolom (kolom aktif paket ∩ dataset); `DatasetBaris::where(...)->orderBy('nomor_baris')->lazy(500)`; tulis via kelas export Laravel Excel `FromQuery` + `WithHeadings` + `WithMapping` + `WithCustomValueBinder` (binder selalu `DataType::TYPE_STRING`), disimpan dengan `Excel::store()`; simpan ke `storage/app/private/ekspor/{uuid}.xlsx`; kembalikan path + hash + jumlah; nama file `PRISM_<periode>_<slug-divisi>_<YYYYMMDDTHHmm WIB>.xlsx`.
- Realisasi: `Services/EksporDistribusiService::ekspor()` → `{path, nama_file, hash_file, jumlah_baris, kolom[{kode,nama}]}`; kolom dari `KolomDistribusi` (TASK-043), kosong → 409 `PAKET_KOLOM_TIDAK_VALID` (BR-052 #6). `Exports/DistribusiExport` (Laravel Excel `FromQuery` + `WithHeadings` + `WithMapping` + `WithCustomValueBinder`; semua sel `TYPE_STRING`, null tetap kosong). **Proyeksi memakai `LATERAL jsonb_to_record(data) AS x("kode" text, …)`**, bukan `data->>'kode'` per kolom: JSONB per baris (±3 KB) disimpan terkompresi (TOAST) dan setiap `->>` membongkarnya ulang — 3.000×132 turun dari 16 s menjadi 1 s; kode divalidasi `^[a-z0-9_]+$` sebelum masuk SQL. File ditulis lewat `Writer` dengan folder sementara khusus `excel-temp/ekspor-{id}` yang selalu dihapus (Laravel Excel tidak menghapus file sementaranya bila penulisan gagal), lalu dipindah ke `storage/app/private/ekspor/{uuid}.xlsx`. Nama file `PRISM_<YYYY-MM>_<DIVISI-TANPA-KATA-DIVISI>_<YYYYMMDDTHHmm WIB>.xlsx`. **Ukuran kinerja (kasus terberat 3.000×132, semua kolom): 7,3 s, tambahan memori ±238 MB** (≤ 15 s NFR-P04; memori di bawah 512 MB NFR-P03, tetapi di atas default PHP 128 MB → endpoint unduh menaikkan `memory_limit` seperlunya, TASK-045). Diukur di `tests/Feature/PerformaTest.php` (`PRISM_UJI_PERFORMA=1`). Test: `tests/Feature/Services/EksporDistribusiServiceTest.php` (PRD menyebut `tests/Unit/EksporTest.php`; butuh database, jadi di Feature).
- Verification: TEST-090, TEST-096, TEST-097 (via service).

**TASK-045 — API unduh**
- Requirement: FR-061, API-062, BR-052, BR-053, BR-059 · Files: `DataSayaController@unduh`, `UnduhRequest`, limiter `unduh`
- Notes: urutan: validasi → cek BR-052 (audit `unduh_ditolak` bila 403/410) → ekspor → transaksi bukti + audit → `response()->download($path, $nama, headers)->deleteFileAfterSend()`; `Cache-Control: no-store`.
- Realisasi: `DataSayaController@unduh` (grup `role:pic_divisi`, limiter `unduh` = `config('prism.rate_limit_unduh_per_menit')`/menit per user). `UnduhRequest`: tujuan dipangkas & spasi berlebih dirapikan, 20–500 karakter, minimal 3 kata berbeda yang mengandung huruf dan ≥ 4 huruf berbeda (menolak "aaaa…"); `setuju` accepted; bahasa `id/en`. Urutan: validasi → BR-052 (divisi lain → 403 `BUKAN_DIVISI_ANDA`; status efektif bukan aktif / dataset bukan terbit → 410 `DISTRIBUSI_TIDAK_AKTIF`; keduanya dicatat `unduh_ditolak {alasan}` di luar transaksi; paket tanpa kolom aktif yang ada di dataset → 409 `PAKET_KOLOM_TIDAK_VALID`) → template bukan versi aktif → 409 `PERNYATAAN_BERUBAH` → `memory_limit` dinaikkan ke 512M bila lebih kecil → ekspor (TASK-044) → transaksi bukti (`peran_pengunduh = pic_divisi`, snapshot nama divisi, versi, kolom, hash, IP, user agent ≤500) + audit `data_diunduh` (tanpa tujuan & nilai data) → `download()` dengan `X-Pernyataan-Id`, `Cache-Control: no-store`, `deleteFileAfterSend`. Gagal mencatat bukti → file ekspor dihapus. Satu-satunya route keluar data adalah `POST api/data-saya/{distribusi}/unduh` (TEST-098). Test: `tests/Feature/UnduhTest.php`.
- Verification: TEST-090…098, TEST-046, TEST-120.

**TASK-046 — API riwayat unduhan**
- Requirement: FR-063, API-063, API-063b · Files: `UnduhanController`, Resource
- Realisasi: `UnduhanController` (semua peran yang sudah ganti password). Cakupan: PIC selalu `divisi_id` miliknya — parameter `divisi_id` dari PIC diabaikan; Admin HR & Pimpinan semua. Filter `dari`/`sampai` (`Y-m-d`, hari kalender WIB dikonversi ke UTC; `sampai ≥ dari`), `divisi_id`, `user_id`, `dataset_id`, paginasi 25. Item + `peran_pengunduh`, `jumlah_kolom` (`jsonb_array_length`, tanpa memuat isi kolom). Detail: + `kolom_diunduh`, `nama_file`, `hash_file`, `user_agent`, `pernyataan_teks` = teks versi & bahasa yang disetujui; bukti divisi lain → 403 `BUKAN_DIVISI_ANDA`. Tidak ada route ubah/hapus. Resource `UnduhanResource` (divisi = snapshot `divisi_nama`). TEST-098 diperketat: hanya mencari jalur yang mengirim file (`/unduh`, `/ekspor`, `storage`…), bukan riwayat. Test: `tests/Feature/UnduhanControllerTest.php`.
- Verification: TEST-102, TEST-103.

**TASK-047 — Frontend Data Saya + modal pernyataan**
- Requirement: SCR-14, SCR-15 · Files: `services/{dataSayaAPI,pernyataanAPI}.js` (unduh `responseType:'blob'`, ambil nama dari `Content-Disposition`), `pages/DataSaya.jsx`, `components/PernyataanModal.jsx`, `utils/format.js` (`sisaWaktu`), `src/__tests__/PernyataanModal.test.jsx`
- Notes: textarea tanpa nilai awal & `autocomplete="off"`; tombol disabled sampai valid; reset setelah sukses; 409 → muat ulang teks.
- Realisasi: menu "Data Saya" (khusus PIC), route `/data-saya` (`RoleGuard pic_divisi`). Halaman memuat `GET /data-saya?riwayat=1`: kartu data yang bisa diunduh (dataset, periode, paket, jumlah kolom, tersedia/berlaku sampai, jumlah unduhan divisi, badge sisa waktu — kuning bila < 24 jam) lalu daftar riwayat 90 hari dengan `StatusBadge` tanpa tombol unduh. `PernyataanModal` memuat teks versi aktif (sesuai bahasa UI) dan detail distribusi bersamaan: kolom + `KlasifikasiBadge`, jumlah baris, info kolom paket yang tidak ada di file; textarea tujuan tanpa nilai awal, `autocomplete="off"`, penghitung 0/500; tombol "Setuju & Unduh" aktif hanya bila tujuan memenuhi aturan server (20–500, ≥ 3 kata berbeda berhuruf, ≥ 4 huruf berbeda) **dan** dicentang; isian dikosongkan setelah sukses. 409 `PERNYATAAN_BERUBAH` → teks versi baru dimuat & centang dilepas; 410 → modal ditutup, alasan tampil, daftar dimuat ulang. **Temuan saat test:** dengan `responseType:'blob'` body error server juga Blob sehingga `message`/`code` tidak terbaca — `dataSayaAPI.unduh` kini mengubah Blob JSON menjadi objek sebelum melempar error. Test: `src/__tests__/DataSaya.test.jsx` (halaman + modal), `src/__tests__/dataSayaAPI.test.js`.
- Verification: test komponen (tombol disabled/enabled, reset, 409); manual J-04.

**TASK-048 — Frontend riwayat unduhan & template pernyataan**
- Requirement: SCR-16, SCR-19 · Files: `services/unduhanAPI.js`, `pages/{RiwayatUnduhan,Pernyataan}.jsx`
- Realisasi: menu "Riwayat Unduhan" (semua peran, route `/riwayat-unduhan`) dan "Pernyataan" (Admin HR & Pimpinan, route `/pernyataan`). Riwayat: filter tanggal dari/sampai (`type=date`, WIB), divisi & dataset hanya untuk Admin HR/Pimpinan (PIC dibatasi server); filter awal bisa dari query string (`divisi_id`, `dataset_id`, `user_id`, `dari`, `sampai`); tabel waktu, pengguna, divisi (snapshot), dataset + paket, jumlah kolom, tujuan; detail: tujuan, file + SHA-256, IP & user agent, teks pernyataan versi & bahasa yang disetujui, daftar kolom. Pernyataan: daftar versi (aktif/nonaktif, pembuat atau "Sistem", jumlah dipakai) + panel teks ID/EN; Admin HR "Buat Versi Baru" → form dua textarea yang diisi dari versi aktif (min 100 karakter) → konfirmasi "Versi n akan menggantikan versi aktif untuk unduhan berikutnya." Dikerjakan & di-commit bersama TASK-047 (berbagi route, menu, terjemahan). Test: `src/__tests__/{RiwayatUnduhan,Pernyataan}.test.jsx`.
- Verification: manual: PIC hanya melihat divisinya; Admin membuat v2.

**TASK-049 — (Could) Penanda pada file unduhan**
- Requirement: FR-064 · Files: `EksporDistribusiService`
- Realisasi: file unduhan kini dua sheet lewat `Exports/UnduhanExport` (`WithMultipleSheets` + `WithProperties`): **Data** (`DistribusiExport`, isi sama dengan TASK-044) dan **Keterangan** (`KeteranganSheet`: diunduh oleh nama (email), divisi, waktu WIB, tujuan, versi pernyataan, id bukti, kalimat larangan; semua sel teks sehingga tujuan berawalan "=" tidak menjadi formula). Properti dokumen: Title "PRISM <periode> — bukti <id>", Subject, Keywords "PRISM, <id>", Creator PRISM. Header/footer cetak sheet Data: nama pengunduh & waktu / id bukti & nomor halaman ("&" di nama di-escape "&&"). Teks mengikuti bahasa pernyataan yang disetujui (`lang/{id,en}/ekspor.php`). Karena file dibuat sebelum bukti (EC-16), **id & waktu bukti ditetapkan lebih dulu** (`PenandaUnduhan`, `newUniqueId()`) lalu dipakai saat menyimpan `pernyataan_unduhan` (`created_at` = waktu di file). Ekspor 3.000×132 diukur ulang 2026-11-05: 14,8 s dengan penanda vs 13,5 s tanpa penanda pada pengukuran yang sama (mesin lebih lambat dari pengukuran TASK-044 7,3 s) — dekat batas NFR-P04 15 s, diukur ulang di TASK-062. Test: `tests/Feature/Services/EksporDistribusiServiceTest.php`, `tests/Feature/UnduhTest.php` (AC-064-1).
- Verification: TEST-104.

### Phase 8

**TASK-050 — Command kedaluwarsa & jadwal**
- Requirement: FR-070, BR-058 · Files: `Console/Commands/KedaluwarsakanAkses.php`, `routes/console.php` (`Schedule::command(...)->hourly()->withoutOverlapping()`)
- Realisasi: `prism:kedaluwarsakan-akses` memanggil `DistribusiService::kedaluwarsakan()` lalu `selesaikanPemberianSekali()`, mencatat jumlahnya ke log aplikasi. `kedaluwarsakan()` memproses per batch 500 (`FOR UPDATE SKIP LOCKED`, baris yang dikunci transaksi lain diproses pada putaran berikutnya), satu audit `distribusi_kedaluwarsa` per distribusi lewat `AuditLog::recordSystem` (metadata divisi_id, divisi, dataset_id, berlaku_sampai), idempoten. **Metode yang sama kini dipakai jalur cabut/tarik/terbit** yang sebelumnya menandai distribusi lewat waktu sebagai kedaluwarsa tanpa audit — setiap transisi aktif → kedaluwarsa kini tercatat sebagai aktor system walau terjadi di dalam request Admin (AC-005-3). Pemberian `sekali` & `aktif` yang punya distribusi dan tidak satu pun aktif → `selesai` + audit `akses_selesai` (system); recurring tidak pernah selesai. Jadwal di `routes/console.php` `hourly()->withoutOverlapping()` (command contoh `inspire` dihapus). Test: `tests/Feature/Console/Commands/KedaluwarsakanAksesTest.php`.
- Verification: TEST-105…108.

**TASK-051 — Command pembersih file sementara**
- Requirement: FR-070, A-25 · Files: `Console/Commands/BersihkanUnggahan.php` (unggahan > 24 jam milik `draft`, ekspor > 1 jam), jadwal `daily()`
- Realisasi: `prism:bersihkan-unggahan` (jadwal `daily()->withoutOverlapping()`): (1) `unggahan/` milik dataset `draft` yang berumur > 24 jam (waktu ubah file) → file dihapus & `path_file_sementara` dikosongkan, dataset tetap draft (impor → 409 `FILE_SEMENTARA_HILANG`); baris dataset dikunci `FOR UPDATE SKIP LOCKED` sehingga dataset yang sedang diimpor dilewati; (2) file `unggahan/` tanpa dataset (proses terhenti sebelum dataset tersimpan) > 24 jam; (3) `ekspor/` > 1 jam dan folder/file kerja Laravel Excel (`excel-temp/impor-*`, `ekspor-*`) > 1 jam — normalnya sudah dihapus, tetapi tertinggal bila proses PHP mati di tengah jalan. File dataset `siap` tidak disentuh (dihapus saat terbit/batal, A-25). Jumlah per jenis dicatat di log aplikasi. Test memakai `Storage::fake` + `touch()` waktu ubah file (bukan `travelTo`, karena umur file dibaca dari filesystem). Test: `tests/Feature/Console/Commands/BersihkanUnggahanTest.php` (termasuk TEST-108: kedua command terjadwal).
- Verification: feature test dengan `Storage::fake` + `travelTo`.

### Phase 9

**TASK-052 — API audit log**
- Requirement: FR-080, API-080 · Files: `AuditLogController`, Resource
- Realisasi: `GET /api/audit-log` (admin_hr, pimpinan): filter `dari`/`sampai` (`Y-m-d`, hari kalender WIB; default 7 hari terakhir termasuk hari ini; hanya `dari` → sampai hari ini; rentang > 366 hari → 422 `errors.sampai`), `action[]`, `user_id`, `object_type`, `object_id`; urut `created_at`, `id` menurun; paginasi 50 (maks 100). Item sesuai API-080 lewat `AuditLogResource` (`user` null untuk aktor sistem/login gagal). Tambahan **`GET /api/audit-log/pilihan`** untuk isi dropdown filter: aksi & tipe objek yang pernah tercatat dan daftar pengguna (Pimpinan tidak punya akses ke `GET /api/users`). Melihat audit log tidak dicatat. Tidak ada route ubah/hapus (TEST-111). FR-081 (trigger append-only) sudah selesai di TASK-006/TASK-041 (TEST-112, TEST-113). Test: `tests/Feature/AuditLogControllerTest.php`.
- Verification: TEST-109…111.

**TASK-053 — Frontend audit log**
- Requirement: SCR-17 · Files: `services/auditLogAPI.js`, `pages/AuditLog.jsx` (label aksi via i18n `audit.<action>`)
- Realisasi: menu "Audit Log" & route `/audit-log` (Admin HR & Pimpinan). Filter: tanggal dari/sampai (kosong = 7 hari terakhir, maks 366 hari — pesan 422 server tampil), aksi multi-pilih (`ChecklistPicker` dengan pencarian di dalam dropdown `<details>`), pengguna, jenis objek; isi dropdown dari `GET /api/audit-log/pilihan`. Tabel 50/halaman: waktu (klik → detail), pengguna ("Sistem" untuk `metadata.aktor = system`, email untuk login gagal), aksi (label `audit.aksi.<action>`, fallback kode), objek (label `audit.objek.<Type>` + snapshot nama divisi/kolom/paket dari metadata, BR-006), IP. Detail: kode aksi, objek + id, IP, metadata JSON terformat. Tanpa tombol ubah/hapus/ekspor. Test `src/__tests__/AuditLog.test.jsx` juga memindai `backend/app` untuk semua `AuditLog::record*()` dan memastikan setiap aksi punya label id & en.
- Verification: manual filter & detail.

### Phase 10

**TASK-054 — API rekap**
- Requirement: FR-090, API-090…092 · Files: `RekapController` (query agregat `GROUP BY`, tanpa N+1)
- Realisasi: `RekapController` (admin_hr, pimpinan; PIC 403). **Ringkasan** (API-090): dataset terbit terbaru (`diterbitkan_pada` terakhir) + hitungan distribusinya dalam satu query `count(*) filter (...)` — `total`, `aktif` (status efektif), `sudah_unduh` (punya ≥ 1 bukti unduhan), `belum_unduh`; `unduhan_30_hari` (semua dataset); `pengguna_aktif`. Tanpa dataset terbit → `dataset_terbaru: null`, angka 0. **Per divisi** (API-091): satu baris per distribusi dataset terpilih (default terbit terbaru; `dataset_id` tak dikenal → 422), urut nama divisi, paginasi 25; `withCount`/`withMax` + subquery pengunduh terakhir, pengguna dimuat sekali. Nama divisi = nama saat data dibagikan (`Divisi::namaPada(tersedia_pada)`, BR-006) — `namaPada` kini memakai riwayat yang sudah di-eager-load sehingga jumlah query tetap walau baris bertambah (diuji). **Per individu** (API-092): `GROUP BY user_id, divisi_id, divisi_nama` (snapshot saat unduh, jadi divisi yang berganti nama di tengah rentang tampil sebagai dua baris), rentang default 30 hari kalender WIB termasuk hari ini, filter `divisi_id`, urut jumlah unduhan menurun. Test: `tests/Feature/RekapControllerTest.php`.
- Verification: TEST-114…116.

**TASK-055 — Frontend rekap, beranda, ErrorBoundary**
- Requirement: FR-090, FR-091, SCR-03, SCR-18, SCR-20 · Files: `services/rekapAPI.js`, `pages/{Rekap,Beranda}.jsx` (ganti `Dashboard.jsx` → rename `Beranda.jsx`), `components/ErrorBoundary.jsx`
- Realisasi: **Beranda** (`pages/Beranda.jsx`, menggantikan `Dashboard.jsx`; menu "Dashboard" → "Beranda"/"Home"): Admin HR — kartu dataset terakhir (judul, periode, status, ke detail) atau ajakan mengunggah, pintasan Unggah Dataset & Beri Akses, jumlah kolom `klasifikasi_ditinjau=false` + tautan `/kolom?perlu_ditinjau=1` (halaman Master Kolom kini membaca parameter itu); Pimpinan — kartu ringkasan API-090 + tautan Rekap & Riwayat Unduhan; PIC — "n data siap diunduh" (`GET /data-saya`), daftar yang berakhir < 48 jam, tombol Data Saya. **Rekap** (`/rekap`, menu "Rekap" Admin HR & Pimpinan): kartu ringkasan (komponen `RingkasanRekap` dipakai bersama Beranda), tab Per Divisi (pilih dataset terbit, default terbaru; divisi → `/riwayat-unduhan?divisi_id=…&dataset_id=…`; "Belum mengunduh" disorot) dan Per Individu (tanggal kosong = 30 hari; nama → `/riwayat-unduhan?user_id=…`), paginasi; tanpa dataset terbit → "Belum ada dataset terbit.". **ErrorBoundary** membungkus `<Outlet>` di MainLayout dengan `key` = path (pindah halaman memulihkan tampilan) dan menampilkan `ErrorPage code="500"` tanpa detail galat. Test: `src/__tests__/{Beranda,Rekap,ErrorBoundary}.test.jsx`.
- Verification: TEST-117; manual J-08.

### Phase 11

**TASK-056 — Image backend**
- Requirement: FR-110, 27.1 · Files: `backend/Dockerfile`, `backend/.dockerignore`, `deploy/php/php.ini`, `deploy/php/entrypoint.sh`
- Notes (temuan 2026-11-04, file contoh mentor): `php.ini` wajib `display_errors=Off` (peringatan PHP yang tercetak sebelum JSON membuat browser tidak bisa membaca respons) serta `upload_max_filesize`/`post_max_size` ≥ 25M dan folder temp unggahan (`upload_tmp_dir`/`sys_temp_dir`) di disk dengan ruang cukup. Default PHP lokal (Herd: `upload_max_filesize=2M`, `post_max_size=8M`) menolak file bulanan ±2–3 MB; untuk dev lokal ubah lewat Herd → PHP settings. Pesan per penyebab gagal unggah PHP sudah ada (`UnggahDatasetRequest::pesanGagalUnggah`).
- Verification: `docker build` sukses; `docker run … php -v` ≥ 8.5.12; image tanpa dev dependency.
- Realisasi (2026-11-06): `backend/Dockerfile` multi-stage dengan **konteks build = root repo** (perlu `backend/` & `deploy/php/`), sehingga file ignore memakai format BuildKit `backend/Dockerfile.dockerignore` (bukan `backend/.dockerignore`): `base` = `php:8.5.12-fpm-trixie` (`ARG PHP_VERSION`) + `pdo_pgsql zip gd intl` (OPcache bawaan PHP 8.5) + `libfcgi-bin` (cgi-fcgi untuk healthcheck) → `vendor` = `composer install --no-dev` + autoload `--classmap-authoritative` → `runtime` user `www-data`, folder `storage` dibuat di image agar volume mewarisi pemiliknya. `deploy/php/php.ini` (nilai 27.1 + `display_errors=Off`, `upload_tmp_dir=/tmp`, `opcache.validate_timestamps=0`), `deploy/php/www.conf` (**`clear_env = no`** — tanpa ini env dari compose tidak terlihat worker; `catch_workers_output`; `pm.max_children=10` untuk asumsi RAM 4 GB), `deploy/php/entrypoint.sh` (`config:cache` & `route:cache` saat start, migration tidak otomatis). `.gitattributes` memaksa LF untuk skrip/Dockerfile/compose (checkout Windows `autocrlf=true`). Hasil: PHP 8.5.12, tanpa Pest/Pint/Boost/Faker, tanpa `.env`/`tests`; ukuran 852 MB (366 MB dari layer ekstensi + toolchain bawaan image Debian — peluang optimasi, bukan persyaratan). Catatan: `prism:dummy-excel` butuh Faker (dev) sehingga tidak tersedia di image produksi — memang hanya alat pengembang.

**TASK-057 — Image nginx + konfigurasi**
- Requirement: FR-110, 18.2, 27.3 · Files: `frontend/Dockerfile`, `frontend/.dockerignore`, `deploy/nginx/prism.conf`, `deploy/nginx/maintenance.html`
- Verification: TEST-123, TEST-124, TEST-133 di staging.
- Realisasi (2026-11-06, diuji di Docker Desktop): `frontend/Dockerfile` (`node:22-alpine` `npm ci && npm run build` → `nginx:1.28-alpine`, konteks root repo, `frontend/Dockerfile.dockerignore`). Konfigurasi berupa **template** `deploy/nginx/prism.conf.template` (envsubst bawaan image, `NGINX_ENVSUBST_FILTER=PRISM_` sehingga `$host` dkk. aman) agar redirect HTTP→HTTPS bisa membawa port non-standar (`PRISM_HTTPS_REDIRECT_PORT`, kosong di produksi). Isi sesuai 27.3 & 18.2: `/healthz` di port 80, redirect 301, TLS 1.2/1.3, header keamanan hanya di level `server` (location memakai `expires`, bukan `add_header`, agar header tidak hilang), `try_files` → `index.html` (`no-cache`), `/assets/` cache 1 tahun, FastCGI `app:9000` lewat `resolver 127.0.0.11` (Nginx tetap hidup saat app mati → `maintenance.html` untuk 502/503/504), `/up` hanya jaringan privat, access log tanpa query string + `rid=$request_id` (diteruskan sebagai `X-Request-Id`). `deploy/buat-sertifikat-uji.sh` membuat sertifikat self-signed (`deploy/certs/`, di-gitignore). Hasil uji: TEST-123 301 → `https://localhost:8443/…` (query ikut), TEST-124 `/data-saya` → index.html 200, TEST-133 keenam header ada di halaman & API, `Server: nginx` tanpa versi.

**TASK-058 — Compose, healthcheck, proxy trust**
- Requirement: FR-110, FR-112, NFR-R03 · Files: `docker-compose.yml`, `docker-compose.dev.yml`, `deploy/.env.production.example`, `AppServiceProvider` (listener `DiagnosingHealth`), `bootstrap/app.php` (`trustProxies`)
- Verification: TEST-125, TEST-129; `docker compose ps` semua healthy.
- Realisasi (2026-11-06, diuji di Docker Desktop): `docker-compose.yml` (nginx, app, scheduler, `postgres:18-alpine` — **PostgreSQL 18, bukan 17**, sama dengan versi yang dipakai pengembangan & seluruh test; volume `/var/lib/postgresql` sesuai image 18), port Nginx dapat diatur (`PRISM_HTTP_PORT`/`PRISM_HTTPS_PORT`), DB tanpa port host, `DB_*` app diambil dari `.env` compose (password tidak ditulis dua kali), logging `json-file` 10m×5, healthcheck sesuai 27.2 (nginx memakai `127.0.0.1` karena `localhost` di Alpine = IPv6). `docker-compose.dev.yml` untuk laptop (port 8080/8443 karena 80 dipakai Herd). Contoh env: `deploy/.env.compose.example` → `.env` dan `deploy/.env.production.example` → `backend.env` (keduanya di-gitignore). Backend: listener `DiagnosingHealth` (`select 1`), middleware `TerapkanRequestId` (`X-Request-Id` dari Nginx → konteks log, format divalidasi), `trustProxies` hanya bila `TRUSTED_PROXIES` diisi (FastCGI sudah meneruskan IP klien asli), log ringkasan scheduler naik ke `notice` (NFR-O04) dan **keluaran command terjadwal diteruskan ke `/proc/1/fd/2`** (tanpa ini Laravel membuangnya ke `/dev/null` sehingga log scheduler hilang di container). **Temuan saat uji:** request API tanpa `Accept: application/json` dari tamu menghasilkan 500 (Laravel mencari route `login`) → `redirectGuestsTo(fn () => null)`, selalu 401 JSON. Hasil uji: semua container healthy; migrate + seed di image produksi; uji asap HTTPS login → ganti password → unggah (3,4 s) → impor 3.000×132 (21,0 s) → terbit → beri akses → PIC unduh 18 kolom (1,5 s); cookie sesi `secure; httponly; samesite=lax`, Max-Age 1800; TEST-125 sesi tetap setelah `restart app`; app dihentikan → halaman pemeliharaan 502 & SPA tetap tersaji; TEST-129 DB dihentikan → `/up` 500, app unhealthy, pulih setelah DB hidup; `request_id` tercatat di log error. Catatan Docker Desktop: request dari host tercatat dengan IP gateway bridge (mis. 172.21.0.1) sehingga `/up` terbuka dari host & IP audit = gateway — di server Linux IP klien asli dipertahankan (langkah verifikasi di docs/DEPLOYMENT.md).

**TASK-059 — Backup & restore**
- Requirement: FR-111 · Files: `deploy/backup.sh`, `deploy/restore.sh`
- Verification: TEST-126…128.
- Realisasi (2026-11-06, diuji dari Git Bash ke stack Docker Desktop dengan kunci GPG uji sementara): `deploy/backup.sh` membaca `.env` compose, `umask 077`, `pg_dump -Fc | gpg --encrypt` ke `*.dump.gpg.part` lalu `mv` (trap `ERR` menghapus file setengah jadi), `logger` bila ada; retensi harian `PRISM_BACKUP_HARI_HARIAN` (14) & bulanan tanggal 1 `PRISM_BACKUP_HARI_BULANAN` (366). `deploy/restore.sh <file> <db_uji>` (buat DB uji bila belum ada) atau `--utama --ya` (menghentikan app & scheduler selama restore); dekripsi dialirkan ke `pg_restore --clean --if-exists --no-owner`, lalu mencetak jumlah baris tabel bukti. Hasil: TEST-126 file berheader PGP, `pg_restore` tanpa dekripsi gagal; AC-111-2 jumlah `audit_logs`/`pernyataan_unduhan`/`dataset_baris`/`users` sama (101/1/3000/2) dan trigger append-only ikut ter-restore; TEST-128 DB dimatikan saat backup → exit 1, tanpa file sisa; retensi menghapus harian > 14 hari & bulanan > 366 hari, mempertahankan bulanan 20 hari; restore utama → app kembali melayani. Permission 600 berlaku di Linux (NTFS laptop mengabaikan `chmod`). Skrip `.sh` ditandai executable di git.

**TASK-060 — Dokumentasi deployment & fresh deploy**
- Requirement: FR-110, DoD · Files: `docs/DEPLOYMENT.md` (prasyarat, install, update/deploy, backup/restore, prosedur darurat EC-38, checklist UAT MAN-01…MAN-11 = J-01…J-11)
- Verification: TEST-122 oleh orang selain penulis (atau VM bersih).
- Realisasi (2026-11-06): `docs/DEPLOYMENT.md` — §1 tabel **asumsi server S-01…S-15** (Ubuntu 24.04, 2 vCPU/4 GB, satu host, `/opt/prism`, host & sertifikat belum ditetapkan, tanpa proxy di depan Nginx, backup 01:00 WIB + kunci privat GPG di luar server, salinan backup di luar server **belum diputuskan IT**, versi image) masing-masing dengan cara mengubahnya; instalasi baru, sertifikat (IT / Let's Encrypt webroot — compose kini me-mount `deploy/certbot-webroot` / self-signed), pembaruan dengan `PRISM_IMAGE_TAG` & cara kembali, backup/restore & kunci GPG, operasional + prosedur darurat EC-38 (`prism:reset-admin` di container), tabel verifikasi pasca-deploy (dengan hasil Docker Desktop sebagai pembanding), uji di laptop, pemecahan masalah. Checklist UAT MAN-01…MAN-11 = `docs/UAT.md`. TEST-122 versi lokal: stack dihapus (`down -v`) lalu dipasang ulang dari nol mengikuti §9 — 89 kode divisi terisi, 4 service healthy, admin pertama login dengan `must_change_password`. TEST-122 oleh orang lain di server sungguhan masih menunggu server.

### Phase 12

**TASK-061 — Security review**
- Requirement: Bagian 18, NFR-PR04 · Files: `tests/Feature/OtorisasiRouteTest.php` (TEST-134 dataset: route × peran), perbaikan temuan
- Notes: cek cookie flags di browser, header (TEST-133), `composer audit` & `npm audit --omit=dev` (TEST-135), grep `Log::` & `AuditLog::record` untuk data sensitif, `APP_DEBUG=false`. Disk `local` `'serve'` sudah dimatikan (commit "chore: matikan serve disk local"; dijaga test di `tests/Feature/ApiOnlyTest.php`) sehingga `unggahan/` & `ekspor/` tidak punya jalur web — cukup pastikan tetap `false`.
- Done when: tanpa temuan high/critical terbuka.
- Realisasi (2026-11-05, lingkungan lokal):
  - **TEST-134** `tests/Feature/OtorisasiRouteTest.php`: matriks eksplisit 50 route × guest + 3 peran (test gagal bila ada route baru yang belum masuk matriks); peran tak berhak → 403 (guest 401) memakai id yang tidak ada; peran berhak tidak pernah 401/403/500.
  - **Temuan & perbaikan (medium):** model binding berjalan sebelum `role:` sehingga peran tak berhak mendapat 404 vs 403 dan bisa menebak id yang ada (mis. `users/{user}` berurutan) — melanggar Bagian 11 #4. `bootstrap/app.php` kini memprioritaskan `EnsureActiveUser`, `EnsurePasswordChanged`, `EnsureRole` sebelum `SubstituteBindings` (41 kasus TEST-134 gagal tanpa perbaikan ini).
  - **TEST-135:** `composer audit` menemukan 7 advisory baru (2026-11-04) di symfony/http-foundation, http-kernel, routing, yaml 8.1.9 → patch 8.1.11 (commit terpisah `chore: update symfony …`); setelahnya bersih. `npm audit --omit=dev`: 0 kerentanan.
  - Log & audit (BR-061, NFR-PR04): `Log::` hanya jumlah/ID; metadata audit tanpa nilai data pegawai, NIP, password, atau tujuan unduhan (ringkasan impor hanya jumlah). Tidak ada `$request->all()`; SQL mentah hanya ekspresi tetap atau kode kolom yang divalidasi `^[a-z0-9_]+$`; tidak ada `dangerouslySetInnerHTML`; frontend hanya menyimpan bahasa di `localStorage`.
  - Sesi: regenerate saat login & ganti password, sesi dihapus saat akun dinonaktifkan/di-reset; cookie `HttpOnly` & `SameSite=Lax` (default config). CORS default (tanpa credentials lintas origin). Disk `local` tanpa `serve` (ApiOnlyTest).
  - **Ditunda bersama Phase 11:** TEST-133 (header keamanan Nginx), cookie `Secure`/`SESSION_ENCRYPT`/`SESSION_LIFETIME=30`/`APP_DEBUG=false` di `.env` production, TrustProxies.
  - Tidak ada temuan high/critical yang terbuka.

**TASK-062 — Performance test & tuning**
- Requirement: NFR-P01…P05 · Notes: file dummy 3.000×132; ukur impor/unduh di staging (TEST-131, TEST-132); tuning `pm.max_children` php-fpm (default 10–20), `memory_limit`.
- Done when: target NFR tercapai atau deviasi tercatat dengan keputusan.
- Realisasi (2026-11-05, laptop pengembang, PostgreSQL 18 lokal; `PRISM_UJI_PERFORMA=1 php artisan test tests/Feature/PerformaTest.php`):
  | NFR | Skenario | Hasil | Batas |
  |---|---|---|---|
  | P02 | unggah + baca header 3.000×132 | 1,9 s | 15 s |
  | P03 | impor 3.000×132 | 15,2 s, +49 MB | 60 s, 512 MB |
  | P04 | unduh 3.000×132 lewat endpoint (pemeriksaan + ekspor + bukti) | 7,5 s, +238 MB (query proyeksi 0,8 s) | 15 s |
  | P04 | unduh 3.000×18 | 1,2 s, +54 MB | 5 s |
  | P01 | 18 endpoint baca, volume ± 1 tahun (89 divisi, 200 user, 12 dataset, ±1.070 distribusi, 2.880 bukti, 100.000 audit, 3.000 baris pratinjau) | p95 terburuk 84 ms (`/api/audit-log`) | 500 ms |
  | P07 | JS awal (gzip) | 141 KB | 300 KB |
  - **Tuning:** `GET /api/audit-log/pilihan` memakai `DISTINCT` yang memindai seluruh audit log (p95 266 ms pada 100.000 baris, tumbuh linear) → diganti CTE rekursif *loose index scan* lewat index `(action, created_at)` & `(object_type, object_id)` yang sudah ada: 8 ms, tidak bergantung jumlah baris.
  - Waktu bervariasi menurut beban mesin: unduh 132 kolom tercatat 7,3–14,8 s pada beberapa pengukuran hari ini (tetap ≤ 15 s); bila server produksi lebih lambat, opsi berikutnya adalah penulis XLSX streaming (dependensi baru, perlu keputusan).
  - **TEST-132 (2026-11-06, stack Docker Desktop, php-fpm 10 worker):** 10 unduhan bersamaan (paket 18 kolom, 3.000 baris) → 10/10 HTTP 200, total 2,3 s (0,75–2,1 s per unduhan), 10 bukti tercatat, tanpa file sisa di `ekspor/` & `excel-temp/`. Uji 30 pengguna aktif bersamaan tetap di server sungguhan.
  - **Semula ditunda bersama Phase 11:** NFR-P05 / TEST-132 (30 user & 10 unduhan bersamaan) — `php artisan serve` di Windows hanya satu proses, sehingga konkurensi baru bermakna di server php-fpm; tuning `pm.max_children` juga di sana. `memory_limit` 128 MB cukup untuk semua endpoint kecuali unduh (dinaikkan ke 512M di endpoint itu saja, TASK-045).

**TASK-063 — Aksesibilitas, cross-browser, UAT, bersih-bersih**
- Requirement: NFR-A01/A02, NFR-C01, 21 · Notes: TEST-136, TEST-137; UAT J-01…J-11 dengan Admin HR; hapus aset skeleton backend yang tidak dipakai (`resources/js`, `resources/css`, `backend/vite.config.js`, `backend/package.json`) bila tidak dibutuhkan Boost.
- Done when: UAT ditandatangani pembimbing lapangan / Admin HR.
- Realisasi bagian teknis (2026-11-05):
  - **NFR-A01 otomatis:** `axe-core` (dev) di `src/__tests__/aksesibilitas.test.jsx` — aturan WCAG 2.1 A/AA pada Login, Ganti Password, layout utama + Data Saya + modal unduh, Unggah Dataset, Audit Log (+ detail), Rekap: 0 pelanggaran (kontras warna tidak dapat dihitung di jsdom → diverifikasi pada token warna).
  - **Perbaikan:** (1) `Modal` kini mengembalikan fokus ke tombol pemicu saat ditutup **atau dilepas dari DOM** — sebelumnya fokus hilang ke `<body>` karena halaman merender `{x && <Modal open />}` sehingga `<dialog>` tidak pernah "ditutup" (Bagian 15.6); (2) semua `<th>` diberi `scope="col"` (GenericTable, PemetaanKolom, PratinjauBaris).
  - **NFR-C01:** build Vite memakai target bawaan *baseline widely available* & Tailwind 4 (Chrome 111+, Edge 111+, Firefox 128+, Safari 16.4+) — mencakup dua versi mayor terakhir keempat browser; tidak ada API JS di luar baseline (dicek: `structuredClone`, `Object.groupBy`, `toSorted`, `findLast`, `randomUUID` tidak dipakai).
  - **Bersih-bersih:** aset skeleton backend (`resources/js`, `resources/css`, `vite.config.js`, `package.json`, `package-lock.json`) dan skrip `composer setup`/`composer dev` dihapus — tidak dipakai Boost maupun route mana pun (backend hanya API); `php artisan dev` tidak lagi menjalankan `npm run dev`.
  - `npm audit` (termasuk dev): 4 advisory *moderate* `minimatch` di rantai ESLint (dev saja, perbaikan = turun ke ESLint 9) — diterima; produksi 0 (TEST-135).
  - **Manual:** TEST-136 (keyboard), TEST-137 (4 browser), dan UAT J-01…J-11 → `docs/UAT.md` untuk dijalankan bersama pembimbing lapangan. J-12 menunggu OQ-11.

### Task tambahan v1.1 (tertunda keputusan)

**TASK-064 — Unduh data oleh Pimpinan** · ⛔ Blocked: OQ-11
- Phase: 7 (setelah TASK-045) · Requirement: FR-065, A-04 (v1.1)
- Description: menerapkan aturan final FR-065 + opsi kolom hasil OQ-11.
- Notes: sebelum mulai, PRD diperbarui ke v1.2 (model data `pernyataan_unduhan` nullable + `peran_pengunduh`, endpoint, screen). Bila TASK-041 dikerjakan sebelum OQ-11 terjawab, kolom nullable & `peran_pengunduh` **tetap** dibuat di migration `create_pernyataan_tables` (aman untuk kedua opsi) agar tidak perlu migration perubahan.
- Verification: TEST-140…143.
- Done when: AC-065-1…4 lulus.

**TASK-065 — Isi kode divisi** · Siap (kode disetujui 2026-10-30, OQ-12 ditutup) — dikerjakan sesuai urutan nomor task
- Phase: setelah TASK-063/064 sesuai urutan · Requirement: kolom `divisi.kode` (BR-003)
- Description: mengisi `kode` 89 divisi sesuai tabel Lampiran A.1 yang sudah disetujui.
- Notes: kode ikut dibuat bersama divisi oleh `DivisiSeeder` (idempoten; divisi yang sudah ada, dikenali dari nama atau kodenya, tidak diubah); tidak memakai migration data. Dicatat satu baris audit `divisi_diseed` dengan `metadata.aktor = system` dan `metadata.jumlah`.
- Verification: setelah seed, 89 divisi punya kode unik; seeder dijalankan 2× tanpa perubahan kedua.
- Done when: semua kode di DB = Lampiran A.1.
- Realisasi: `database/seeders/DivisiSeeder.php` (konstanta `DIVISI` nama → kode). Test: `tests/Feature/Seeders/DivisiSeederTest.php`.

---

## 31. REQUIREMENT TRACEABILITY

Status: **Done** = sudah ada & sesuai; **Partial** = sebagian ada; **Todo** = belum.

| Requirement | Implementation Task | Test | Status |
|---|---|---|---|
| FR-001 Login | (ada) + TASK-005, TASK-008, TASK-017 | TEST-001…005, TEST-138 | Done |
| FR-002 Sesi/logout | (ada) + TASK-007, TASK-008 | TEST-006…008 | Done |
| FR-003 Master Divisi | (ada) + TASK-005 | TEST-010…015 | Done (test Todo) |
| FR-004 Riwayat divisi | (API ada) + TASK-010 | TEST-016, TEST-017 | Partial |
| FR-005 Pencatatan audit | (ada) + TASK-006 | TEST-018…020 | Partial |
| FR-010 Kelola user | TASK-015, TASK-016, TASK-019 | TEST-021…027 | Done |
| FR-011 Reset password | TASK-017, TASK-019 | TEST-028…030 | Done |
| FR-012 Ganti password | TASK-017, TASK-020 | TEST-031…034, TEST-138 | Done |
| FR-020 Master Kolom | TASK-021, TASK-023, TASK-024 | TEST-035…038 | Done |
| FR-021 Alias | TASK-021, TASK-023 | TEST-039, TEST-040 | Done |
| FR-022 Klasifikasi & seed | TASK-022 | TEST-041, TEST-042 | Done |
| FR-030 Paket Kolom | TASK-025 | TEST-043…047 | Done |
| FR-040 Unggah | TASK-028…032, TASK-035 | TEST-048…054 | Todo |
| FR-041 Pemetaan | TASK-033, TASK-036 | TEST-055…058 | Todo |
| FR-042 Impor | TASK-033 | TEST-059…064, TEST-131 | Todo |
| FR-043 Daftar/detail | TASK-034, TASK-036 | TEST-065…067 | Todo |
| FR-044 Terbitkan | TASK-034, TASK-038 | TEST-068…070 | Todo |
| FR-045 Batalkan | TASK-034 | TEST-071, TEST-072 | Todo |
| FR-046 Tarik | TASK-038, TASK-039, TASK-040 | TEST-073, TEST-074 | Todo |
| FR-050 Beri akses | TASK-037…040 | TEST-075…080 | Todo |
| FR-051 Daftar akses/distribusi | TASK-039, TASK-040 | TEST-081, TEST-082 | Todo |
| FR-052 Cabut | TASK-038…040 | TEST-083, TEST-084 | Todo |
| FR-053 Turunkan recurring | TASK-038 | TEST-085, TEST-086 | Todo |
| FR-060 Data Saya | TASK-043, TASK-047 | TEST-087…089 | Done |
| FR-061 Unduh + pernyataan | TASK-044, TASK-045, TASK-047 | TEST-090…098, TEST-132 | Done |
| FR-062 Template berversi | TASK-041, TASK-042, TASK-048 | TEST-099…101 | Done |
| FR-063 Riwayat unduhan | TASK-046, TASK-048 | TEST-102, TEST-103 | Done |
| FR-064 Penanda file (Could) | TASK-049 | TEST-104 | Done |
| FR-065 Unduh oleh Pimpinan (v1.1) | TASK-064 | TEST-140…143 | Blocked (OQ-11) |
| FR-070 Kedaluwarsa | TASK-050, TASK-051 | TEST-105…108 | Done |
| FR-080 Audit viewer | TASK-052, TASK-053 | TEST-109…111 | Done |
| FR-081 Append-only DB | TASK-006, TASK-041 | TEST-112, TEST-113 | Done |
| FR-090 Rekap (Should) | TASK-054, TASK-055 | TEST-114…116 | Done |
| FR-091 Beranda (Should) | TASK-055 | TEST-117 | Done |
| FR-100 i18n | TASK-012…014 | TEST-118…121 | Todo |
| FR-110 Deployment | TASK-056…058, TASK-060 | TEST-122…125 | Done di Docker Desktop; verifikasi server (DEPLOYMENT §8) menunggu server |
| FR-111 Backup | TASK-059, TASK-060 | TEST-126…128 | Done di Docker Desktop; cron & kunci GPG di server menunggu server |
| FR-112 Health/log | TASK-007, TASK-058 | TEST-129, TEST-130 | Done |
| Bagian 11 Otorisasi | semua task API + TASK-061 | TEST-134 | Todo |
| NFR Performance | TASK-033, TASK-045, TASK-062 | TEST-131, TEST-132 | Todo |
| NFR Security | TASK-057, TASK-061 | TEST-133, TEST-135 | Todo |
| NFR A11y/Compat | TASK-063 | TEST-136, TEST-137 | In Progress (otomatis selesai; manual di docs/UAT.md) |
| EC-38 Reset admin darurat | TASK-018 | TEST-139 | Done |
| Kode divisi (BR-003, Lampiran A.1) | TASK-065 | DivisiSeederTest | Done |

Progres task per 2026-11-02: **Phase 0–3 selesai — TASK-001…TASK-024 Done; Phase 4 selesai — TASK-025 Done; Phase 5 selesai — TASK-028…TASK-036 Done; Phase 6 selesai — TASK-037…TASK-040 Done; Phase 7 selesai — TASK-041…TASK-049 Done** (TASK-064 Blocked OQ-11)**; Phase 8 selesai — TASK-050…TASK-051 Done**; **Phase 9 selesai — TASK-052…TASK-053 Done**; **Phase 10 selesai — TASK-054…TASK-055 Done**; **Phase 11 — TASK-056…TASK-060 Done di Docker Desktop** (verifikasi di server menunggu OQ-02/OQ-03); Phase 12: TASK-061, TASK-062, TASK-065 Done, TASK-063 bagian teknis Done (UAT menunggu) (satu commit per task, pesan `TASK-xxx: …`; lihat `git log`). FR-001, FR-002, FR-010, FR-011, FR-012, FR-020, FR-021, FR-022 Done; FR-004, FR-005 bagian Phase 0 selesai (sisa FR-005 = trigger `pernyataan_unduhan` di Phase 7).

---

## 32. DEFINITION OF DONE

Project (v1) dianggap selesai bila:

**Umum**
- [ ] Semua requirement **Must** berstatus Done di Bagian 31; Should (FR-046, FR-090, FR-091, UI FR-062) Done atau ditunda dengan persetujuan pemilik project tertulis di PRD.
- [ ] Seluruh acceptance criteria lulus (test otomatis untuk yang bertipe API/Component/Unit; manual tercatat untuk Manual/Perf).
- [ ] `php artisan test` hijau di PostgreSQL; `npm run test`, `npm run lint`, `npm run build` hijau; `vendor/bin/pint --test` bersih.
- [ ] Tidak ada temuan security high/critical terbuka (TASK-061); `composer audit` & `npm audit --omit=dev` tanpa high/critical.
- [ ] `php artisan migrate:fresh --seed` sukses pada DB kosong; migration produksi sukses pada DB yang berisi data Phase pra-0.
- [ ] ⏸ *Ditunda (v1.1, belum ada server):* fresh deployment sukses mengikuti `docs/DEPLOYMENT.md` (TEST-122). Pengganti sementara: aplikasi berjalan lokal dari README.
- [ ] README root menjelaskan setup dev & test; seluruh env terdokumentasi di `.env.example` & `deploy/.env.production.example`.
- [ ] Error handling sesuai Bagian 23 (tidak ada stack trace ke user; ErrorBoundary aktif).
- [ ] ⏸ *Ditunda (v1.1, belum ada server):* backup terenkripsi berjalan terjadwal dan restore teruji (TEST-127).

**Spesifik PRISM**
- [ ] Tidak ada jalur untuk memperoleh data pegawai selain unduhan PIC/Pimpinan dengan pernyataan + tujuan (TEST-098, TEST-134, TEST-140).
- [ ] File unduhan hanya memuat kolom paket yang aktif dan ada di dataset (TEST-090, TEST-097); sel formula tidak tereksekusi (TEST-096).
- [ ] Setiap unduhan memiliki tepat satu baris `pernyataan_unduhan` yang menunjuk versi template & teks yang benar (TEST-095, TEST-120).
- [ ] Kedaluwarsa 7 hari ditegakkan meskipun scheduler mati (TEST-093).
- [ ] `audit_logs` & `pernyataan_unduhan` menolak UPDATE/DELETE di level DB (TEST-112, TEST-113).
- [ ] Divisi, user, kolom, paket, dataset terbit tidak dapat dihapus melalui API (route sweep).
- [ ] Unggah file dummy 3.000 × 132 → impor ≤ 60 detik; unduh ≤ 15 detik di lingkungan referensi (TEST-131).
- [ ] UI tersedia lengkap dalam Bahasa Indonesia & English (TEST-121).
- [ ] Tidak ada file Excel asli/data pegawai nyata di repository, issue, atau materi desainer (`git log --all -- '*.xlsx'` kosong).
- [x] Teks pernyataan v1 telah ditetapkan pihak berwenang — mentor, 2026-10-30 (OQ-01, Lampiran C).
- [ ] OQ-11 (kolom Pimpinan) terjawab dan FR-065 Done.

---

## 33. RISKS

| ID | Risk | Probability | Impact | Mitigation |
|---|---|---|---|---|
| R-01 | `maatwebsite/excel` belum mendukung Laravel 13 / PHP 8.5 saat instalasi | Medium | High | Verifikasi di TASK-028 sebelum Phase 5 lain; fallback PhpSpreadsheet langsung (dependency inti yang sama), keputusan dicatat di Bagian 20. **Tertutup (TASK-028):** maatwebsite/excel 4.0.6 mendukung Laravel 13 & PHP ≥ 8.3; fallback tidak diperlukan. |
| R-02 | Impor 3.000 × 132 melebihi memori/waktu | Medium | Medium | `setReadDataOnly`, chunk 500, insert batch, `memory_limit 512M`; ukur di TASK-033 lebih awal; fallback: queue `database` + status `mengimpor` (Future). |
| R-03 | Struktur kolom berubah drastis tiap bulan → banyak keputusan manual | Medium | Low | Alias permanen; setiap keputusan berlaku untuk bulan berikutnya; pencocokan ternormalisasi. |
| R-04 | Masalah tipe data Excel (nol di depan NIP hilang, KTP 16 digit terbulatkan, tanggal teks) | High | Medium | Konversi BR-039 + peringatan di ringkasan validasi; panduan format sumber di SCR-10. |
| R-05 | Pernyataan menjadi "klik otomatis" | High | Medium | Tujuan diketik manual min 20 karakter/3 kata, tidak di-prefill; rekap per individu & teks tujuan dapat diaudit Pimpinan. |
| R-06 | Akun PIC dipakai bersama | Medium | High | Wajib ganti password, audit IP/user agent, bukti per individu; 2FA di Future. |
| R-07 | Data bocor setelah diunduh (di luar kendali sistem) | Medium | High | Minimisasi kolom, masa 7 hari, pernyataan, penanda file (FR-064), jejak per individu; risiko residual diterima & disampaikan ke pimpinan. |
| R-08 | Scope creep (filter baris, approval, integrasi) | Medium | Medium | Bagian 5 Non-goals; perubahan scope wajib update PRD. |
| R-09 | VPS tunggal gagal | Low | High | Backup harian terenkripsi + offsite (OQ-04), restore teruji, RTO 4 jam. |
| R-10 | Kunci privat GPG hilang → backup tak dapat dipulihkan | Low | High | Simpan kunci privat offline di 2 lokasi (prosedur di DEPLOYMENT.md); uji restore bulanan. |
| R-11 | Belum ada server (v1.1) → masalah deployment (TLS, proxy, cookie `Secure`, scheduler container) baru ketahuan belakangan | High | Medium | Phase 11 ditunda tetapi spesifikasinya dipertahankan; [REKOMENDASI] uji Docker Compose di laptop dengan sertifikat self-signed sebelum server tersedia; jangan menulis kode yang hanya jalan di `php artisan serve` (mis. path absolut Windows). |
| R-12 | ~~Teks pernyataan belum sah~~ — **tertutup v1.1**: teks ditetapkan mentor (OQ-01). Risiko residual: terjemahan English belum direview | Low | Low | Versi baru dapat dirilis tanpa ubah kode (FR-062). |
| R-13 | Klasifikasi kolom keliru | Medium | Medium | Default sensitif untuk makna tak jelas (A-24); klasifikasi informatif, Admin HR memutuskan paket. |
| R-14 | Keberlanjutan (developer tunggal/magang) | Medium | High | PRD, README, DEPLOYMENT.md, test otomatis, konvensi konsisten. |
| R-15 | Scheduler tidak berjalan | Low | Low | BR-052 menegakkan masa berlaku saat request; healthcheck scheduler. |
| R-16 | Superuser DB menonaktifkan trigger audit | Low | Medium | Akses superuser hanya admin server; port DB tidak diekspos; dokumentasi. |
| R-17 | Image `php:8.5-fpm` dengan patch ≥ 8.5.12 tidak tersedia/tertinggal | Low | Medium | Pin `ARG PHP_VERSION=8.5.12` (atau lebih baru); cek `php -v` di CI build; rebuild berkala. |
| R-18 | Repo di GitHub akun pribadi (v1.1): secret/data ter-push, atau akses repo hilang bila akun bermasalah | Low | High | Repo private + 2FA; `.gitignore` untuk `.env*` & Excel; cek `git status` sebelum push (Bagian 28 butir 4a); tidak ada data pegawai asli di repo; salinan repo juga diserahkan ke mentor/organisasi di akhir magang. |
| R-19 | Keputusan kolom Pimpinan (OQ-11) terlambat → FR-065 & Phase 7 tertahan | Medium | Medium | FR-065 dipisah dari FR-060/061 sehingga unduhan PIC tetap dapat dikerjakan; skema `pernyataan_unduhan` disiapkan aman untuk kedua opsi (TASK-064 notes). |

---

## 34. OPEN QUESTIONS

### Blocker
| ID | Pertanyaan | Memblokir | Default sementara |
|---|---|---|---|
| **OQ-11** (baru v1.1) | Kolom apa yang boleh diunduh **Pimpinan**? **Opsi A:** paket kolom yang diatur Admin HR khusus Pimpinan (perlu dirancang ulang, karena paket kini milik akses divisi dan Pimpinan bukan divisi). **Opsi B:** semua kolom aktif di dataset. | FR-065 / TASK-064 saja (unduhan PIC tidak terblokir) | Belum ada — FR-065 tidak diimplementasikan sebelum dijawab. |

### Non-blocker
| ID | Pertanyaan | Default |
|---|---|---|
| OQ-04 | Lokasi backup offsite? | Ditunda bersama Phase 11. |
| OQ-05 | Berapa lama baris dataset lama disimpan (retensi)? | Disimpan semua; tidak ada purge di v1. |
| OQ-08 | Apakah perlu batas jumlah unduhan per distribusi? | Tidak dibatasi selain rate limit (sesuai [USER]). |
| OQ-10 | Apakah contoh 18 kolom Divisi Komunikasi langsung diberikan saat seed? | Tidak; Admin HR memberikannya lewat Akses Divisi agar tercatat di audit (Lampiran B.2 hanya referensi). |

### Sudah dijawab / ditutup (v1.1, 2026-10-30)
| ID | Pertanyaan | Jawaban mentor |
|---|---|---|
| OQ-01 | Teks pernyataan kerahasiaan | Teks v1 ditetapkan mentor → Lampiran C (Bahasa Indonesia); terjemahan English disusun di PRD. |
| OQ-02 | Spesifikasi & akses VPS | Belum ada server; jalankan lokal dulu. **Phase 11 ditunda.** Pertanyaan dibuka lagi saat server tersedia. |
| OQ-03 | Domain & sertifikat TLS | Sama dengan OQ-02 — ditunda. |
| OQ-06 | Makna kolom TD, Res., ZZSKRELATED, no_it0007, ADT, tx_no, tdk_dihit | Dibiarkan; klasifikasi konservatif Lampiran B dipertahankan. |
| OQ-07 | Pimpinan melihat Master Kolom/pratinjau data? | Digantikan keputusan A-04 v1.1: Pimpinan dapat **mengunduh** seperti PIC; pratinjau baris sudah dihapus untuk semua peran; kolom → OQ-11. |
| OQ-09 | Idle session 30 menit? | Disetujui (A-18). |
| — | A-03, A-08, A-17 | Disetujui. |
| — | Hosting repository | GitHub private akun pribadi diizinkan. |
| OQ-12 | Review draf kode 89 divisi (Lampiran A.1) | Disetujui pemilik project dengan 10 perubahan (#19 NIAPEM, #26 PANBUM, #34 PPNIAGA, #49 TEKENJ, #62 KONOPS, #65 LITADV, #66 MANDIG, #78 PPKTRK, #85 REGKEB, #89 TRANSDIS). Diisi ke DB oleh TASK-065. |

---

## 35. FUTURE ENHANCEMENTS (bukan MVP)

- Integrasi otomatis dengan sistem kepegawaian/SAP (tarik terjadwal).
- Filter baris (per unit/wilayah/organisasi) di paket kolom.
- 2FA TOTP untuk Admin HR & PIC; SSO/LDAP bila tersedia di organisasi.
- Enkripsi tingkat aplikasi untuk `dataset_baris.data` (cast `encrypted:array`) + prosedur rotasi `APP_KEY`.
- Impor via queue (`database` driver) untuk file > 20.000 baris, dengan progres.
- Notifikasi in-app/email saat dataset baru tersedia atau akan kedaluwarsa.
- Ekspor audit log & rekap ke XLSX (dengan audit).
- Kebijakan retensi & purge otomatis dataset lama (OQ-05).
- Perbandingan antar-dataset (perubahan bulan ke bulan) untuk Admin HR.
- UI multi-entitas & direktorat.
- Uji end-to-end otomatis (Playwright) untuk J-03 & J-04.
- Grafik pada rekap.
- Halaman "pratinjau sebagai divisi" untuk Admin memverifikasi isi file per paket.

---

## 36. IMPLEMENTATION READINESS CHECK

| Cek | Hasil | Catatan |
|---|---|---|
| Tidak ada requirement utama yang hanya kalimat ambigu | ✅ | Semua FR punya flow, validasi, AC; angka (7 hari, 20 karakter, 20 MB, rate limit) eksplisit. |
| Semua fitur MUST memiliki acceptance criteria | ✅ | FR-001…FR-112 (Must) memiliki AC-xxx. |
| Semua business rule eksplisit | ✅ | BR-001…BR-080 (Bagian 10). |
| Semua role memiliki permission yang jelas | ✅ | Bagian 11 + SCR roles + menu 15.4. |
| Data model mendukung seluruh requirement | ✅ | Diperiksa: mode/dataset di `pemberian_akses`; snapshot divisi di `pernyataan_unduhan`; versi template; kolom berubah via JSONB + alias; FK paket di divisi sengaja tidak dipakai (konflik diselesaikan di 12.2). |
| State transition konsisten | ✅ | Dataset/pemberian/distribusi (13) cocok dengan FR-044…046, FR-052, FR-070, BR-047/048/058. |
| API sesuai UI/user journey | ✅ | Setiap SCR memakai API yang terdaftar; API-060b & API-063b ditambahkan untuk modal unduh & detail riwayat. |
| Loading/empty/error/success state didefinisikan | ✅ | 15.3 (umum + per screen), 15.7 brief desainer. |
| Edge case penting dibahas | ✅ | EC-01…EC-41. |
| Security requirement sesuai risiko | ✅ | Bagian 18; tanpa tooling enterprise. |
| Deployment sesuai constraint | ✅ | Docker Compose + Nginx + VPS Ubuntu; tanpa layanan cloud. v1.1: Phase 11 ditunda (belum ada server); spesifikasi tetap. |
| Revisi v1.1 konsisten | ✅ | A-04 diganti di 2, 6, 7, 8 (J-12), 9 (FR-060, FR-063, FR-065), 10 (BR-052), 11, 12.3, 15, 25, 30, 31, 32, 33, 34. Bagian yang bergantung OQ-11 ditandai ⏳/Blocked, tidak ada kode yang diubah. |
| Tidak ada dependency berbayar | ✅ | Semua open-source; TLS via Let's Encrypt/internal. |
| Phase berurutan sesuai dependency | ✅ | i18n dipindah ke awal (konflik dicatat di 29). |
| Setiap task dapat diverifikasi | ✅ | Setiap TASK memiliki Verification. |
| Definition of Done dapat diuji | ✅ | DoD merujuk TEST-ID. |
| Tidak ada kontradiksi antarbagian | ✅ | Konflik yang ditemukan & diselesaikan: (1) FK paket di divisi vs mode per pemberian → pakai `pemberian_akses`; (2) urutan i18n → Phase 1; (3) "link unduhan" → tidak ada URL publik; "link" = hak unduh via endpoint terautentikasi selama 7 hari; (4) sqlite di `phpunit.xml`/`.env.example` vs PostgreSQL [USER] → PostgreSQL. |

---

## 37. ADDENDUM v2 — Permintaan Data, Filter Baris + ML, Kualitas Data, dan Penguatan Keamanan (2026-12-03)

> **Status keputusan.** Bagian ini menambah fitur yang **di luar keputusan awal** (brief atasan & PRD v1.1). Pemilik project memutuskan untuk mengerjakannya (2026-12-03). **Belum disetujui atasan/pembimbing.** Bila atasan tidak menyetujui sebagian, fitur dapat dimatikan lewat konfigurasi atau menu tanpa membongkar v1 (lihat 37.9).
>
> | Keputusan v1 yang berubah | Rujukan lama | Perubahan v2 |
> |---|---|---|
> | "Tidak ada alur permintaan-persetujuan per kasus" | Brief, Bagian 5 | Ada **Permintaan Data** PIC → keputusan Admin HR (FR-120…FR-125). Unduhan tetap wajib pernyataan per unduhan. |
> | Divisi selalu menerima seluruh baris | NG-04 | **Filter baris** per akses divisi (FR-131) dan persempit sebelum unduh oleh PIC (FR-151). |
> | 1 recurring aktif per divisi; 1 distribusi aktif per dataset per divisi | BR-042, BR-049 | Tetap berlaku untuk akses langsung Admin. **Akses hasil permintaan bersifat tambahan** dan dikecualikan (BR-125). |
> | Tanpa layanan tambahan selain app/db/nginx/scheduler | Bagian 19 | Ditambah container **`ml`** (Python + scikit-learn, open-source, internal). |
> | Pratinjau isi data dihapus (v1.1.2) | NFR-PR03 | Tetap: data per orang hanya keluar lewat unduhan berpernyataan. Yang ditambahkan hanya **ringkasan agregat** tanpa data per orang (FR-153). |
>
> Tidak berubah: tiga peran (Admin HR / PIC / Pimpinan), login lokal email+password, tanpa SMTP, masa berlaku 7 hari, pernyataan wajib setiap unduhan, audit append-only.

### 37.1 Latar belakang (kasus LHKPN)

PIC meminta "data LHKPN hanya manajer atas, manajer menengah, asisten manajer, dan fungsional pengadaan", sedangkan dataset berisi seluruh pegawai. Desain v1 hanya punya dua pilihan, dan keduanya buruk: mengirim seluruh pegawai (melanggar minimisasi data) atau Admin menyaring Excel secara manual (kembali ke proses lama). v2 menambah filter baris dan alur permintaan dengan **penafsir ML** yang menerjemahkan kriteria bebas ke nilai asli di data. Admin tetap yang memutuskan.

### 37.2 Functional requirements

| ID | Requirement | Prioritas | Actor |
|---|---|---|---|
| FR-110 | **Gerbang kualitas data** di akhir impor: perbandingan dengan dataset terbit sebelumnya (jumlah baris, NIP baru/hilang, keterisian kolom), deteksi **pola data sensitif dari isi kolom** (NIK/NPWP, nomor HP, email) pada kolom berklasifikasi umum/pribadi, dan saran klasifikasi untuk header baru. Hasil hanya angka & kode kolom. | Must | Sistem |
| FR-111 | Temuan tingkat **kritis** wajib dikonfirmasi Admin HR dengan alasan sebelum terbit (409 `KUALITAS_PERLU_KONFIRMASI`). Impor ulang mengosongkan konfirmasi. | Must | Admin HR |
| FR-112 | **Pemisahan tugas** (opsional, `PRISM_PEMISAHAN_TUGAS`): pengunggah tidak boleh mengonfirmasi/menerbitkan datasetnya sendiri (403 `PEMISAHAN_TUGAS`). | Should | Admin HR |
| FR-113 | **Retensi**: `prism:retensi-data` harian memusnahkan isi baris dataset terbit/ditarik yang periodenya > `PRISM_RETENSI_BULAN` (0 = nonaktif, default), kecuali yang masih punya distribusi berlaku. Metadata, audit, dan bukti unduhan tetap. Notifikasi dibaca > 90 hari dihapus. | Should | Sistem |
| FR-120 | PIC mengajukan permintaan: `akses_baru` (kebutuhan + kriteria bebas dan/atau kolom, mode, dataset), `perpanjangan` (distribusi divisi sendiri), `perubahan_cakupan`, `pencabutan` (akses aktif divisi sendiri). Tujuan wajib (≥ 20 karakter, ≥ 3 kata). | Must | PIC |
| FR-121 | *(diganti v4, Bagian 39: FR-180)* Untuk `akses_baru`/`perubahan_cakupan`, backend memanggil layanan ML `/tafsir`. **Payload tidak memuat baris pegawai**, hanya kriteria, nama kolom, nilai unik kolom *dapat difilter*, kamus, dan contoh keputusan. Gagal/timeout → `ml_status=gagal`, permintaan tetap tercatat. | Must | Sistem |
| FR-122 | *(diubah v4, Bagian 39: + istilah kolom; tidak ada lagi tambahan otomatis)* **Kamus istilah**: sinonim (frasa → teks pengganti) dan pemetaan (frasa → kolom + nilai). Dikelola Admin, ditambah otomatis dari koreksi Admin, diseed 7 sinonim awal. | Should | Admin HR |
| FR-123 | *(dihapus v4, Bagian 39)* **Belajar dari keputusan**: setiap kandidat syarat dari ML diberi label dipakai/tidak oleh Admin (`ml_contoh`); setelah ≥ 20 contoh dengan ≥ 8 contoh di tiap kelas (diterima & ditolak), peluang regresi logistik dicampur 50:50 dengan skor heuristik — model menyesuaikan peringkat, tidak menghapus bukti kecocokan kata. | Should | Sistem |
| FR-124 | Persetujuan memakai mekanisme yang sudah ada: akses_baru/perpanjangan → pemberian akses (sekali/recurring) dengan filter & samaran; perubahan_cakupan → ubah paket; pencabutan → cabut. | Must | Admin HR |
| FR-125 | **Kotak Permintaan** Admin & Pimpinan (Pimpinan hanya baca): tafsiran ML beserta skor & kata tak terpetakan, editor syarat baris, jumlah baris hasil, pilihan kolom & samaran, Setujui/Tolak (alasan wajib)/Tafsirkan ulang. | Must | Admin HR |
| FR-130 | Master Kolom punya `dapat_difilter`. Default untuk kolom umum bertema jenjang/organisasi. Hanya kolom ini yang boleh dipakai sebagai syarat baris, ringkasan, dan nilai yang dikirim ke ML. | Must | Admin HR |
| FR-131 | Akses divisi punya **filter baris** (ATAU dari kelompok DAN; operator `sama`/`mengandung`) dan **kolom tersamar** (mis. `32************01`). Berlaku pada setiap unduhan; tercatat di bukti & sheet Keterangan. | Must | Admin HR |
| FR-140 | **Notifikasi in-app** (tanpa email): dataset tersedia, akses dicabut, dataset ditarik, permintaan baru/disetujui/ditolak, anomali unduhan. Lonceng di header, polling 60 detik. | Should | Semua |
| FR-141 | `prism:pengingat-akses` tiap jam: pengingat bila akses berakhir ≤ 48 jam dan divisi belum mengunduh, satu kali per distribusi. | Should | Sistem |
| FR-150 | *(diubah v4, Bagian 39: tanpa daftar kolom di luar kewenangan)* **Katalog Data Divisi** (PIC): kewenangan saat ini (kolom + arti + sensitivitas + samaran + cakupan baris), kesegaran data, dan kolom lain dengan alasan "di luar kewenangan". Tanpa nilai data pegawai. | Should | PIC |
| FR-151 | PIC dapat **mempersempit** kolom & baris sebelum unduh, dengan pratinjau jumlah baris dan saran nilai. Hanya kolom paket yang dapat difilter dan tidak tersamar. | Should | PIC |
| FR-152 | **Template unduh** milik PIC (kolom + filter). Kewenangan diperiksa ulang saat dipakai. | Could | PIC |
| FR-153 | **Ringkasan agregat**: jumlah pegawai per 1–2 dimensi (kolom dapat disaring), sel < `PRISM_AMBANG_SEL_KECIL` disembunyikan, tercatat di audit (`agregasi_dilihat`). | Should | PIC |
| FR-154 | *(dihapus v4, Bagian 39)* **Enkripsi file** opsional dengan password pilihan PIC (ECMA-376 Agile via `msoffcrypto-tool`). Password tidak disimpan. Gagal → 503, tanpa bukti, tanpa file. | Could | PIC |
| FR-160 | **Rantai hash audit**: setiap baris disegel sekali setelah commit (`urutan_rantai`, `hash_sebelumnya`, `hash`). Trigger hanya mengizinkan UPDATE yang mengisi kolom rantai pada baris belum disegel. `prism:verifikasi-audit` harian (exit 1 bila rusak) dan `GET /api/audit-log/integritas`. | Must | Sistem |
| FR-161 | **Penanda anomali unduhan** (tidak memblokir): ≤ 24 jam setelah reset password, tujuan disalin persis, ≥ 5 unduhan/jam, di luar jam kerja WIB. Disimpan di bukti dan dinotifikasikan ke Admin & Pimpinan. Halaman Anomali & Integritas. | Must | Sistem |
| FR-162 | **Pratinjau dampak** sebelum ubah paket: kolom ditambah/dihapus, kolom Tinggi ditambah, samaran dibuka, jumlah baris sebelum/sesudah, distribusi aktif & PIC terdampak. | Should | Admin HR |

### 37.3 Business rules

| ID | Rule |
|---|---|
| BR-110 | Temuan kualitas hanya berisi angka, persen, dan kode/nama kolom — tidak pernah nilai data pegawai. |
| BR-111 | Tingkat: kritis = perubahan jumlah baris ≥ 20%, NIP hilang ≥ 10%, keterisian turun ≥ 60 poin, pola sensitif di kolom *umum*. Peringatan = baris ≥ 10%, keterisian ≥ 30 poin, NIK/NPWP di kolom *pribadi*. Ambang dapat dikonfigurasi. |
| BR-120 | Setiap permintaan wajib tujuan bermakna. Permintaan tidak pernah dihapus; status final setelah disetujui/ditolak/dibatalkan. |
| BR-121 | ML hanya menyarankan. Yang disimpan & dijalankan saat ekspor adalah filter terstruktur keputusan Admin. ML tidak bisa mengusulkan kolom/nilai yang tidak ada di data. |
| BR-122 | PIC hanya melihat/mengajukan/membatalkan permintaan divisinya. Target perpanjangan/perubahan/pencabutan harus milik divisinya dan masih aktif. |
| BR-123 | Layanan ML mati tidak menghentikan proses: permintaan tercatat (`ml_status=gagal`), Admin menyusun syarat manual, unduhan tanpa password tetap bisa. |
| BR-124 | Keputusan selalu lengkap (pemutus + waktu, CHECK database); penolakan wajib alasan ≥ 10 karakter. |
| BR-125 | Akses hasil permintaan bersifat **tambahan**: tidak dihitung pada BR-042 & BR-049 (index unik parsial dikecualikan lewat `permintaan_data_id` / `distribusi.dari_permintaan`). Akses langsung Admin tetap dibatasi. |
| BR-130 | Filter maksimal 20 kelompok × 10 syarat × 100 nilai; hanya kolom aktif `dapat_difilter`. `sama` tidak membedakan huruf besar/kecil & spasi ujung; `mengandung` memakai LIKE dengan escape. Kode kolom dikirim sebagai parameter SQL. |
| BR-134 | Penyamaran: ≤ 4 karakter → semua bintang; lebih panjang → 2 karakter awal + bintang + 2 karakter akhir. Kolom tersamar tidak bisa dipakai menyaring/meringkas. |
| BR-151 | Filter PIC hanya untuk kolom paket yang dapat difilter & tidak tersamar; filter akses divisi selalu diterapkan (DAN). |
| BR-152 | Template tidak memberi kewenangan. Kolom template yang sudah di luar paket diabaikan. |
| BR-153 | Ringkasan agregat: kelompok < ambang ditampilkan `< ambang`. Maksimal 1.000 kelompok. |
| BR-160 | Rantai audit disegel di transaksi terpisah (advisory lock), tidak menunggu kunci baris bisnis. Urutan rantai = urutan penyegelan. |
| BR-161 | Penanda anomali tidak pernah memblokir unduhan; tujuan unduhan tidak masuk audit (BR-061), hanya di bukti. |

### 37.4 Data model (migration `2026_12_03_000001_create_prism_v2_tables`)

| Tabel | Perubahan |
|---|---|
| `master_kolom` | + `dapat_difilter` bool |
| `paket_kolom_isi` | + `samarkan` bool |
| `pemberian_akses` | + `filter_baris` jsonb, + `permintaan_data_id` FK; index recurring unik dikecualikan bila dari permintaan |
| `distribusi` | + `dari_permintaan` bool; index `distribusi_aktif_unik` dikecualikan bila dari permintaan |
| `dataset` | + `kualitas` jsonb, `kualitas_dikonfirmasi_oleh/pada`, `alasan_konfirmasi_kualitas`, `data_dimusnahkan_pada` |
| `pernyataan_unduhan` | + `filter_baris`, `kolom_disamarkan`, `terenkripsi`, `anomali` (ADD COLUMN, tetap append-only) |
| `audit_logs` | + `urutan_rantai` (unik), `hash_sebelumnya`, `hash`; trigger diganti `prism_audit_hanya_segel()` |
| `permintaan_data` (baru) | uuid, `nomor` bigserial, jenis, status, user, divisi, kebutuhan, kriteria, kolom_diminta, mode, dataset/distribusi/pemberian target, tujuan, `usulan` (hasil ML), `ml_status`, `ml_versi`, `keputusan`, alasan, pemutus, `hasil_pemberian_akses_id` |
| `kamus_sinonim` (baru) | frasa, frasa_normal, ganti **atau** (kolom + nilai), sumber manual/koreksi/awal |
| `ml_contoh` (baru) | permintaan, kolom, fitur (5 angka), label |
| `notifikasi` (baru) | user, jenis, data jsonb, tautan, kunci (dedupe), dibaca_pada |
| `template_unduh` (baru) | user, nama (unik per user), kolom, filter |

```mermaid
stateDiagram-v2
    [*] --> menunggu: PIC mengajukan (ML menafsirkan)
    menunggu --> disetujui: Admin HR setujui → pemberian/ubah/cabut
    menunggu --> ditolak: Admin HR tolak (alasan wajib)
    menunggu --> dibatalkan: PIC pemohon membatalkan
    disetujui --> [*]
    ditolak --> [*]
    dibatalkan --> [*]
```

### 37.5 API baru

| Method & path | Peran | Fungsi |
|---|---|---|
| `GET /api/notifikasi`, `POST /api/notifikasi/{id}/baca`, `POST /api/notifikasi/baca-semua` | semua | FR-140 |
| `GET /api/permintaan`, `GET /api/permintaan/{id}` | semua (PIC: divisinya) | FR-120, FR-125 |
| `POST /api/permintaan`, `POST /api/permintaan/{id}/batalkan` | PIC | FR-120 |
| `POST /api/permintaan/{id}/tafsir-ulang`, `/pratinjau`, `/setujui`, `/tolak` | Admin HR | FR-121, FR-124, FR-125 |
| `GET/POST /api/kamus`, `DELETE /api/kamus/{id}` | Admin HR | FR-122 |
| `GET /api/katalog` | PIC | FR-150 |
| `POST /api/data-saya/{d}/pratinjau`, `GET /api/data-saya/{d}/nilai/{kode}`, `POST /api/data-saya/{d}/agregasi` | PIC | FR-151, FR-153 |
| `GET/POST /api/template-unduh`, `DELETE /api/template-unduh/{id}` | PIC | FR-152 |
| `POST /api/data-saya/{d}/unduh` (+ `kolom`, `filter`, `password_file`) | PIC | FR-151, FR-154 |
| `POST /api/dataset/{d}/konfirmasi-kualitas` | Admin HR | FR-111 |
| `POST /api/pemberian-akses/pratinjau-filter`, `POST /api/pemberian-akses/{p}/kolom/pratinjau`, `GET /api/kolom/{k}/nilai` | Admin HR | FR-131, FR-162 |
| `GET /api/rekap/anomali`, `GET /api/audit-log/integritas` | Admin HR, Pimpinan | FR-160, FR-161 |

Layanan ML internal (`ml/`, port 8100, tanpa port host): `GET /health`, `POST /tafsir`, `POST /enkripsi`; header `X-Prism-Token` wajib bila `PRISM_ML_TOKEN` diisi. Seluruh route baru masuk matriks `OtorisasiRouteTest`.

### 37.6 Layar baru/berubah

Katalog Data (PIC), Permintaan Saya (PIC), Kotak Permintaan + Tinjauan (Admin; Pimpinan baca), Kamus Istilah (Admin), Anomali & Integritas (Admin, Pimpinan), lonceng notifikasi (semua), panel Pemeriksaan Kualitas di detail/tahap 3 dataset, saran klasifikasi di pemetaan kolom, "Sesuaikan isi file" + password di modal unduh, Ringkasan di Dataset Tersedia, editor syarat baris + kolom tersamar + pratinjau dampak di form Akses Divisi, centang "dapat difilter" di Master Kolom, penanda (disaring/tersamar/terenkripsi/anomali) di Riwayat Unduhan, banner perhatian di Beranda. Semua teks ID/EN.

### 37.7 Penafsir ML (ringkas)

ML klasik, bukan LLM: TF-IDF n-gram karakter (2–4) dicocokkan dengan **nilai asli** kolom dapat-difilter; skor dikalikan cakupan kata (setiap kata potongan harus terwakili di nilai); operator `mengandung` bila potongan muncul utuh di ≥ 2 nilai; pemilihan serakah tanpa tumpang tindih kata. Beda kolom dalam satu kriteria = DAN, antar-kriteria = ATAU. Pemeringkat heuristik, dicampur regresi logistik bila contoh cukup & seimbang (fitur: skor dasar, mengandung, kamus, proporsi kata, prior kolom). Model stateless: contoh dikirim setiap request (≤ 5.000), latih ulang dalam milidetik. RAM ±200 MB, tanpa GPU.

### 37.8 Pengujian

Backend: `tests/Feature/V2/*` (57 test: filter & samaran, persempit unduh, agregasi, anomali, enkripsi, template, katalog, permintaan + belajar ML + BR-125, kualitas & pemisahan tugas, rantai audit termasuk deteksi manipulasi, notifikasi, retensi, pratinjau dampak), matriks otorisasi diperluas, `tests/Feature/Integrasi/LayananMlIntegrasiTest.php` (skip kecuali `PRISM_ML_URL_INTEGRASI` diisi; kasus LHKPN end-to-end). ML: `ml/tests` (15 test pytest). Frontend: `src/__tests__/V2.test.jsx` (10) + test lama diperbarui. Uji asap stack berjalan (Laravel + Vite + ML + Chromium) tanpa error konsol.

### 37.9 Konfigurasi & cara mematikan fitur

| Ingin mematikan | Cara |
|---|---|
| Penafsir ML & enkripsi file | Kosongkan `PRISM_ML_URL` / hentikan container `ml`. Permintaan tetap jalan manual. |
| Filter/ringkasan | Hapus centang "dapat difilter" pada kolom. |
| Pemisahan tugas | `PRISM_PEMISAHAN_TUGAS=false` (default dev); contoh produksi `true`. |
| Retensi | `PRISM_RETENSI_BULAN=0` (default). |
| Permintaan Data | Sembunyikan menu (navigasi.js). Endpoint tetap terlindungi otorisasi. |

### 37.10 Risiko & open questions v2

| ID | Item | Status |
|---|---|---|
| OQ-20 (blocker rilis) | Persetujuan atasan atas perubahan scope pada tabel di awal bagian ini. | Terbuka |
| OQ-21 | Masa retensi dataset (bulan) — keputusan kebijakan data/DPO. | Terbuka; default nonaktif |
| OQ-22 | Kolom mana yang boleh "dapat difilter" (nilai uniknya terlihat PIC pemegang kolom). | Default: kolom umum jenjang/organisasi; tinjau Admin HR |
| R-20 | Akurasi tafsir awal rendah sebelum ada contoh & kamus. | Mitigasi: kamus awal, koreksi Admin menjadi kamus, Admin selalu memutuskan |
| R-21 | Image Docker `ml` belum dibangun/diuji di server (Docker Hub tidak terjangkau dari lingkungan pengembangan). | Verifikasi saat deploy: `docker compose build ml && docker compose up -d ml` lalu cek healthcheck |
| R-22 | Rantai audit tidak mendeteksi pemotongan ekor tanpa jangkar luar. | `prism:verifikasi-audit` mencatat hash terakhir ke log; simpan di luar server |


---

## 38. ADDENDUM v3 — File Excel Bulanan Berisi Banyak Sheet (2026-12-04)

> **Status keputusan.** Keputusan pemilik produk (2026-12-04), menjawab kondisi nyata: satu file bulanan berisi **10–50 sheet**, setiap sheet adalah data tersendiri yang dibagikan & dibatasi aksesnya sendiri-sendiri, nama sheet **sebagian berubah** antar-bulan, dan **hanya sebagian sheet yang punya NIP**. Pemilik juga menyetujui satu layanan tambahan (**queue worker**) dan satu dependensi baru (**OpenSpout**, MIT). **Belum disetujui atasan/pembimbing** (lihat OQ-30).
>
> | Keputusan sebelumnya yang berubah | Rujukan lama | Perubahan v3 |
> |---|---|---|
> | Hanya sheet pertama yang dibaca | BR-035 | **Semua sheet dibaca.** Setiap sheet = satu **jenis data** (tabel `lembar`) dengan kolom sendiri. |
> | Ukuran file ≤ 20 MB | BR-035 | ≤ **100 MB**, ≤ 100 sheet; batas 20.000 baris & 300 kolom berlaku **per sheet**. |
> | Isi file diperiksa saat unggah | FR-040, BR-035 | Unggah hanya membaca **baris 1 tiap sheet** (cepat). File kosong, data di kolom tanpa header, dan jumlah baris diperiksa **saat impor**. |
> | Impor dalam request HTTP | FR-042 | File ≥ `PRISM_IMPOR_LATAR_KB` (default 1 MB) diimpor **di latar** oleh queue worker; progres per sheet tampil di halaman dataset. File kecil tetap langsung. |
> | PhpSpreadsheet / Laravel Excel untuk baca & tulis | Bagian 19 | **OpenSpout** (streaming): memori tetap kecil berapa pun jumlah sheet. Laravel Excel tetap terpasang tetapi tidak dipakai jalur utama. |
> | File unduhan: sheet "Data" + "Keterangan" | BR-054, FR-064 | **Satu sheet per jenis data** yang kolomnya ada di paket divisi, lalu "Keterangan". Paket yang hanya berisi data pokok tetap menghasilkan sheet "Data" (bentuk lama). |
> | Container: nginx, app, scheduler, db (+ ml) | Bagian 27 | + **`worker`** (`queue:work`). |
>
> Tidak berubah: tiga peran, login lokal, tanpa SMTP, pernyataan setiap unduhan, masa berlaku 7 hari, audit append-only, kolom baru default sensitif & belum ditinjau, data per orang hanya keluar lewat unduhan berpernyataan.

### 38.1 Model data

| Tabel | Isi |
|---|---|
| `lembar` | Jenis data: `kode` (tetap), `nama`, `is_utama` (tepat satu: **Data Pegawai**/data pokok), `is_active`, `kolom_kunci_id` (kolom NIP jenis data itu; null = tanpa NIP), `urutan`. |
| `lembar_alias` | Nama sheet yang dikenali sebagai jenis data (unik global setelah normalisasi BR-021). Ganti nama jenis data menyimpan nama lama sebagai alias. |
| `master_kolom.lembar_id` | Setiap kolom milik satu jenis data. Kode tetap unik global; kolom jenis data lain berawalan `{kode_lembar}__` (mis. `diklat__nama_diklat`). |
| `master_kolom_alias.lembar_id` | Header dikenali **per jenis data**: "NIP" boleh ada di Data Pegawai dan di Riwayat Diklat. |
| `dataset_lembar` | Sheet di satu file: posisi, nama sheet, status pemetaan, jenis data, jumlah baris, ringkasan validasi, kolom hilang. |
| `dataset_baris.lembar_id`, `.nip` | Baris milik satu jenis data; NIP disalin saat impor untuk meneruskan syarat pegawai. |
| `dataset.impor_status/impor_galat`, `impor_progres` | Impor latar: antre/berjalan/gagal + galat; progres ditulis lewat koneksi DB terpisah (`progres`) agar terlihat selama transaksi impor berjalan. |

Migrasi memindahkan seluruh data v1/v2 ke jenis data utama "Data Pegawai" (alias "Data Pegawai", "Sheet1", "Data Pokok"); trigger kompatibilitas mengisi `lembar_id` bila penulisan lama tidak menyebutkannya.

### 38.2 Functional requirements

| ID | Requirement | Prioritas | Actor |
|---|---|---|---|
| FR-170 | Saat unggah, setiap sheet dikenali dari namanya (alias jenis data). File satu sheet selalu dianggap data pokok (perilaku lama). Sheet tanpa header di baris 1 dilewati. Status sheet: `dikenal` / `baru` / `nonaktif` / `abaikan`. | Must | Admin HR |
| FR-171 | Sheet `baru` wajib diputuskan sebelum impor: **jenis data baru** (nama bisa diubah; semua header menjadi kolom baru sensitif-belum-ditinjau), **sama dengan jenis data yang ada** (nama sheet menjadi alias; header yang belum dikenal otomatis menjadi kolom baru), atau **lewati**. 422 `PEMETAAN_LEMBAR_BELUM_LENGKAP` bila ada yang belum diputuskan. | Must | Admin HR |
| FR-172 | Header baru di sheet yang **dikenal** tetap diputuskan satu per satu (BR-038), per sheet; alias hanya ke kolom jenis data yang sama (`ALIAS_BEDA_LEMBAR`). | Must | Admin HR |
| FR-173 | Impor wajib memuat tepat satu sheet data pokok (`LEMBAR_UTAMA_TIDAK_ADA`, `LEMBAR_GANDA`). Jenis data baru mengenali kolom NIP dari header bernama sama dengan nama/alias NIP data pokok. | Must | Sistem |
| FR-174 | Impor latar: 202 + `impor.status = antre`; halaman dataset menampilkan "Sheet k dari n: nama · x baris" (polling 2 detik). Galat aturan bisnis atau galat tak terduga dicatat di `impor_galat`; dataset tetap draft dan bisa diimpor ulang. Audit atas nama Admin yang memulai. | Must | Admin HR |
| FR-175 | **Kelola Jenis Data**: ganti nama (nama lama jadi alias), tambah/hapus nama sheet lain, pilih kolom NIP, nonaktifkan (data pokok tidak bisa). Semua tercatat di audit. | Should | Admin HR |
| FR-176 | **Syarat pegawai lintas sheet**: filter baris akses divisi & pilihan PIC selalu disusun dari kolom data pokok, lalu diteruskan ke jenis data lain lewat NIP. Jenis data **tanpa NIP tidak dikirim** bila ada syarat, dan tercantum di sheet Keterangan ("Tidak disertakan"). Tanpa syarat, semua jenis data di paket dikirim. | Must | Sistem |
| FR-177 | Daftar kolom di form akses, Katalog, pernyataan unduhan, dan Sesuaikan Unduhan dikelompokkan per jenis data. | Should | Semua |

### 38.3 Hasil uji beban (lokal, PostgreSQL 16, PHP 8.5; `PRISM_UJI_PERFORMA=1`)

| Skenario | Hasil |
|---|---|
| File 40 sheet: data pokok 3.000×132 + 39 sheet × 5.000 baris × 8 kolom (198.000 baris, 8,9 MB) | Unggah + baca header **0,2 dtk** · impor **31,7 dtk**, memori +52 MB · unduh 40 sheet **8,3 dtk**, memori +8 MB |
| NFR-P02…P04 lama (3.000×132, satu sheet) | Unggah 0,2 dtk (≤ 15) · impor 4,3 dtk (≤ 60), +15 MB · unduh 132 kolom 2,3 dtk (≤ 15), +36 MB (sebelumnya ±250 MB) |

### 38.4 Risiko & open questions v3

| ID | Item | Status |
|---|---|---|
| OQ-30 (blocker rilis) | Persetujuan atasan atas perubahan scope di tabel awal bagian ini (worker & OpenSpout). | Terbuka |
| OQ-31 | Daftar resmi sheet di ekspor SAP HCM bulanan & sheet mana yang tidak ber-NIP (uji demo memakai 11 sheet fiktif). | Terbuka |
| R-30 | Worker mati → impor file besar tertahan "antre". | Healthcheck compose + pesan di halaman; `docker compose up -d worker` |
| R-31 | Sheet tanpa NIP tidak bisa dibatasi per pegawai. | FR-176: tidak dikirim bila ada syarat; Admin bisa menetapkan kolom NIP di Kelola Jenis Data |

---

## 39. ADDENDUM v4 — Tanpa ML: Pencocokan Teks, Kerahasiaan Struktur Data, dan Tampilan 3D (2026-12-07)

> **Status keputusan.** Keputusan pemilik produk (2026-12-07). **Belum disetujui atasan/pembimbing** (lihat OQ-40). Tujuannya menyederhanakan operasional (tidak ada lagi layanan Python) dan menutup kebocoran struktur data ke PIC.
>
> | Keputusan sebelumnya yang berubah | Rujukan lama | Perubahan v4 |
> |---|---|---|
> | Layanan ML internal (Python, FastAPI, scikit-learn) menafsirkan kriteria & mengenkripsi file | Bagian 37, FR-121, FR-123, FR-154 | **Dihapus.** Folder `ml/`, service compose `ml`, `PRISM_ML_*`, tabel `ml_contoh`, kolom `usulan/ml_status/ml_versi` dihapus. Pencocokan berjalan di Laravel (FR-180). |
> | Enkripsi file dengan password pilihan PIC | FR-154 | **Dihapus.** Bukti unduhan lama yang bertanda `terenkripsi` tetap disimpan & ditampilkan apa adanya. Perlindungan file tetap: pernyataan, masa berlaku, kolom tersamar, audit. |
> | Katalog menampilkan "kolom lain di luar kewenangan" | FR-150 | **Dihapus** dari tampilan **dan** API: nama, arti, dan klasifikasi kolom yang bukan hak divisi adalah rahasia perusahaan. |
> | Formulir permintaan PIC berisi daftar kolom untuk dipilih | FR-120 | PIC **menulis dengan kata-kata sendiri**: "data yang dibutuhkan" (`data_diminta`) & "kriteria pegawai" (`kriteria`). API tidak menerima kode kolom dari PIC (mencegah tebak-tebakan daftar kolom lewat pesan validasi). |
> | Kamus: sinonim & pemetaan nilai | FR-122 | + jenis **istilah kolom** (frasa → kolom, tanpa nilai), mis. "tgl lahir" → Birth date. 31 istilah awal diseed. Tidak ada lagi entri "koreksi" otomatis. |
>
> Tidak berubah: tiga peran, login lokal, tanpa SMTP, keputusan selalu di tangan Admin HR, pernyataan setiap unduhan, audit append-only.

### 39.1 Functional requirements

| ID | Requirement | Prioritas | Actor |
|---|---|---|---|
| FR-180 | **Pencocokan permintaan (fuzzy, tanpa ML)** untuk Admin HR & Pimpinan. Tiap frasa "data yang dibutuhkan" dicocokkan dengan nama, kode, alias, dan istilah kolom (maks. 3 kandidat, skor ≥ 60). Tiap kriteria dicocokkan dengan kamus istilah nilai, lalu nilai kolom *dapat difilter* di dataset acuan: frasa utuh (skor ≥ 75 dan setiap kata punya padanan) → "sama dengan"; bila tidak, per kata digabung DAN (nilai satu kata → "sama dengan", kata di dalam nilai → "mengandung" di kolom yang paling banyak memuatnya); kata yang tidak ditemukan dilaporkan. Skor = gabungan trigram (salah ketik) & kecocokan kata (singkatan "tgl" ~ "tanggal", kata dasar "manajer" ~ "manajemen"). Saran **tidak pernah** dikirim ke PIC. | Must | Sistem |
| FR-181 | Rancangan keputusan diisi dari saran terbaik: kandidat teratas tiap frasa + kolom kunci, dan kriteria yang **seluruh katanya** cocok. Kriteria yang cocok sebagian hanya tampil sebagai saran (tidak mempersempit data diam-diam). Admin menerima, mencentang/melepas kandidat, mencari kolom lain (pencarian fuzzy), dan mengubah syarat sebelum memutuskan. | Must | Admin HR |
| FR-182 | **Saran "mirip dengan…" saat unggah**: judul kolom & nama sheet yang belum dikenal dibandingkan dengan nama & alias yang ada (skor ≥ 60). Ditampilkan dengan tombol "Samakan"; tidak pernah diterapkan otomatis, karena salah petakan bisa mengirim kolom sensitif ke divisi yang tidak berhak. | Should | Admin HR |
| FR-183 | Pencarian nilai syarat & kolom di antarmuka Admin memakai algoritme yang sama dengan server (potongan kata, salah ketik, singkatan, kamus istilah), agar skor di layar konsisten dengan saran. | Should | Admin HR |
| FR-184 | **Tampilan 3D-enhanced**: permukaan berlapis (elevasi kartu, tombol timbul), panel pembuka dashboard dengan prisma kaca 3D (lambang satu data → banyak divisi), kartu angka yang miring mengikuti penunjuk, grafik balok 3D. Mode terang & gelap; gerak dimatikan bila "kurangi gerakan" aktif; di layar sentuh kartu tetap datar. | Should | Semua |

### 39.2 Data & API

| Perubahan | Isi |
|---|---|
| `permintaan_data.data_diminta` (jsonb, baru) | Frasa "data yang dibutuhkan" dari PIC. `kolom_diminta` lama dipertahankan untuk permintaan sebelum v4. |
| `kamus_sinonim` | CHECK baru: `ganti` XOR `master_kolom_id`; `nilai` hanya bila ada kolom. `master_kolom_id` tanpa `nilai` = istilah kolom. |
| `GET /api/permintaan/{id}` | Admin & Pimpinan: + `saran {kolom[], syarat[]}`, `kolom_nama`; PIC: tanpa keduanya. |
| `POST /api/permintaan` | + `data_diminta[]` (maks. 50 × 200 karakter); `kolom_diminta` tidak lagi diterima dari PIC. |
| `GET /api/katalog` | Tanpa `kolom_lain`. |
| `GET /api/kolom/{id}/nilai` | + `sinonim[]` (istilah nilai kamus) untuk pencarian. |
| `GET /api/dataset/{id}` (draft) | + `pemetaan[].saran_kolom`, `lembar[].saran_lembar`. |
| Dihapus | `POST /api/permintaan/{id}/tafsir-ulang`, `password_file` pada unduh, `enkripsi_tersedia`. |

### 39.3 Risiko & open questions v4

| ID | Item | Status |
|---|---|---|
| OQ-40 (blocker rilis) | Persetujuan atasan atas penghapusan ML & enkripsi file serta penyembunyian daftar kolom dari PIC. | Terbuka |
| R-40 | Istilah PIC yang tidak ada di kamus & tidak mirip nama kolom tidak menghasilkan saran. | Ditandai "Tidak ada kolom yang mirip"; Admin mencari manual lalu menambah istilah kolom di Kamus agar permintaan berikutnya cocok. |
| R-41 | Kecocokan kata bisa salah arah (mis. kata yang kebetulan ada di nama unit). | Hanya saran berskor, kriteria yang cocok sebagian tidak masuk otomatis, Admin memeriksa sebelum menyetujui; jumlah pegawai hasil syarat tampil langsung. |

---

## 40. ADDENDUM v5 — File Excel Apa Saja, Bukan Hanya Data Pegawai (2026-12-07)

> **Status keputusan.** Keputusan pemilik produk (2026-12-07): Admin HR akan mengunggah bukan hanya data pegawai bulanan, tetapi juga file Excel lain seperti rekap **LHKPN** bulanan. **Belum disetujui atasan/pembimbing** (lihat OQ-50).
>
> | Keputusan sebelumnya yang berubah | Rujukan lama | Perubahan v5 |
> |---|---|---|
> | Setiap file wajib memuat tepat satu sheet data pokok "Data Pegawai" | FR-173 | Data pokok **paling banyak satu**, tidak wajib. File boleh hanya berisi, mis., LHKPN. Minimal satu sheet diimpor (`TIDAK_ADA_SHEET_DIIMPOR`). |
> | File satu sheet selalu dianggap data pokok | FR-170 | Dianggap data pokok hanya bila namanya dikenal sebagai data pokok, atau ≥ 30% judul kolomnya (selain NIP) cocok dengan kolom data pokok. Nama sheet umum ("Sheet1", "Worksheet") juga diperiksa judul kolomnya. Selain itu sheet berstatus **baru** dan Admin memilih jenis datanya. |
> | Satu dataset terbit per periode | BR-034 | Satu periode boleh punya beberapa dataset terbit selama **jenis datanya tidak sama** (mis. Data Pegawai Desember & LHKPN Desember). Jenis data yang sama untuk periode yang sama → 409 `PERIODE_SUDAH_TERBIT` (sebut jenis data & dataset); diperiksa dengan kunci per periode. |
> | Terbit → semua divisi recurring menerima dataset | FR-053 | Hanya divisi yang paketnya memuat minimal satu kolom dari jenis data di file itu. Divisi yang hanya berhak atas Data Pegawai tidak menerima file LHKPN. |
> | Menu "Data Pegawai" | SCR | Menjadi **"Data Excel"**; daftar menyebut jenis data tiap file; judul unggahan awal diambil dari nama file. |
>
> Tidak berubah: tiga peran, pernyataan setiap unduhan, masa berlaku, audit append-only, kolom baru sensitif & belum ditinjau, akses per kolom.

### 40.1 Functional requirements

| ID | Requirement | Prioritas | Actor |
|---|---|---|---|
| FR-190 | `dataset.lembar_acuan_id`: jenis data yang mewakili file — data pokok bila ada, selain itu sheet pertama yang diimpor. Dipakai untuk jumlah baris dataset, pembanding gerbang kualitas (file sejenis periode sebelumnya), dan daftar dataset. | Must | Sistem |
| FR-191 | **Syarat pegawai untuk file tanpa data pokok**: NIP yang lolos syarat diambil dari dataset data pokok terbit periode yang sama, atau terakhir sebelumnya. Bila belum ada data pokok sama sekali, sheet ber-NIP tidak dikirim ke divisi yang aksesnya bersyarat (sama dengan sheet tanpa NIP, FR-176). | Must | Sistem |
| FR-192 | Pilihan nilai syarat, pratinjau jumlah pegawai, dan saran pencocokan permintaan selalu memakai **data pokok terbit terbaru** (bukan file terbaru apa pun). | Must | Sistem |
| FR-193 | Akses recurring baru langsung menerima dataset terbit terbaru **dari setiap jenis file** yang memuat jenis data kolom paketnya. | Should | Admin HR |

### 40.2 Risiko & open questions v5

| ID | Item | Status |
|---|---|---|
| OQ-50 (blocker rilis) | Persetujuan atasan atas perluasan jenis file (LHKPN dll.) dan siapa pemilik data tiap jenis file. | Terbuka |
| OQ-51 | Daftar resmi file Excel non-SAP yang akan diunggah (LHKPN, …) beserta klasifikasi kolomnya. Demo memakai rekap LHKPN fiktif. | Terbuka |
| R-50 | File LHKPN terbit sebelum Data Pegawai periode itu → pembatas pegawai memakai Data Pegawai bulan sebelumnya. | Wajar untuk data bulanan; Admin bisa menerbitkan Data Pegawai lebih dulu. |

---

## LAMPIRAN A — Daftar divisi (seed)

Sudah diimplementasikan di [backend/database/seeders/DivisiSeeder.php](../backend/database/seeders/DivisiSeeder.php): 89 divisi unik di entitas "PLN Pusat"; duplikat "DIVISI NIAGA DAN PEMASARAN" di-seed sekali. File seeder tersebut adalah sumber kebenaran daftar awal; perubahan selanjutnya melalui menu Master Divisi.

### A.1 Kode divisi (✅ disetujui 2026-10-30, OQ-12 ditutup — dibuat bersama divisi oleh `DivisiSeeder`, TASK-065)

Belum ada kode resmi PLN; kode di bawah dibuat sendiri dan **sudah disetujui** pemilik project (10 kode diubah saat review, ditandai di kolom Catatan). Diisi ke DB oleh TASK-065 sesuai urutan task (seeder idempoten, tidak menimpa kode yang sudah diisi via UI). Kolom `kode` opsional & tetap dapat diubah Admin HR lewat Master Divisi.

**Aturan penyusunan:** huruf besar A–Z dan angka saja, maks 8 karakter (batas DB 20), tanpa awalan "DIVISI", diambil dari inisial kata utama (kata sambung "DAN", "&", tanda baca diabaikan), dan diperpanjang bila bentrok dengan divisi lain. Nomor urut = urutan di `DivisiSeeder` (Lampiran A prompt).

| # | Nama divisi | Draf kode | Catatan |
|---|---|---|---|
| 1 | DIVISI AKUNTANSI | AKT | |
| 2 | DIVISI ANEKA ENERGI BARU TERBARUKAN | AEBT | |
| 3 | DIVISI ANGGARAN | ANG | |
| 4 | DIVISI CUSTOMER EXPERIENCE DAN EXCELLENCE SERVICES | CXES | CX = customer experience |
| 5 | DIVISI ENJINIRING DAN PERENCANAAN PENGADAAN | EPP | |
| 6 | DIVISI KEBIJAKAN STRATEGIS MANAJEMEN RISIKO | KSMR | |
| 7 | DIVISI KEPATUHAN | KPT | |
| 8 | DIVISI KESELAMATAN DAN KESEHATAN KERJA, KEAMANAN, DAN LINGKUNGAN | K3L | singkatan umum K3L |
| 9 | DIVISI KEUANGAN KORPORAT | KEUKOR | dibedakan dari KEU (#59) |
| 10 | DIVISI KONSTRUKSI JAWA, MADURA, BALI, MALUKU, PAPUA, DAN NUSA TENGGARA | KJMBMPN | |
| 11 | DIVISI KONSTRUKSI SUMATERA, KALIMANTAN DAN SULAWESI | KSKS | |
| 12 | DIVISI MANAJEMEN ASET DAN SISTEM MANAJEMEN TERINTEGRASI | MASMT | |
| 13 | DIVISI MANAJEMEN PORTOFOLIO | MPF | |
| 14 | DIVISI MANAJEMEN RANTAI PASOK | MRP | |
| 15 | DIVISI MANAJEMEN RISIKO FINANSIAL DAN ENABLER | MRFE | |
| 16 | DIVISI MANAJEMEN RISIKO OPERASI | MRO | |
| 17 | DIVISI MANAJEMEN RISIKO STRATEGIS, REGULASI, DAN KEBIJAKAN | MRSRK | |
| 18 | DIVISI MANAJEMEN VALUASI ASET | MVA | |
| 19 | DIVISI NIAGA DAN PEMASARAN | NIAPEM | diubah saat review (draf awal: NP) |
| 20 | DIVISI OPERASI DAN PENGENDALIAN PEMBANGKITAN IPP | OPPIPP | |
| 21 | DIVISI OPERASI DAN PENGENDALIAN PEMBANGKITAN PLN GROUP | OPPPG | |
| 22 | DIVISI OPERASI DISTRIBUSI JAWA, MADURA, DAN BALI | ODJMB | |
| 23 | DIVISI OPERASI DISTRIBUSI SULAWESI, MALUKU, PAPUA, DAN NUSA TENGGARA | ODSMPN | |
| 24 | DIVISI OPERASI DISTRIBUSI SUMATERA DAN KALIMANTAN | ODSK | |
| 25 | DIVISI OPERASI SISTEM KETENAGALISTRIKAN | OSK | |
| 26 | DIVISI PANAS BUMI | PANBUM | diubah saat review (draf awal: PB) |
| 27 | DIVISI PELAYANAN HUMAN CAPITAL | PHC | |
| 28 | DIVISI PENGADAAN | PGD | |
| 29 | DIVISI PENGADAAN PEMBANGKIT DAN IPP | PPIPP | |
| 30 | DIVISI PENGADAAN TRANSMISI, GARDU INDUK, DAN MATERIAL TERPUSAT | PTGIM | |
| 31 | DIVISI PENGEMBANGAN BISNIS DAN NIAGA | PBN | |
| 32 | DIVISI PENGEMBANGAN BISNIS KORPORAT DAN INVESTASI | PBKI | |
| 33 | DIVISI PENGEMBANGAN LISTRIK DESA | PLD | |
| 34 | DIVISI PENGEMBANGAN PRODUK NIAGA | PPNIAGA | diubah saat review (draf awal: PPN) |
| 35 | DIVISI PENGEMBANGAN TALENTA | PTL | |
| 36 | DIVISI PENGEMBANGAN, PINJAMAN, DAN PERIZINAN PROYEK | PPPP | |
| 37 | DIVISI PENGENDALIAN KINERJA KORPORAT | PKK | |
| 38 | DIVISI PENJUALAN DAN PELAYANAN PELANGGAN ENTERPRISE | PPPE | |
| 39 | DIVISI PENJUALAN DAN PELAYANAN PELANGGAN RETAIL | PPPR | |
| 40 | DIVISI PERBENDAHARAAN | PBD | |
| 41 | DIVISI PERENCANAAN SISTEM KETENAGALISTRIKAN | PSK | |
| 42 | DIVISI PERENCANAAN STRATEGIS DISTRIBUSI | PSD | |
| 43 | DIVISI PERENCANAAN STRATEGIS KORPORAT | PSKOR | dibedakan dari PSK (#41) |
| 44 | DIVISI PERENCANAAN STRATEGIS PEMBANGKITAN | PSPB | |
| 45 | DIVISI PERENCANAAN STRATEGIS TRANSMISI | PST | |
| 46 | DIVISI PROJECT MANAGEMENT OFFICE | PMO | |
| 47 | DIVISI STRATEGI HUMAN CAPITAL | SHC | |
| 48 | DIVISI STRATEGY PLANNING AND PERFORMANCE | SPP | |
| 49 | DIVISI TEKNOLOGI DAN ENJINERING | TEKENJ | diubah saat review (draf awal: TE) |
| 50 | DIVISI TRANSISI ENERGI DAN KEBERLANJUTAN | TEK | |
| 51 | DIVISI TRANSMISI KALIMANTAN, SULAWESI, MALUKU, PAPUA, DAN NUSA TENGGARA | TKSMPN | |
| 52 | DIVISI TRANSMISI SUMATERA, JAWA, MADURA, DAN BALI | TSJMB | |
| 53 | DIVISI UMUM DAN ASET PROPERTI | UAP | |
| 54 | DIVISI AUDIT INVESTIGASI | AINV | |
| 55 | DIVISI AUDIT KONSTRUKSI, PEMBANGKITAN, DAN EBT | AKPE | |
| 56 | DIVISI AUDIT NIAGA, TEKNOLOGI INFORMASI, DAN ENABLER | ANTIE | |
| 57 | DIVISI AUDIT TRANSMISI DAN DISTRIBUSI | ATD | |
| 58 | DIVISI HCM DAN UMUM | HCMU | |
| 59 | DIVISI KEUANGAN | KEU | |
| 60 | DIVISI KEUANGAN DAN SDM | KEUSDM | |
| 61 | DIVISI KOMUNIKASI KORPORAT DAN TJSL | KKTJSL | |
| 62 | DIVISI KONSTRUKSI DAN OPERASI | KONOPS | diubah saat review (draf awal: KO) |
| 63 | DIVISI KORPORASI DAN LEGAL BUSINESS PARTNER | KLBP | |
| 64 | DIVISI LEGAL ASET PROPERTI DAN PERIZINAN TERINTEGRASI | LAPPT | |
| 65 | DIVISI LITIGASI DAN ADVOKASI | LITADV | diubah saat review (draf awal: LA) |
| 66 | DIVISI MANAJEMEN DIGITAL | MANDIG | diubah saat review (draf awal: MD) |
| 67 | DIVISI MANAJEMEN HUMAN CAPITAL | MHC | |
| 68 | DIVISI MANAJEMEN RISIKO, KEPATUHAN DAN PENGENDALIAN KONTRAK | MRKPK | |
| 69 | DIVISI MANAJEMEN STAKEHOLDER DAN BOD SUPPORT | MSBS | |
| 70 | DIVISI OPERASI | OPS | |
| 71 | DIVISI PELAKSANAAN PENGADAAN, PENGENDALIAN KONTRAK DAN INFRASTRUKTUR GAS PIPA DAN LOGISTIK BBM | PPKGPB | GP = gas pipa, B = BBM |
| 72 | DIVISI PELAKSANAAN PENGADAAN, PENGENDALIAN KONTRAK DAN LOGISTIK LNG | PPKLNG | |
| 73 | DIVISI PELAYANAN BISNIS DAN SERVICES MITRA TAMBANG BATUBARA | PBSMTB | |
| 74 | DIVISI PENGEMBANGAN BISNIS, PEMASARAN DAN PERENCANAAN PENGADAAN GAS PIPA & BBM | PBPPGB | GB = gas pipa & BBM |
| 75 | DIVISI PENGEMBANGAN BISNIS, PEMASARAN DAN PERENCANAAN PENGADAAN LNG | PBPPLNG | |
| 76 | DIVISI PENGEMBANGAN USAHA BATUBARA | PUB | |
| 77 | DIVISI PENGENDALIAN KONTRAK DAN LOGISTIK BATUBARA | PKLB | |
| 78 | DIVISI PERENCANA DAN PELAKSANA KONTRAK | PPKTRK | diubah saat review (draf awal: PPK) |
| 79 | DIVISI PERENCANAAN | PRC | |
| 80 | DIVISI PERENCANAAN DAN KINERJA PEMBANGKITAN | PKPB | |
| 81 | DIVISI PERENCANAAN DAN KINERJA TRANSMISI, DISTRIBUSI DAN RETAIL | PKTDR | |
| 82 | DIVISI PERENCANAAN DAN PELAKSANAAN PENGADAAN BATUBARA | PPPB | |
| 83 | DIVISI PERENCANAAN KORPORAT DAN MANAJEMEN RISIKO | PKMR | |
| 84 | DIVISI PERENCANAAN KORPORAT DAN PENGEMBANGAN USAHA | PKPU | |
| 85 | DIVISI REGULASI DAN KEBIJAKAN | REGKEB | diubah saat review (draf awal: RK) |
| 86 | DIVISI SISTEM DAN TEKNOLOGI INFORMASI | STI | |
| 87 | DIVISI STRATEGI AUDIT DAN KONSULTANSI | SAK | |
| 88 | DIVISI TRANSFORMASI KORPORAT DAN CEO OFFICE | TKCO | |
| 89 | DIVISI TRANSMISI DAN DISTRIBUSI | TRANSDIS | diubah saat review (draf awal: TD) |

**Catatan:** kode yang terlalu pendek di draf awal (NP, PB, TE, KO, LA, MD, RK, TD, PPN, PPK) sudah diganti versi lebih panjang saat review. Bila kelak PLN menerbitkan kode resmi, Admin HR cukup mengubahnya lewat Master Divisi (perubahan tercatat audit).

---

## LAMPIRAN B — Master Kolom awal (132 kolom) & klasifikasi usulan

Nama ditulis **persis** seperti daftar kolom file contoh September 2026 (termasuk ejaan asli seperti "Travel Priviledge" dan header terpotong "Region (State, Province, Count"). Pada unggahan pertama file asli, perbedaan ejaan sekecil apa pun akan tampil sebagai kolom `baru` dan diselesaikan dengan aksi `alias` — tidak ada data yang hilang.

Klasifikasi: **U** = umum, **P** = pribadi, **S** = sensitif. Tipe: `teks` kecuali disebut. Tanda **?** = makna belum dikonfirmasi → klasifikasi konservatif (v1.1: dipertahankan sesuai keputusan mentor, OQ-06 ditutup).

### B.1 Tabel kolom

| # | Nama kolom | Kls | Tipe | Catatan |
|---|---|---|---|---|
| 1 | Personel Number | P | teks | nomor induk SAP |
| 2 | NIP | P | teks | **kolom kunci** (`is_kunci`, kode `nip`) |
| 3 | Nama Lengkap | P | teks | |
| 4 | CoCd | U | teks | |
| 5 | Company Code | U | teks | |
| 6 | BusA | U | teks | |
| 7 | Business Area | U | teks | |
| 8 | EEGrp | U | teks | |
| 9 | Employee Group | U | teks | |
| 10 | ESgrp | U | teks | |
| 11 | Employee Subgroup | U | teks | |
| 12 | PeG | P | teks | grade individu |
| 13 | Level | P | teks | |
| 14 | Skala Gaji Dasar | S | teks | data kompensasi |
| 15 | Jenjang - Main Grp ID | U | teks | |
| 16 | Jenjang - Main Grp Text | U | teks | |
| 17 | PoG | U | teks | |
| 18 | Jenjang - Sub Grp Text | U | teks | |
| 19 | Travel Priviledge (Grup SPPD) | U | teks | |
| 20 | Kode Posisi | U | teks | |
| 21 | Posisi | U | teks | |
| 22 | Start Date Posisi | P | tanggal | |
| 23 | End Date Posisi | P | tanggal | |
| 24 | Nama Panjang Posisi | U | teks | |
| 25 | Pendidikan Terakhir | P | teks | |
| 26 | Jurusan Pendidikan | P | teks | |
| 27 | Birthplace | P | teks | |
| 28 | Birth date | P | tanggal | |
| 29 | Tanggal Grade Terakhir | P | tanggal | |
| 30 | Tanggal Masuk | P | tanggal | |
| 31 | Tanggal CAPEG | P | tanggal | |
| 32 | Tanggal Pegawai Tetap | P | tanggal | |
| 33 | Gen. | P | teks | kode jenis kelamin |
| 34 | Jenis Kelamin | P | teks | |
| 35 | MarSt | P | teks | kode status nikah |
| 36 | Status Pernikahan | P | teks | |
| 37 | Rel | S | teks | kode agama — risiko diskriminasi |
| 38 | Agama | S | teks | UU PDP: data umum; PRISM memperlakukan lebih ketat |
| 39 | PArea | U | teks | |
| 40 | Payroll Area | U | teks | |
| 41 | Bank Payroll | S | teks | keuangan |
| 42 | No. Rekening Bank Payroll | S | teks | keuangan |
| 43 | E-mail | P | teks | |
| 44 | PA | U | teks | |
| 45 | Personnel Area | U | teks | |
| 46 | PSubarea | U | teks | |
| 47 | Personnel Subarea | U | teks | |
| 48 | Org.unit | U | teks | |
| 49 | Organizational Unit | U | teks | |
| 50 | Cost Ctr | U | teks | |
| 51 | Cost Center | U | teks | |
| 52 | Kode Posisi Atasan | U | teks | |
| 53 | Posisi Atasan | U | teks | |
| 54 | Jobcode | U | teks | |
| 55 | Job | U | teks | |
| 56 | Job Name | U | teks | |
| 57 | Kode Jabatan | U | teks | |
| 58 | Kelompok Jabatan | U | teks | |
| 59 | Keterangan Jabatan | U | teks | |
| 60 | Nomor SK Basic Pay | P | teks | |
| 61 | Tanggal SK for Basic Pay | P | tanggal | |
| 62 | No. SK Penugasan | P | teks | |
| 63 | Tanggal SK Penugasan | P | tanggal | |
| 64 | Nama Panjang Posisi - SIMKP | U | teks | |
| 65 | Golongan Darah | S | teks | kesehatan (data spesifik UU PDP) |
| 66 | Tipe Alamat | P | teks | |
| 67 | C/O name | S | teks | alamat |
| 68 | Nama Jalan dan Nomor Rumah | S | teks | alamat |
| 69 | Kota | P | teks | |
| 70 | District | S | teks | alamat |
| 71 | Kode Pos | P | teks | |
| 72 | No. Telepon | S | teks | kontak pribadi |
| 73 | 2nd address line | S | teks | alamat |
| 74 | Street 2 | S | teks | alamat |
| 75 | Street 3 | S | teks | alamat |
| 76 | Region (State, Province, Count | P | teks | header terpotong di sumber |
| 77 | House# | S | teks | alamat |
| 78 | Legacy Code | P | teks | identifier lama |
| 79 | Married for Tax Purposes | S | teks | pajak |
| 80 | Marital Status of the employee | P | teks | |
| 81 | TD | S | teks | **?** |
| 82 | Jumlah Tanggungan | S | angka | keluarga/pajak |
| 83 | Res. | S | teks | **?** |
| 84 | Sanksi Disiplin | S | teks | |
| 85 | Nomor SK Hukuman | S | teks | |
| 86 | Tanggal SK Hukuman | S | tanggal | |
| 87 | Pasal Yang Dilanggar | S | teks | |
| 88 | Hukuman Yang Diberikan | S | teks | |
| 89 | Keterangan | S | teks | teks bebas terkait hukuman |
| 90 | ZZSKRELATED | S | teks | **?** |
| 91 | NPWP | S | teks | identitas negara/pajak |
| 92 | Jenis DPLK | S | teks | keuangan (pensiun) |
| 93 | No DPLK | S | teks | keuangan (pensiun) |
| 94 | no_it0007 | P | teks | **?** (kemungkinan jadwal kerja SAP IT0007) |
| 95 | No KTP | S | teks | identitas negara |
| 96 | Kode ADT | S | teks | **?** |
| 97 | Text ADT | S | teks | **?** |
| 98 | Tgl Mulai ADT | S | tanggal | **?** |
| 99 | Tgl Selesai ADT | S | tanggal | **?** |
| 100–112 | Organisasi 1 … Organisasi 13 | U | teks | 13 kolom |
| 113–125 | Kode Organisasi 1 … Kode Organisasi 13 | U | teks | 13 kolom |
| 126 | tx_no | P | teks | **?** (teknis) |
| 127 | tdk_dihit | P | teks | **?** (teknis) |
| 128 | tgl_proses | U | tanggal | metadata proses |
| 129 | tgl_data | U | tanggal | metadata proses |
| 130 | thn_umur | P | angka | |
| 131 | bln_umur | P | angka | |
| 132 | Profesi | U | teks | |

Rekap: U = 64, P = 35, S = 33 (total 132). TEST-041 memeriksa jumlah per klasifikasi ini terhadap hasil seeder.

### B.2 Contoh paket kolom Divisi Komunikasi (referensi, tidak di-seed)
Untuk DIVISI KOMUNIKASI KORPORAT DAN TJSL [USER]: NIP (P), Nama Lengkap (P), Jenjang - Sub Grp Text (U), Nama Panjang Posisi (U), Birth date (P), Organisasi 1 … Organisasi 13 (U) — **18 kolom**: 3 pribadi, 15 umum, 0 sensitif.

---

## LAMPIRAN C — Teks pernyataan kerahasiaan versi 1 (ditetapkan mentor, 2026-10-30 — OQ-01 selesai)

Teks Bahasa Indonesia berasal dari mentor dan dipakai **apa adanya** sebagai `isi_id` template versi 1 (seed TASK-041). Terjemahan English disusun penyusun PRD sebagai `isi_en`; bila mentor ingin meninjau terjemahannya, perubahan cukup dirilis sebagai versi baru (FR-062) tanpa ubah kode. Teks ini memenuhi validasi FR-062 (`min:100`).

**Bahasa Indonesia (`isi_id`)**

> Saya menyatakan bahwa data yang diunduh hanya akan digunakan sesuai keperluan yang telah disebutkan. Saya berkomitmen menjaga kerahasiaan dan keamanan data, tidak menyalahgunakan atau menyebarluaskan data tanpa kewenangan yang sah, serta mematuhi UU Nomor 27 Tahun 2022 tentang Pelindungan Data Pribadi (UU PDP) dan ketentuan yang berlaku di PT PLN (Persero).

**English (`isi_en`)**

> I declare that the downloaded data will be used solely for the purpose I have stated. I commit to maintaining the confidentiality and security of the data, to not misusing or disseminating the data without lawful authority, and to complying with Law Number 27 of 2022 on Personal Data Protection (PDP Law) and the regulations applicable at PT PLN (Persero).
