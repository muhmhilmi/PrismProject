<?php

use App\Services\Kemiripan;
use App\Services\SaranPemetaan;

test('nama yang mirip lolos ambang saran (v4)', function (string $a, string $b) {
    expect(Kemiripan::skor($a, $b))->toBeGreaterThanOrEqual(SaranPemetaan::AMBANG);
})->with([
    'salah ketik' => ['Tanggal Lahr', 'Tanggal Lahir'],
    'singkatan' => ['Tgl Lahir', 'Tanggal Lahir'],
    'singkatan jabatan' => ['Kode Jab', 'Kode Jabatan'],
    'tahun di nama sheet' => ['Diklat 2026', 'Riwayat Diklat'],
    'beda kapital & tanda baca' => ['NAMA_LENGKAP', 'Nama Lengkap'],
]);

test('nama yang berbeda tidak disarankan', function (string $a, string $b) {
    expect(Kemiripan::skor($a, $b))->toBeLessThan(SaranPemetaan::AMBANG);
})->with([
    ['Tanggal Masuk', 'Tanggal Lahir'],
    ['NPWP', 'Nomor KTP'],
    ['Riwayat Mutasi', 'Riwayat Diklat'],
    ['Kode Pos', 'Kode Jabatan'],
]);

test('skor: sama persis 1, kosong 0, simetris', function () {
    expect(Kemiripan::skor('Nama', 'nama'))->toBe(1.0)
        ->and(Kemiripan::skor('', 'Nama'))->toBe(0.0)
        ->and(Kemiripan::skor('Tgl Lahir', 'Tanggal Lahir'))->toBe(Kemiripan::skor('Tanggal Lahir', 'Tgl Lahir'));
});

test('terbaik memilih kandidat dengan skor tertinggi dari nama & aliasnya', function () {
    $kandidat = [['id' => 1, 'nama' => ['Tanggal Masuk']], ['id' => 2, 'nama' => ['Tanggal Lahir', 'Tgl Lahir']]];

    [$pilihan, $skor] = Kemiripan::terbaik('Tgl. Lahir', $kandidat, fn (array $k) => $k['nama'], SaranPemetaan::AMBANG);

    expect($pilihan['id'])->toBe(2)->and($skor)->toBe(1.0)
        ->and(Kemiripan::terbaik('Golongan Darah', $kandidat, fn (array $k) => $k['nama'], SaranPemetaan::AMBANG))->toBeNull();
});

test('satu kata dasar dianggap sama ("manajer" ~ "manajemen"), kata yang hanya mirip awalnya tidak', function () {
    expect(Kemiripan::skor('manajer atas', 'MANAJEMEN ATAS'))->toBeGreaterThanOrEqual(0.75)
        ->and(Kemiripan::skor('pengadaan', 'pengadilan'))->toBeLessThan(SaranPemetaan::AMBANG);
});

test('mencakup: setiap kata frasa harus punya padanan di nama', function () {
    expect(Kemiripan::mencakup('fungsinal', 'FUNGSIONAL'))->toBeTrue()
        ->and(Kemiripan::mencakup('manajer atas', 'MANAJEMEN ATAS'))->toBeTrue()
        ->and(Kemiripan::mencakup('fungsional pengadaan', 'FUNGSIONAL'))->toBeFalse();
});

test('searah: singkatan hanya dari ketikan pengguna, bukan kata data yang hurufnya kebetulan urut', function () {
    expect(Kemiripan::skor('tgl lahir', 'tanggal lahir', true))->toBeGreaterThanOrEqual(0.6)
        ->and(Kemiripan::skor('antariksa', 'atas', true))->toBeLessThan(0.6)
        ->and(Kemiripan::skor('antariksa', 'atas'))->toBeGreaterThanOrEqual(0.6);
});
