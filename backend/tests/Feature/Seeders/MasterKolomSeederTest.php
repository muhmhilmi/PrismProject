<?php

use App\Models\MasterKolom;
use App\Models\MasterKolomAlias;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\MasterKolomSeeder;

test('mengisi 132 kolom sesuai Lampiran B dengan klasifikasi 64 umum, 35 pribadi, 33 sensitif (TEST-041)', function () {
    $this->seed(MasterKolomSeeder::class);

    expect(MasterKolom::count())->toBe(132)
        ->and(MasterKolom::where('klasifikasi', 'umum')->count())->toBe(64)
        ->and(MasterKolom::where('klasifikasi', 'pribadi')->count())->toBe(35)
        ->and(MasterKolom::where('klasifikasi', 'sensitif')->count())->toBe(33)
        ->and(MasterKolom::orderBy('urutan')->pluck('urutan')->all())->toBe(range(1, 132));
});

test('setiap kolom awal masuk kategori tema, tidak ada yang tertinggal di Lainnya', function () {
    $this->seed(MasterKolomSeeder::class);

    expect(MasterKolom::pluck('kategori')->countBy()->sortKeys()->all())->toBe([
        'alamat_kontak' => 13,
        'data_pribadi' => 17,
        'data_tambahan' => 5,
        'disiplin' => 8,
        'identitas_organisasi' => 19,
        'jenjang_posisi' => 23,
        'metadata' => 6,
        'payroll' => 8,
        'riwayat_kepegawaian' => 7,
        'struktur_organisasi' => 26,
    ]);
});

test('kategori kolom penting sesuai pengelompokan', function (string $kode, string $kategori) {
    $this->seed(MasterKolomSeeder::class);

    expect(MasterKolom::where('kode', $kode)->value('kategori'))->toBe($kategori);
})->with([
    ['nip', 'identitas_organisasi'],
    ['skala_gaji_dasar', 'jenjang_posisi'],
    ['no_ktp', 'data_pribadi'],
    ['res', 'disiplin'],
    ['no_it0007', 'data_tambahan'],
    ['organisasi_13', 'struktur_organisasi'],
]);

test('urutan, tipe data, dan klasifikasi kolom penting sesuai file contoh', function (int $urutan, string $nama, string $kode, string $klasifikasi, string $tipe) {
    $this->seed(MasterKolomSeeder::class);

    $kolom = MasterKolom::where('urutan', $urutan)->sole();
    expect($kolom->nama)->toBe($nama)
        ->and($kolom->kode)->toBe($kode)
        ->and($kolom->klasifikasi)->toBe($klasifikasi)
        ->and($kolom->tipe_data)->toBe($tipe);
})->with([
    [1, 'Personel Number', 'personel_number', 'pribadi', 'teks'],
    [2, 'NIP', 'nip', 'pribadi', 'teks'],
    [19, 'Travel Priviledge (Grup SPPD)', 'travel_priviledge_grup_sppd', 'umum', 'teks'],
    [28, 'Birth date', 'birth_date', 'pribadi', 'tanggal'],
    [42, 'No. Rekening Bank Payroll', 'no_rekening_bank_payroll', 'sensitif', 'teks'],
    [65, 'Golongan Darah', 'golongan_darah', 'sensitif', 'teks'],
    [76, 'Region (State, Province, Count', 'region_state_province_count', 'pribadi', 'teks'],
    [82, 'Jumlah Tanggungan', 'jumlah_tanggungan', 'sensitif', 'angka'],
    [95, 'No KTP', 'no_ktp', 'sensitif', 'teks'],
    [100, 'Organisasi 1', 'organisasi_1', 'umum', 'teks'],
    [112, 'Organisasi 13', 'organisasi_13', 'umum', 'teks'],
    [113, 'Kode Organisasi 1', 'kode_organisasi_1', 'umum', 'teks'],
    [125, 'Kode Organisasi 13', 'kode_organisasi_13', 'umum', 'teks'],
    [130, 'thn_umur', 'thn_umur', 'pribadi', 'angka'],
    [132, 'Profesi', 'profesi', 'umum', 'teks'],
]);

