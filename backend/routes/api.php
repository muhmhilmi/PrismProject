<?php

use App\Http\Controllers\Api\AuditLogController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DataSayaController;
use App\Http\Controllers\Api\DatasetController;
use App\Http\Controllers\Api\DistribusiController;
use App\Http\Controllers\Api\DivisiController;
use App\Http\Controllers\Api\KamusController;
use App\Http\Controllers\Api\KatalogController;
use App\Http\Controllers\Api\KolomController;
use App\Http\Controllers\Api\LembarController;
use App\Http\Controllers\Api\NotifikasiController;
use App\Http\Controllers\Api\PasswordController;
use App\Http\Controllers\Api\PemberianAksesController;
use App\Http\Controllers\Api\PermintaanController;
use App\Http\Controllers\Api\PernyataanController;
use App\Http\Controllers\Api\RekapController;
use App\Http\Controllers\Api\TemplateUnduhController;
use App\Http\Controllers\Api\UnduhanController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

// Batas percobaan login diatur limiter "login" di AppServiceProvider (BR-017)
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');

// "active": akun/divisi yang dinonaktifkan langsung kehilangan akses (BR-016)
Route::middleware(['auth:sanctum', 'active'])->group(function () {
    // Tetap bisa dipakai walau akun wajib ganti password (BR-015)
    Route::get('/user', [AuthController::class, 'me']);
    Route::put('/user/password', [PasswordController::class, 'update']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // "password.changed": selain tiga route di atas, ditolak bila password belum diganti
    Route::middleware('password.changed')->group(function () {
        // Semua peran: teks pernyataan yang harus disetujui sebelum mengunduh (API-061)
        Route::get('/pernyataan/aktif', [PernyataanController::class, 'aktif']);
        // Riwayat unduhan: PIC hanya divisinya, Admin HR & Pimpinan semua (FR-063)
        Route::get('/unduhan', [UnduhanController::class, 'index']);
        Route::get('/unduhan/{unduhan}', [UnduhanController::class, 'show']);

        // v2: notifikasi in-app milik sendiri (FR-140)
        Route::get('/notifikasi', [NotifikasiController::class, 'index']);
        Route::post('/notifikasi/baca-semua', [NotifikasiController::class, 'bacaSemua']);
        Route::post('/notifikasi/{notifikasi}/baca', [NotifikasiController::class, 'baca']);

        // v2: permintaan data — PIC melihat divisinya, Admin & Pimpinan semua (FR-120)
        Route::get('/permintaan', [PermintaanController::class, 'index']);
        Route::get('/permintaan/{permintaan}', [PermintaanController::class, 'show']);

        // PIC divisi: data yang dibagikan ke divisinya (FR-060). Pimpinan menunggu OQ-11 (FR-065).
        Route::middleware('role:pic_divisi')->group(function () {
            Route::get('/data-saya', [DataSayaController::class, 'index']);
            Route::get('/data-saya/{distribusi}', [DataSayaController::class, 'show']);
            // Satu-satunya jalur keluar data pegawai (AC-061-9); dibatasi BR-059
            Route::post('/data-saya/{distribusi}/unduh', [DataSayaController::class, 'unduh'])->middleware('throttle:unduh');
            // v2: persempit sebelum unduh, ringkasan agregat (FR-151, FR-153)
            Route::post('/data-saya/{distribusi}/pratinjau', [DataSayaController::class, 'pratinjau']);
            Route::get('/data-saya/{distribusi}/nilai/{kode}', [DataSayaController::class, 'nilai']);
            Route::post('/data-saya/{distribusi}/agregasi', [DataSayaController::class, 'agregasi'])->middleware('throttle:unduh');
            Route::get('/katalog', [KatalogController::class, 'index']);
            Route::get('/template-unduh', [TemplateUnduhController::class, 'index']);
            Route::post('/template-unduh', [TemplateUnduhController::class, 'store']);
            Route::delete('/template-unduh/{template}', [TemplateUnduhController::class, 'destroy']);
            Route::post('/permintaan', [PermintaanController::class, 'store'])->middleware('throttle:unggah');
            Route::post('/permintaan/{permintaan}/batalkan', [PermintaanController::class, 'batalkan']);
        });

        // Lihat divisi: Admin HR dan Pimpinan
        Route::middleware('role:admin_hr,pimpinan')->group(function () {
            Route::get('/divisi', [DivisiController::class, 'index']);
            Route::get('/divisi/{divisi}/riwayat', [DivisiController::class, 'riwayat']);
            // Pimpinan melihat metadata dataset, bukan isi baris (A-04)
            Route::get('/dataset', [DatasetController::class, 'index']);
            Route::get('/dataset/{dataset}', [DatasetController::class, 'show']);
            Route::get('/pemberian-akses', [PemberianAksesController::class, 'index']);
            Route::get('/pemberian-akses/{pemberian}', [PemberianAksesController::class, 'show']);
            Route::get('/pemberian-akses/{pemberian}/kolom', [PemberianAksesController::class, 'kolom']);
            Route::get('/distribusi', [DistribusiController::class, 'index']);
            Route::get('/pernyataan-template', [PernyataanController::class, 'index']);
            // Audit log hanya baca (FR-080, BR-060, BR-063)
            Route::get('/audit-log', [AuditLogController::class, 'index']);
            Route::get('/audit-log/pilihan', [AuditLogController::class, 'pilihan']);
            // Rekap pemantauan (FR-090)
            Route::get('/rekap/ringkasan', [RekapController::class, 'ringkasan']);
            Route::get('/rekap/divisi', [RekapController::class, 'divisi']);
            Route::get('/rekap/pengguna', [RekapController::class, 'pengguna']);
            Route::get('/rekap/beranda', [RekapController::class, 'beranda']);
            Route::get('/rekap/anomali', [RekapController::class, 'anomali']);
            Route::get('/audit-log/integritas', [AuditLogController::class, 'integritas']);
        });

        // Ubah divisi: hanya Admin HR
        Route::middleware('role:admin_hr')->group(function () {
            Route::post('/divisi', [DivisiController::class, 'store']);
            Route::put('/divisi/{divisi}', [DivisiController::class, 'update']);
            Route::patch('/divisi/{divisi}/status', [DivisiController::class, 'status']);

            // Kelola akun pengguna (FR-010, FR-011); tidak ada hapus akun
            Route::get('/users', [UserController::class, 'index']);
            Route::post('/users', [UserController::class, 'store']);
            Route::put('/users/{user}', [UserController::class, 'update']);
            Route::patch('/users/{user}/status', [UserController::class, 'status']);
            Route::post('/users/{user}/reset-password', [UserController::class, 'resetPassword']);

            // Master Kolom & alias (FR-020, FR-021); kolom tidak pernah dihapus
            Route::get('/kolom', [KolomController::class, 'index']);
            Route::post('/kolom', [KolomController::class, 'store']);
            Route::put('/kolom/{kolom}', [KolomController::class, 'update']);
            Route::patch('/kolom/{kolom}/status', [KolomController::class, 'status']);
            Route::post('/kolom/{kolom}/alias', [KolomController::class, 'storeAlias']);
            Route::delete('/kolom/{kolom}/alias/{alias}', [KolomController::class, 'destroyAlias']);
            // v3: jenis data (sheet) & nama sheet lainnya; tidak pernah dihapus
            Route::get('/lembar', [LembarController::class, 'index']);
            Route::put('/lembar/{lembar}', [LembarController::class, 'update']);
            Route::patch('/lembar/{lembar}/status', [LembarController::class, 'status']);
            Route::patch('/lembar/{lembar}/kunci', [LembarController::class, 'kunci']);
            Route::post('/lembar/{lembar}/alias', [LembarController::class, 'storeAlias']);
            Route::delete('/lembar/{lembar}/alias/{alias}', [LembarController::class, 'destroyAlias']);

            // Dataset (FR-040…046)
            Route::get('/dataset/{dataset}/pratinjau', [DatasetController::class, 'pratinjau']);
            Route::post('/dataset', [DatasetController::class, 'store'])->middleware('throttle:unggah');
            Route::post('/dataset/{dataset}/impor', [DatasetController::class, 'impor']);
            Route::post('/dataset/{dataset}/konfirmasi-kualitas', [DatasetController::class, 'konfirmasiKualitas']);
            Route::post('/dataset/{dataset}/terbitkan', [DatasetController::class, 'terbitkan']);
            Route::post('/dataset/{dataset}/batalkan', [DatasetController::class, 'batalkan']);
            Route::post('/dataset/{dataset}/tarik', [DatasetController::class, 'tarik']);

            // Akses divisi (FR-050…052); tidak ada hapus
            Route::post('/pemberian-akses', [PemberianAksesController::class, 'store']);
            Route::post('/pemberian-akses/pratinjau-filter', [PemberianAksesController::class, 'pratinjauFilter']);
            Route::post('/pemberian-akses/{pemberian}/kolom/pratinjau', [PemberianAksesController::class, 'pratinjauUbah']);
            Route::get('/kolom/{kolom}/nilai', [KolomController::class, 'nilai']);

            // v2: keputusan permintaan & kamus istilah (FR-122, FR-125)
            Route::post('/permintaan/{permintaan}/pratinjau', [PermintaanController::class, 'pratinjau']);
            Route::post('/permintaan/{permintaan}/setujui', [PermintaanController::class, 'setujui']);
            Route::post('/permintaan/{permintaan}/tolak', [PermintaanController::class, 'tolak']);
            Route::get('/kamus', [KamusController::class, 'index']);
            Route::post('/kamus', [KamusController::class, 'store']);
            Route::delete('/kamus/{kamus}', [KamusController::class, 'destroy']);
            Route::put('/pemberian-akses/{pemberian}/kolom', [PemberianAksesController::class, 'ubahKolom']);
            Route::post('/pemberian-akses/{pemberian}/cabut', [PemberianAksesController::class, 'cabut']);
            Route::post('/pemberian-akses/{pemberian}/aktifkan-kembali', [PemberianAksesController::class, 'aktifkanKembali']);

            // Pernyataan berversi (FR-062): hanya buat versi baru, tidak ada ubah/hapus
            Route::post('/pernyataan-template', [PernyataanController::class, 'store']);
        });
    });
});
