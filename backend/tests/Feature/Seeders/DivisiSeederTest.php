<?php

use App\Models\AuditLog;
use App\Models\Divisi;
use App\Models\Entitas;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DivisiSeeder;

test('89 divisi dibuat langsung dengan kode unik sesuai Lampiran A.1', function () {
    $this->seed(DivisiSeeder::class);

    $kode = Divisi::pluck('kode', 'nama');
    expect($kode)->toHaveCount(89)
        ->and($kode->filter()->unique())->toHaveCount(89)
        ->and($kode->all())->toEqual(DivisiSeeder::DIVISI)
        ->and($kode['DIVISI NIAGA DAN PEMASARAN'])->toBe('NIAPEM')
        ->and($kode['DIVISI TRANSMISI DAN DISTRIBUSI'])->toBe('TRANSDIS')
        ->and(Divisi::where('is_active', true)->count())->toBe(89);
});

test('audit cukup satu baris ringkasan aktor system, bukan per divisi', function () {
    $this->seed(DivisiSeeder::class);

    $audit = AuditLog::sole();
    expect($audit->action)->toBe('divisi_diseed')
        ->and($audit->user_id)->toBeNull()
        ->and($audit->object_type)->toBeNull()
        ->and($audit->metadata)->toBe(['aktor' => 'system', 'jumlah' => 89]);
});

test('dijalankan dua kali tidak mengubah apa pun dan tidak menambah audit', function () {
    $this->seed(DivisiSeeder::class);
    $sebelum = Divisi::pluck('kode', 'id');

    $this->seed(DivisiSeeder::class);

    expect(Divisi::pluck('kode', 'id'))->toEqual($sebelum)
        ->and(AuditLog::count())->toBe(1);
});

test('divisi yang sudah ada tidak diubah; kode yang sudah dipakai tidak membuat divisi ganda', function () {
    $entitas = Entitas::firstOrCreate(['nama' => 'PLN Pusat']);
    Divisi::factory()->create(['entitas_id' => $entitas->id, 'nama' => 'DIVISI KEUANGAN', 'kode' => 'FIN']);
    // Seperti DIVISI AKUNTANSI (kode AKT) yang sudah diganti namanya oleh Admin HR
    Divisi::factory()->create(['entitas_id' => $entitas->id, 'nama' => 'DIVISI AKUNTANSI BARU', 'kode' => 'AKT']);

    $this->seed(DivisiSeeder::class);

    expect(Divisi::where('nama', 'DIVISI KEUANGAN')->value('kode'))->toBe('FIN')
        ->and(Divisi::where('nama', 'DIVISI AKUNTANSI')->exists())->toBeFalse()
        ->and(Divisi::count())->toBe(89)
        ->and(AuditLog::sole()->metadata['jumlah'])->toBe(87);
});

test('seluruh DatabaseSeeder hanya menulis satu baris audit ringkasan', function () {
    $this->seed(DatabaseSeeder::class);

    expect(AuditLog::pluck('action')->all())->toBe(['divisi_diseed']);
});
