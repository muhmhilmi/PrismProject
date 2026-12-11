<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;

// TEST-134: sapu semua route API × guest + 3 peran terhadap matriks Bagian 11.
// Route baru wajib ditambahkan ke matriks ini (test pertama gagal bila lupa).
const SEMUA = ['admin_hr', 'pimpinan', 'pic_divisi'];
const ADMIN = ['admin_hr'];
const ADMIN_PIMPINAN = ['admin_hr', 'pimpinan'];
const PIC = ['pic_divisi'];

function matriksOtorisasi(): array
{
    return [
        'POST api/login' => ['guest', ...SEMUA],
        'GET api/user' => SEMUA,
        'PUT api/user/password' => SEMUA,
        'POST api/logout' => SEMUA,
        'GET api/pernyataan/aktif' => SEMUA,
        'GET api/unduhan' => SEMUA,
        'GET api/unduhan/{unduhan}' => SEMUA,
        'GET api/data-saya' => PIC,
        'GET api/data-saya/{distribusi}' => PIC,
        'POST api/data-saya/{distribusi}/unduh' => PIC,
        'GET api/divisi' => ADMIN_PIMPINAN,
        'GET api/divisi/{divisi}/riwayat' => ADMIN_PIMPINAN,
        'POST api/divisi' => ADMIN,
        'PUT api/divisi/{divisi}' => ADMIN,
        'PATCH api/divisi/{divisi}/status' => ADMIN,
        'GET api/users' => ADMIN,
        'POST api/users' => ADMIN,
        'PUT api/users/{user}' => ADMIN,
        'PATCH api/users/{user}/status' => ADMIN,
        'POST api/users/{user}/reset-password' => ADMIN,
        'GET api/kolom' => ADMIN,
        'POST api/kolom' => ADMIN,
        'PUT api/kolom/{kolom}' => ADMIN,
        'PATCH api/kolom/{kolom}/status' => ADMIN,
        'POST api/kolom/{kolom}/alias' => ADMIN,
        'DELETE api/kolom/{kolom}/alias/{alias}' => ADMIN,
        'GET api/lembar' => ADMIN,
        'PUT api/lembar/{lembar}' => ADMIN,
        'PATCH api/lembar/{lembar}/status' => ADMIN,
        'PATCH api/lembar/{lembar}/kunci' => ADMIN,
        'POST api/lembar/{lembar}/alias' => ADMIN,
        'DELETE api/lembar/{lembar}/alias/{alias}' => ADMIN,
        'GET api/dataset' => ADMIN_PIMPINAN,
        'GET api/dataset/{dataset}' => ADMIN_PIMPINAN,
        'POST api/dataset' => ADMIN,
        'POST api/dataset/{dataset}/impor' => ADMIN,
        'POST api/dataset/{dataset}/terbitkan' => ADMIN,
        'POST api/dataset/{dataset}/batalkan' => ADMIN,
        'POST api/dataset/{dataset}/tarik' => ADMIN,
        'GET api/pemberian-akses' => ADMIN_PIMPINAN,
        'GET api/pemberian-akses/{pemberian}' => ADMIN_PIMPINAN,
        'GET api/pemberian-akses/{pemberian}/kolom' => ADMIN_PIMPINAN,
        'GET api/distribusi' => ADMIN_PIMPINAN,
        'POST api/pemberian-akses' => ADMIN,
        'PUT api/pemberian-akses/{pemberian}/kolom' => ADMIN,
        'POST api/pemberian-akses/{pemberian}/cabut' => ADMIN,
        'POST api/pemberian-akses/{pemberian}/aktifkan-kembali' => ADMIN,
        'GET api/pernyataan-template' => ADMIN_PIMPINAN,
        'POST api/pernyataan-template' => ADMIN,
        'GET api/audit-log' => ADMIN_PIMPINAN,
        'GET api/audit-log/pilihan' => ADMIN_PIMPINAN,
        'GET api/rekap/ringkasan' => ADMIN_PIMPINAN,
        'GET api/rekap/divisi' => ADMIN_PIMPINAN,
        'GET api/rekap/pengguna' => ADMIN_PIMPINAN,
        'GET api/rekap/beranda' => ADMIN_PIMPINAN,
        // Addendum v2 (PRD Bagian 37)
        'GET api/notifikasi' => SEMUA,
        'POST api/notifikasi/baca-semua' => SEMUA,
        'POST api/notifikasi/{notifikasi}/baca' => SEMUA,
        'GET api/permintaan' => SEMUA,
        'GET api/permintaan/{permintaan}' => SEMUA,
        'POST api/permintaan' => PIC,
        'POST api/permintaan/{permintaan}/batalkan' => PIC,
        'POST api/data-saya/{distribusi}/pratinjau' => PIC,
        'GET api/data-saya/{distribusi}/nilai/{kode}' => PIC,
        'POST api/data-saya/{distribusi}/agregasi' => PIC,
        'GET api/katalog' => PIC,
        'GET api/template-unduh' => PIC,
        'POST api/template-unduh' => PIC,
        'DELETE api/template-unduh/{template}' => PIC,
        'GET api/rekap/anomali' => ADMIN_PIMPINAN,
        'GET api/audit-log/integritas' => ADMIN_PIMPINAN,
        'POST api/dataset/{dataset}/konfirmasi-kualitas' => ADMIN,
        'POST api/pemberian-akses/pratinjau-filter' => ADMIN,
        'POST api/pemberian-akses/{pemberian}/kolom/pratinjau' => ADMIN,
        'GET api/kolom/{kolom}/nilai' => ADMIN,
        'POST api/permintaan/{permintaan}/pratinjau' => ADMIN,
        'POST api/permintaan/{permintaan}/setujui' => ADMIN,
        'POST api/permintaan/{permintaan}/tolak' => ADMIN,
        'GET api/kamus' => ADMIN,
        'POST api/kamus' => ADMIN,
        'DELETE api/kamus/{kamus}' => ADMIN,
    ];
}