test('NIP satu-satunya kolom kunci dan setiap kolom punya alias dari nama resminya', function () {
    $this->seed(MasterKolomSeeder::class);

    expect(MasterKolom::where('is_kunci', true)->pluck('kode')->all())->toBe(['nip'])
        ->and(MasterKolomAlias::count())->toBe(132)
        ->and(MasterKolomAlias::where('sumber', 'seed')->count())->toBe(132)
        ->and(MasterKolom::where('kode', 'birth_date')->first()->alias()->value('nama_normal'))->toBe('birth date');
});

test('kolom yang maknanya belum dikonfirmasi diberi keterangan (OQ-06)', function () {
    $this->seed(MasterKolomSeeder::class);

    expect(MasterKolom::whereNotNull('keterangan')->count())->toBe(10)
        ->and(MasterKolom::where('kode', 'td')->value('keterangan'))->toContain('belum dikonfirmasi');
});

test('dijalankan berulang tidak menduplikasi kolom maupun alias (TEST-042)', function () {
    $this->seed(MasterKolomSeeder::class);
    $this->seed(MasterKolomSeeder::class);

    expect(MasterKolom::count())->toBe(132)
        ->and(MasterKolomAlias::count())->toBe(132);
});

test('dijalankan ulang tidak menimpa perubahan Admin HR', function () {
    $this->seed(MasterKolomSeeder::class);
    $birthDate = MasterKolom::where('kode', 'birth_date')->first();
    $birthDate->update(['nama' => 'Tanggal Lahir', 'klasifikasi' => 'sensitif', 'urutan' => 500]);
    MasterKolom::where('kode', 'agama')->update(['is_active' => false]);
    MasterKolomAlias::create(['master_kolom_id' => $birthDate->id, 'nama' => 'Tgl Lahir', 'sumber' => 'manual']);

    $this->seed(MasterKolomSeeder::class);

    $birthDate->refresh();
    expect($birthDate->nama)->toBe('Tanggal Lahir')
        ->and($birthDate->klasifikasi)->toBe('sensitif')
        ->and($birthDate->urutan)->toBe(500)
        ->and(MasterKolom::where('kode', 'agama')->value('is_active'))->toBeFalse()
        ->and($birthDate->alias()->count())->toBe(2)
        ->and(MasterKolom::count())->toBe(132);
});

test('melewati kolom yang namanya sudah dibuat Admin HR dengan kode lain, tanpa error', function () {
    $kotaManual = MasterKolom::factory()->create(['nama' => 'Kota', 'kode' => 'kota_manual']);
    MasterKolomAlias::create(['master_kolom_id' => $kotaManual->id, 'nama' => 'KOTA']);

    $this->seed(MasterKolomSeeder::class);

    expect(MasterKolom::where('kode', 'kota')->exists())->toBeFalse()
        ->and(MasterKolom::count())->toBe(132); // 131 dari seeder + 1 buatan Admin
});

test('tetap benar saat dipanggil lewat DatabaseSeeder yang mematikan model event', function () {
    $this->seed(DatabaseSeeder::class);

    expect(MasterKolom::count())->toBe(132)
        ->and(MasterKolomAlias::where('nama', 'Birth date')->value('nama_normal'))->toBe('birth date');
});

test('kolom umum bertema organisasi/jenjang ditandai dapat difilter; kolom pribadi tidak (FR-130)', function () {
    $this->seed(MasterKolomSeeder::class);

    expect(MasterKolom::where('kode', 'jenjang_main_grp_text')->value('dapat_difilter'))->toBeTrue()
        ->and(MasterKolom::where('kode', 'nip')->value('dapat_difilter'))->toBeFalse()
        ->and(MasterKolom::where('dapat_difilter', true)->where('klasifikasi', '!=', 'umum')->exists())->toBeFalse();
});
