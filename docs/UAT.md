# Checklist UAT PRISM

Checklist ini dipakai untuk uji penerimaan pengguna (UAT) bersama pembimbing lapangan / Admin HR. Isinya mengikuti alur J-01 sampai J-11 di PRD, ditambah uji keyboard (TEST-136) dan uji lintas browser (TEST-137).

- Lingkungan: aplikasi lokal (backend `php artisan serve`, frontend `npm run dev`, buka http://localhost:5173). Server belum tersedia, jadi uji header keamanan, HTTPS, dan unduhan bersamaan ditunda sampai Phase 11.
- Data: **hanya data dummy**. Jangan memakai data pegawai asli selama UAT.
- Cara mengisi: centang kolom ✓ bila hasil sesuai, ✗ bila tidak. Tulis catatan singkat (apa yang terjadi, screenshot bila perlu) untuk setiap ✗.

Tanggal UAT: ______________  Penguji: ______________________________

---

## 0. Persiapan (dikerjakan sebelum sesi)

| # | Langkah | ✓ |
|---|---|---|
| 0.1 | Database lokal sudah di-migrate dan di-seed (divisi, Master Kolom, pernyataan v1, akun Admin HR awal). | ☐ |
| 0.2 | Master Divisi menampilkan 89 divisi beserta kodenya (ikut dibuat saat seed). | ☐ |
| 0.3 | Buat dua file dummy di `backend`:<br>• `php artisan prism:dummy-excel --baris=3000 --seed=1 --output=../uat/oktober.xlsx`<br>• `php artisan prism:dummy-excel --baris=50 --seed=2 --kolom-tambahan="Hobi Baru" --output=../uat/november.xlsx`<br>Folder `uat/` jangan di-commit. | ☐ |
| 0.4 | Siapkan tiga akun lewat menu Manajemen User (lihat J-09): 1 Pimpinan, dan 2 PIC dari divisi berbeda (mis. DIVISI KOMUNIKASI KORPORAT DAN TJSL dan DIVISI HUKUM). | ☐ |
| 0.5 | Siapkan dua browser/jendela (mis. satu normal, satu incognito) supaya bisa login sebagai dua peran sekaligus. | ☐ |

---

## J-01 Login & wajib ganti password

| # | Langkah | Hasil yang diharapkan | ✓/✗ | Catatan |
|---|---|---|---|---|
| 1.1 | Login sebagai PIC baru dengan password awal dari Admin HR. | Langsung diarahkan ke halaman **Ganti Password**; menu lain tidak tampil. | | |
| 1.2 | Ganti password (password lama, password baru min. 12 karakter berisi huruf & angka, konfirmasi). | Berhasil, masuk ke **Beranda** dengan pesan sukses; menu sesuai peran tampil. | | |
| 1.3 | Logout, lalu login dengan password salah. | Pesan umum "Email atau password salah, atau akun tidak aktif." (tidak menyebut mana yang salah). | | |
| 1.4 | Coba login salah lebih dari 5 kali dalam 1 menit. | Ditolak sementara (terlalu banyak percobaan). | | |
| 1.5 | Ganti bahasa ke English di pojok menu. | Seluruh teks UI berganti bahasa; pilihan tetap setelah halaman dimuat ulang. | | |
| 1.6 | Biarkan aplikasi tanpa aktivitas lebih dari durasi sesi, lalu klik menu. | Diminta login ulang. *(Lokal 120 menit; di server nanti 30 menit.)* | | |

## J-02 Admin HR menyiapkan kewenangan awal

| # | Langkah | Hasil yang diharapkan | ✓/✗ | Catatan |
|---|---|---|---|---|
| 2.1 | Buka **Dataset** → **Kelola Kolom**, cari kolom, ubah klasifikasi satu kolom. | Tersimpan; klasifikasi tampil sebagai badge berteks (Rendah/Sedang/Tinggi). | | |
| 2.2 | Coba nonaktifkan kolom NIP. | Ditolak: kolom kunci pegawai tidak dapat dinonaktifkan. | | |
| 2.3 | **Akses Divisi** → **Tambah Akses**: pilih 2 divisi PIC di dropdown, Mode Akses *Recurring*, centang ±18 field, simpan. | Dua baris tercatat, masing-masing menyebut jumlah field. Field dikelompokkan per kategori dengan titik hijau/oranye/merah. | | |
| 2.4 | Klik jumlah field pada salah satu baris. | Daftar field tampil per kategori. | | |
| 2.5 | Ulangi 2.3 untuk divisi yang sama. | Seluruh permintaan ditolak dengan daftar divisi yang bermasalah; tidak ada yang tersimpan sebagian. | | |
| 2.6 | **Ubah** akses divisi pertama: hilangkan satu field, simpan, baca konfirmasi. | Konfirmasi menyebut hanya berlaku untuk unduhan berikutnya divisi itu. Jumlah field divisi pertama berkurang, divisi kedua tetap. | | |
| 2.7 | Tambah akses divisi lain, klik **Salin paket kolom dari divisi lain**. | Centang field mengikuti divisi sumber, dan masih bisa diubah tanpa memengaruhi divisi sumber. | | |

## J-03 Admin HR mengunggah & menerbitkan dataset

| # | Langkah | Hasil yang diharapkan | ✓/✗ | Catatan |
|---|---|---|---|---|
| 3.1 | **Dataset** → **Unggah**, pilih periode Oktober, file `oktober.xlsx`, lalu **Lanjut**. | Progres unggah tampil; masuk Tahap 2 dengan ringkasan kolom yang dikenali. | | |
| 3.2 | Klik **Lanjut**. | Selesai dalam ±30 detik; masuk Tahap 3 dengan kartu angka (3.000 baris); catatan verifikasi hanya muncul bila ada temuan. Tidak ada bagian Pratinjau Data. | | |
| 3.3 | Klik **Terbitkan** dan konfirmasi. | Judul menyebut diterbitkan ke 2 divisi dari J-02, dan tautan **Atur Akses Divisi** muncul. | | |
| 3.4 | Unggah `november.xlsx` untuk November. | Tahap 2 menampilkan "1 perlu ditinjau" dan kartu "Hobi Baru" berstatus Belum; kolom yang dikenal terlipat dan bisa dibuka. | | |
| 3.5 | Pada kartu itu pilih *Jadikan kolom baru*, lalu **Lanjut**. | Impor berhasil; kolom baru masuk Master Kolom dengan sensitivitas Tinggi dan **Beranda** Admin menampilkan pengingat "kolom baru belum ditinjau". | | |
| 3.6 | Pada Tahap 3 dataset November klik **Batalkan** dan konfirmasi. | Kembali ke Tahap 1; di daftar Dataset, November berstatus Dibatalkan dan tidak bisa diterbitkan lagi. | | |
| 3.7 | Coba unggah file `.csv` atau file tanpa kolom NIP. | Ditolak dengan pesan yang menjelaskan penyebabnya; tidak ada dataset baru. | | |

## J-04 PIC mengunduh data dengan pernyataan

| # | Langkah | Hasil yang diharapkan | ✓/✗ | Catatan |
|---|---|---|---|---|
| 4.1 | Login sebagai PIC divisi pertama; buka **Beranda**. | "1 data siap diunduh" dan tombol ke Dataset Tersedia. | | |
| 4.2 | Buka **Dataset Tersedia**. | Kartu dataset Oktober dengan jumlah kolom, berlaku sampai, dan sisa waktu ±7 hari. | | |
| 4.3 | Klik **Unduh**. | Modal menampilkan teks pernyataan versi aktif, daftar kolom yang akan diunduh, kolom tujuan kosong, dan kotak persetujuan. | | |
| 4.4 | Isi tujuan terlalu pendek, atau isi tujuan tanpa mencentang persetujuan. | Tombol **Setuju & Unduh** tetap nonaktif. | | |
| 4.5 | Isi tujuan yang jelas (≥ 20 karakter), centang, klik **Setuju & Unduh**. | File `PRISM_2026-10_<DIVISI>_<waktu>.xlsx` terunduh; pesan sukses tampil. | | |
| 4.6 | Buka file di Excel. | Sheet **Data** hanya berisi kolom paket divisi itu; NIP tetap teks. Sheet **Keterangan** berisi nama pengunduh, divisi, waktu WIB, tujuan, versi pernyataan, dan ID bukti. | | |
| 4.7 | Klik **Unduh** lagi. | Tujuan & centang kosong lagi (harus diisi ulang setiap unduhan). | | |
| 4.8 | Buka **Riwayat Unduhan Saya** → **Detail** pada unduhan tadi. | Teks pernyataan yang disetujui, tujuan, daftar kolom, SHA-256 file, dan IP tampil. | | |
| 4.9 | Login sebagai PIC divisi kedua, buka Riwayat Unduhan Saya. | Unduhan divisi pertama **tidak** terlihat. | | |

## J-05 Kedaluwarsa otomatis

| # | Langkah | Hasil yang diharapkan | ✓/✗ | Catatan |
|---|---|---|---|---|
| 5.1 | (Dibantu pengembang) majukan masa berlaku satu distribusi ke waktu lampau, lalu jalankan `php artisan prism:kedaluwarsakan-akses`. | Output menyebut jumlah distribusi kedaluwarsa. | | |
| 5.2 | PIC membuka Dataset Tersedia. | Dataset pindah ke riwayat dengan status Kedaluwarsa, tanpa tombol Unduh. | | |
| 5.3 | Admin membuka **Riwayat Aktivitas** → tab **Audit Log**, filter aksi "Distribusi kedaluwarsa". | Tercatat dengan pengguna "Sistem". | | |

## J-06 Admin HR mencabut akses

| # | Langkah | Hasil yang diharapkan | ✓/✗ | Catatan |
|---|---|---|---|---|
| 6.1 | **Akses Divisi** → **Nonaktifkan** pada divisi kedua, isi alasan. | Status Nonaktif; pesan menyebut jumlah distribusi aktif yang ikut dicabut. | | |
| 6.2 | Jika PIC divisi kedua masih membuka modal unduh, klik **Setuju & Unduh**. | Ditolak dengan pesan akses sudah berakhir; tidak ada file. | | |
| 6.3 | Filter status Nonaktif, klik **Aktifkan Kembali** pada divisi kedua, isi alasan. | Muncul baris aktif baru dengan masa berlaku baru; baris lama tetap Nonaktif beserta alasannya. | | |

## J-07 Admin HR menarik dataset yang salah

| # | Langkah | Hasil yang diharapkan | ✓/✗ | Catatan |
|---|---|---|---|---|
| 7.1 | Di detail dataset Oktober klik **Tarik**, isi alasan. | Status Ditarik; semua distribusinya dicabut. | | |
| 7.2 | Unggah ulang `oktober.xlsx` untuk Oktober, impor, terbitkan. | Berhasil; divisi dengan akses recurring yang masih aktif mendapat distribusi baru. | | |
| 7.3 | Coba terbitkan dataset kedua untuk periode yang sudah Terbit. | Ditolak; diminta menarik dataset lama dulu. | | |

## J-08 Pimpinan memantau

| # | Langkah | Hasil yang diharapkan | ✓/✗ | Catatan |
|---|---|---|---|---|
| 8.1 | Login sebagai Pimpinan; buka **Beranda**. | Kartu ringkasan: dataset terbaru, "x dari y" divisi sudah mengunduh, unduhan 30 hari, pengguna aktif. | | |
| 8.2 | **Rekap** → tab **Per Divisi**. | Setiap divisi beserta status, jumlah unduhan, pengunduh & waktu terakhir; yang belum mengunduh ditandai. | | |
| 8.3 | Klik nama divisi. | Riwayat Unduhan terbuka sudah terfilter divisi & dataset. | | |
| 8.4 | Tab **Per Individu**, ubah rentang tanggal, klik nama pengguna. | Angka sesuai; Riwayat Unduhan terfilter pengguna. | | |
| 8.5 | **Audit Log**: filter tanggal, beberapa aksi, satu pengguna; klik waktu satu baris. | Hasil sesuai filter; detail menampilkan metadata. Tidak ada tombol ubah/hapus. | | |
| 8.6 | Pimpinan mencoba membuka menu admin (mis. ketik `/pengguna` di alamat). | Halaman 403 / tidak diizinkan. | | |

## J-09 Admin HR mengelola pengguna

| # | Langkah | Hasil yang diharapkan | ✓/✗ | Catatan |
|---|---|---|---|---|
| 9.1 | **Manajemen User** → **Tambah Pengguna** (PIC wajib memilih divisi). | Tersimpan; akun wajib ganti password saat login pertama. | | |
| 9.2 | Tambah pengguna dengan email yang sudah dipakai. | Ditolak dengan pesan jelas. | | |
| 9.3 | **Reset Password** satu PIC. | PIC yang sedang login langsung keluar; login berikutnya wajib ganti password. | | |
| 9.4 | **Nonaktifkan** satu PIC yang sedang login di browser lain. | PIC tersebut kehilangan akses pada aksi berikutnya. | | |
| 9.5 | Admin mencoba menonaktifkan dirinya sendiri. | Ditolak. | | |

## J-10 Admin HR mengubah nama divisi

| # | Langkah | Hasil yang diharapkan | ✓/✗ | Catatan |
|---|---|---|---|---|
| 10.1 | **Master Divisi** → **Ubah** nama divisi pertama → simpan. | Nama baru tampil. | | |
| 10.2 | Klik **Riwayat** pada divisi itu. | Nama lama → baru, oleh siapa, kapan. | | |
| 10.3 | Buka Riwayat Unduhan & Rekap untuk unduhan sebelum perubahan. | Masih menampilkan **nama lama** (nama saat kejadian). | | |

## J-11 Admin HR merilis versi baru pernyataan

| # | Langkah | Hasil yang diharapkan | ✓/✗ | Catatan |
|---|---|---|---|---|
| 11.1 | **Template Pernyataan** → **Buat Versi Baru**, ubah sedikit teks ID & EN, terbitkan. | Konfirmasi "Versi 2 akan menggantikan versi aktif…"; v2 aktif, v1 nonaktif. | | |
| 11.2 | PIC yang sudah membuka modal unduh (teks v1) menekan **Setuju & Unduh**. | Teks v2 dimuat, centang dilepas, diminta menyetujui ulang. | | |
| 11.3 | Detail unduhan lama di Riwayat Unduhan. | Tetap menampilkan teks v1 yang dulu disetujui. | | |

> J-12 (unduhan oleh Pimpinan) belum diuji: menunggu jawaban mentor atas OQ-11.

---

## Uji keyboard (TEST-136)

Lakukan tanpa mouse (Tab, Shift+Tab, Enter, Spasi, Esc).

| # | Layar | Hasil yang diharapkan | ✓/✗ | Catatan |
|---|---|---|---|---|
| K.1 | Login & Ganti Password | Semua isian & tombol terjangkau; fokus terlihat jelas. | | |
| K.2 | Dataset Tersedia + modal unduh | Bisa membuka modal, mengetik tujuan, mencentang, mengunduh; Esc menutup modal dan fokus kembali ke tombol **Unduh**. | | |
| K.3 | Unggah dataset & keputusan kolom baru | Semua pilihan keputusan & tombol impor terjangkau. | | |
| K.4 | Tambah Akses (cari & centang divisi, centang field) | Bisa diselesaikan tanpa mouse. | | |
| K.5 | Audit Log (dropdown aksi) & Rekap (tab) | Dropdown aksi dibuka dengan Enter; tab Rekap bisa dipilih. | | |

## Uji lintas browser (TEST-137)

Untuk tiap browser: login, unduh satu file (J-04 langkah 4.3–4.5), dan unggah satu file (J-03 langkah 3.1).

| Browser (versi) | Login | Unduh | Unggah | Catatan |
|---|---|---|---|---|
| Chrome ( ____ ) | ☐ | ☐ | ☐ | |
| Edge ( ____ ) | ☐ | ☐ | ☐ | |
| Firefox ( ____ ) | ☐ | ☐ | ☐ | |
| Safari ( ____ ) — bila ada perangkat Mac | ☐ | ☐ | ☐ | |

---

## Ringkasan & persetujuan

Jumlah langkah ✗: ______  Temuan yang harus diperbaiki sebelum dipakai:

1. ____________________________________________
2. ____________________________________________

| | Nama | Tanda tangan | Tanggal |
|---|---|---|---|
| Pembimbing lapangan / Admin HR | | | |
| Pengembang | | | |