// Id yang tidak ada: penolakan peran harus terjadi sebelum model binding (Bagian 11 #4)
function urlUji(string $uri): string
{
    return '/'.preg_replace_callback('/\{(\w+)\}/', fn ($m) => in_array($m[1], ['user', 'kolom', 'lembar', 'alias', 'notifikasi', 'kamus', 'template'], true)
        ? '999999'
        : '00000000-0000-4000-8000-000000000000', $uri);
}

function kasusOtorisasi(bool $berhak): array
{
    $kasus = [];
    foreach (matriksOtorisasi() as $route => $boleh) {
        foreach (['guest', ...SEMUA] as $peran) {
            if (in_array($peran, $boleh, true) === $berhak) {
                $kasus["{$route} sebagai {$peran}"] = [$route, $peran];
            }
        }
    }

    return $kasus;
}

function mintaSebagai(string $route, string $peran)
{
    [$method, $uri] = explode(' ', $route, 2);
    if ($peran !== 'guest') {
        test()->actingAs(User::factory()->create(['role' => $peran]));
    }

    return test()->json($method, urlUji($uri));
}

// Seperti SPA: Sanctum hanya memulai sesi (dipakai logout) untuk request dari domain frontend
beforeEach(fn () => $this->withHeader('Referer', 'http://localhost'));

test('matriks mencakup semua route API, tidak lebih dan tidak kurang', function () {
    $route = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($r) => str_starts_with($r->uri(), 'api/'))
        ->flatMap(fn ($r) => collect($r->methods())->reject(fn ($m) => $m === 'HEAD')->map(fn ($m) => "{$m} {$r->uri()}"))
        ->sort()->values()->all();

    expect($route)->toBe(collect(array_keys(matriksOtorisasi()))->sort()->values()->all());
});

test('peran yang tidak berhak ditolak sebelum menyentuh data', function (string $route, string $peran) {
    $status = mintaSebagai($route, $peran)->status();

    expect($status)->toBe($peran === 'guest' ? 401 : 403);
})->with(kasusOtorisasi(false));

test('peran yang berhak tidak ditolak oleh otorisasi', function (string $route, string $peran) {
    $status = mintaSebagai($route, $peran)->status();

    // 404/409/422 dll. wajar karena id & isian sengaja kosong; yang diuji hanya otorisasinya
    expect($status)->not->toBeIn([401, 403, 500]);
})->with(kasusOtorisasi(true));
