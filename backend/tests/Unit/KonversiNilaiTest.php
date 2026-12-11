<?php

use App\Services\KonversiNilai;

test('sel kosong menjadi null', function (mixed $sel, string $tipe) {
    expect(KonversiNilai::konversi($sel, $tipe))->toBe([null, null]);
})->with([
    'null teks' => [null, 'teks'],
    'string kosong' => ['', 'teks'],
    'hanya spasi' => ['   ', 'angka'],
    'null tanggal' => [null, 'tanggal'],
    'tanggal kosong versi SAP (EC-26)' => ['00.00.0000', 'tanggal'],
]);

test('teks disimpan apa adanya selain spasi di ujung; nol di depan tidak hilang (TEST-061, AC-042-3)', function () {
    expect(KonversiNilai::konversi('00123', 'teks'))->toBe(['00123', null])
        ->and(KonversiNilai::konversi('  Siti Ä ', 'teks'))->toBe(['Siti Ä', null])
        ->and(KonversiNilai::konversi('=1+1', 'teks'))->toBe(['=1+1', null])
        ->and(KonversiNilai::konversi(true, 'teks'))->toBe(['TRUE', null]);
});

test('angka ditulis tanpa notasi ilmiah dan tanpa .0', function (int|float $sel, string $hasil) {
    expect(KonversiNilai::konversi($sel, 'angka'))->toBe([$hasil, null]);
})->with([
    'bulat' => [3, '3'],
    'float bulat' => [12345.0, '12345'],
    'desimal' => [0.1, '0.1'],
    'desimal negatif' => [-2.75, '-2.75'],
    'NIP numerik besar di bawah batas' => [123456789012345.0, '123456789012345'],
    'sangat kecil' => [0.00001, '0.00001'],
]);

test('angka 15 digit lebih ditandai kehilangan presisi (EC-25)', function () {
    expect(KonversiNilai::konversi(3201234567890001.0, 'teks'))->toBe(['3201234567890001', KonversiNilai::ANGKA_PRESISI_HILANG])
        ->and(KonversiNilai::konversi(1_000_000_000_000_000, 'angka'))->toBe(['1000000000000000', KonversiNilai::ANGKA_PRESISI_HILANG]);
});

test('tanggal dari serial Excel atau teks berformat dikenal menjadi Y-m-d (TEST-060, AC-042-2)', function (mixed $sel, string $hasil) {
    expect(KonversiNilai::konversi($sel, 'tanggal'))->toBe([$hasil, null]);
})->with([
    'serial Excel' => [32874, '1990-01-01'],
    'serial float' => [32874.0, '1990-01-01'],
    'serial dengan jam' => [32874.75, '1990-01-01'],
    'd/m/Y' => ['31/01/1990', '1990-01-31'],
    'd-m-Y' => ['31-01-1990', '1990-01-31'],
    'd.m.Y (SAP)' => ['31.01.1990', '1990-01-31'],
    'Y-m-d' => ['1990-01-31', '1990-01-31'],
    'd/m/Y H:i:s' => ['31/01/1990 08:30:00', '1990-01-31'],
    'dengan spasi' => [' 31.01.1990 ', '1990-01-31'],
]);

test('tanggal yang tidak dapat dibaca disimpan apa adanya dan ditandai (EC-26)', function (mixed $sel, string $hasil) {
    expect(KonversiNilai::konversi($sel, 'tanggal'))->toBe([$hasil, KonversiNilai::TANGGAL_TIDAK_VALID]);
})->with([
    'strip' => ['-', '-'],
    'teks bebas' => ['belum ada', 'belum ada'],
    'tanggal mustahil' => ['31/02/2026', '31/02/2026'],
    'format bulan/tanggal Amerika' => ['01/31/1990', '01/31/1990'],
    'serial nol' => [0, '0'],
]);
