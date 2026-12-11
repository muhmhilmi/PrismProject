<?php

use App\Models\Divisi;
use App\Models\DivisiRiwayat;
use Illuminate\Support\Carbon;

test('namaPada mengembalikan nama yang berlaku pada waktu itu (TEST-017)', function (string $waktu, string $namaDiharapkan) {
    // Riwayat: A sampai 1 Mar, B sampai 1 Jun, lalu C (nama sekarang)
    $divisi = Divisi::factory()->create(['nama' => 'DIVISI C']);
    DivisiRiwayat::create([
        'divisi_id' => $divisi->id,
        'nama_lama' => 'DIVISI A',
        'nama_baru' => 'DIVISI B',
        'berlaku_mulai' => '2026-03-01 00:00:00',
    ]);
    DivisiRiwayat::create([
        'divisi_id' => $divisi->id,
        'nama_lama' => 'DIVISI B',
        'nama_baru' => 'DIVISI C',
        'berlaku_mulai' => '2026-06-01 00:00:00',
    ]);

    expect($divisi->namaPada(Carbon::parse($waktu)))->toBe($namaDiharapkan);
})->with([
    'sebelum perubahan pertama' => ['2026-02-15 10:00:00', 'DIVISI A'],
    'tepat saat perubahan pertama berlaku' => ['2026-03-01 00:00:00', 'DIVISI B'],
    'di antara dua perubahan' => ['2026-04-10 08:00:00', 'DIVISI B'],
    'sesudah perubahan terakhir' => ['2026-10-01 12:00:00', 'DIVISI C'],
]);

test('namaPada mengembalikan nama sekarang bila divisi belum pernah berganti nama', function () {
    $divisi = Divisi::factory()->create(['nama' => 'DIVISI TETAP']);

    expect($divisi->namaPada(Carbon::parse('2020-01-01')))->toBe('DIVISI TETAP');
});
