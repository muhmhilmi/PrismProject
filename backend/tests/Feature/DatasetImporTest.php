<?php

use App\Models\AuditLog;
use App\Models\Dataset;
use App\Models\DatasetBaris;
use App\Models\MasterKolom;
use App\Models\MasterKolomAlias;
use App\Models\PaketKolom;
use App\Models\User;
use App\Services\HeaderMatcher;
use App\Services\ImporDatasetService;
use App\Services\PembacaExcel;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ExcelFixture;
use Tests\Support\KoneksiKedua;

// Master Kolom kecil: cukup untuk menguji semua tipe data
beforeEach(function () {
    Storage::fake('local');

    $kolom = fn (string $nama, string $tipe = 'teks', array $atribut = []) => tap(
        MasterKolom::factory()->create(['nama' => $nama, 'kode' => MasterKolom::kodeUnikDari($nama), 'tipe_data' => $tipe, ...$atribut]),
        fn (MasterKolom $k) => MasterKolomAlias::create(['master_kolom_id' => $k->id, 'nama' => $nama, 'sumber' => 'seed']),
    );
    $this->nip = $kolom('NIP', 'teks', ['is_kunci' => true, 'urutan' => 1, 'klasifikasi' => 'pribadi']);
    $this->nama = $kolom('Nama Lengkap', 'teks', ['urutan' => 2]);
    $this->lahir = $kolom('Birth date', 'tanggal', ['urutan' => 3]);
    $this->tanggungan = $kolom('Jumlah Tanggungan', 'angka', ['urutan' => 4]);
    $this->masuk = $kolom('Tanggal Masuk', 'tanggal', ['urutan' => 5]);

    $this->admin = User::factory()->adminHr()->create();
    $this->actingAs($this->admin);
});

// Unggah lewat API sungguhan → dataset draft
function draftDari(array $header, array $baris): Dataset
{
    test()->post('/api/dataset', [
        'judul' => 'Data Pegawai Oktober 2026', 'periode' => '2026-10', 'file' => ExcelFixture::unggahan($header, $baris),
    ], ['Accept' => 'application/json'])->assertCreated();

    return Dataset::latest()->firstOrFail();
}

function impor(Dataset $dataset, array $keputusan = [])
{
    return test()->postJson("/api/dataset/{$dataset->id}/impor", ['keputusan' => $keputusan]);
}

function dataBaris(Dataset $dataset): array
{
    return DatasetBaris::where('dataset_id', $dataset->id)->orderBy('nomor_baris')->get()
        ->mapWithKeys(fn (DatasetBaris $b) => [$b->nomor_baris => $b->data])->all();
}

// Service dengan chunk kecil; opsional gagal saat menyimpan chunk ke-N
function serviceUji(int $ukuranChunk, ?int $gagalDiChunk = null): void
{
    app()->instance(ImporDatasetService::class, new class($ukuranChunk, $gagalDiChunk) extends ImporDatasetService
    {
        private int $chunkKe = 0;

        public function __construct(int $ukuranChunk, private ?int $gagalDiChunk)
        {
            parent::__construct(app(PembacaExcel::class), app(HeaderMatcher::class));
            $this->ukuranChunk = $ukuranChunk;
        }

        protected function simpanChunk(array $baris): void
        {
            if (++$this->chunkKe === $this->gagalDiChunk) {
                throw new RuntimeException('gagal buatan, NIP 9X00005ZZ');
            }
            parent::simpanChunk($baris);
        }
    });
}

test('impor menerapkan keputusan, mengonversi nilai, dan menyimpan baris sebagai JSON berkunci kode (AC-041-2, AC-041-4, AC-042-2, AC-042-3)', function () {
    $dataset = draftDari(
        ['NIP', 'Nama Lengkap', 'Birth date', 'Jumlah Tanggungan', 'Nomor BPJS', 'Catatan Internal'],
        [
            ['00123', 'Siti', 32874, 2, 'BPJS-1', 'rahasia'],
            [null, null, null, null, null, null],
            ['9X00002ZZ', 'Budi', '31.12.1985', 0, null, 'rahasia'],
        ],
    );
    PaketKolom::factory()->create()->kolom()->attach($this->nip);

    impor($dataset, [
        ['posisi' => 5, 'aksi' => 'kolom_baru', 'nama' => 'Nomor BPJS Kesehatan', 'tipe_data' => 'teks', 'kategori' => 'payroll'],
        ['posisi' => 6, 'aksi' => 'abaikan'],
    ])
        ->assertOk()
        ->assertJsonPath('status', 'siap')
        ->assertJsonPath('jumlah_baris', 2)
        ->assertJsonPath('ringkasan_validasi.baris_kosong_dilewati', 1)
        ->assertJsonPath('pemetaan.4.status_pemetaan', 'kolom_baru')
        ->assertJsonPath('pemetaan.4.master_kolom.kode', 'nomor_bpjs_kesehatan')
        ->assertJsonPath('pemetaan.5.status_pemetaan', 'abaikan')
        ->assertJsonPath('pemetaan.5.master_kolom', null);

    // Nomor baris mengikuti Excel (baris 3 kosong dilewati); kolom diabaikan tidak disimpan
    expect(dataBaris($dataset))->toEqual([
        2 => ['nip' => '00123', 'nama_lengkap' => 'Siti', 'birth_date' => '1990-01-01', 'jumlah_tanggungan' => '2', 'nomor_bpjs_kesehatan' => 'BPJS-1'],
        4 => ['nip' => '9X00002ZZ', 'nama_lengkap' => 'Budi', 'birth_date' => '1985-12-31', 'jumlah_tanggungan' => '0', 'nomor_bpjs_kesehatan' => null],
    ]);

    // Kolom baru: sensitif, belum ditinjau, asal dataset, dikenali lewat nama & header, tanpa paket (BR-023, BR-026)
    $baru = MasterKolom::where('kode', 'nomor_bpjs_kesehatan')->sole();
    expect($baru->klasifikasi)->toBe('sensitif')
        ->and($baru->klasifikasi_ditinjau)->toBeFalse()
        ->and($baru->kategori)->toBe('payroll')
        ->and($baru->dibuat_dari_dataset_id)->toBe($dataset->id)
        ->and($baru->urutan)->toBe(6)
        ->and($baru->alias()->pluck('nama')->sort()->values()->all())->toBe(['Nomor BPJS', 'Nomor BPJS Kesehatan'])
        ->and($baru->paket()->count())->toBe(0);

    $dataset->refresh();
    expect($dataset->diimpor_pada)->not->toBeNull()
        ->and(Storage::disk('local')->exists($dataset->path_file_sementara))->toBeTrue();

    $log = AuditLog::where('action', 'dataset_diimpor')->sole();
    expect($log->user_id)->toBe($this->admin->id)
        ->and($log->metadata['jumlah_baris'])->toBe(2)
        ->and($log->metadata['keputusan'])->toBe([
            ['posisi' => 5, 'header' => 'Nomor BPJS', 'aksi' => 'kolom_baru', 'kode' => 'nomor_bpjs_kesehatan'],
            ['posisi' => 6, 'header' => 'Catatan Internal', 'aksi' => 'abaikan', 'kode' => null],
        ])
        ->and(json_encode($log->metadata))->not->toContain('00123')->not->toContain('Siti')
        ->and(AuditLog::where('action', 'kolom_dibuat')->sole()->metadata['dari_dataset'])->toBe($dataset->id);
});

test('alias: header lama dikenali sebagai kolom yang ada dan tidak lagi dianggap hilang', function () {
    $dataset = draftDari(['NIP', 'Tgl Masuk'], [['9X00001ZZ', '01/07/2015']]);
    expect(collect($dataset->kolom_hilang)->pluck('kode'))->toContain('tanggal_masuk');

    impor($dataset, [['posisi' => 2, 'aksi' => 'alias', 'master_kolom_id' => $this->masuk->id]])
        ->assertOk()
        ->assertJsonPath('pemetaan.1.status_pemetaan', 'alias')
        ->assertJsonPath('pemetaan.1.master_kolom.kode', 'tanggal_masuk');

    expect(dataBaris($dataset)[2])->toEqual(['nip' => '9X00001ZZ', 'tanggal_masuk' => '2015-07-01'])
        ->and(collect($dataset->fresh()->kolom_hilang)->pluck('kode'))->not->toContain('tanggal_masuk')
        ->and(MasterKolomAlias::where('nama', 'Tgl Masuk')->sole())
        ->master_kolom_id->toBe($this->masuk->id)
        ->sumber->toBe('unggahan');
});

test('impor tidak memperketat batas waktu proses yang tanpa batas (CLI/test)', function () {
    $dataset = draftDari(['NIP'], [['9X00001ZZ']]);
    $sebelum = ini_get('max_execution_time');

    impor($dataset)->assertOk();

    // set_time_limit berlaku untuk sisa proses; di test memutus seluruh suite setelah 120 detik
    expect(ini_get('max_execution_time'))->toBe($sebelum);
});

test('kolom nonaktif di file tidak diimpor (BR-024)', function () {
    $dataset = draftDari(['NIP', 'Nama Lengkap'], [['9X00001ZZ', 'Siti']]);
    $this->nama->update(['is_active' => false]);
    $dataset->kolom()->where('posisi', 2)->update(['status_pemetaan' => 'nonaktif']);

    impor($dataset)->assertOk();

    expect(dataBaris($dataset)[2])->toBe(['nip' => '9X00001ZZ']);
});

test('header baru tanpa keputusan → 422 PEMETAAN_BELUM_LENGKAP, tidak ada yang berubah (TEST-055, AC-041-1)', function () {
    $dataset = draftDari(['NIP', 'Kolom A', 'Kolom B'], [['9X00001ZZ', 'a', 'b']]);

    impor($dataset, [['posisi' => 2, 'aksi' => 'kolom_baru']])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'PEMETAAN_BELUM_LENGKAP')
        ->assertJsonPath('header', [['posisi' => 3, 'header_asli' => 'Kolom B']]);

    expect($dataset->fresh()->status)->toBe('draft')
        ->and(MasterKolom::where('nama', 'Kolom A')->exists())->toBeFalse()
        ->and(DatasetBaris::count())->toBe(0);
});

test('keputusan tidak sah ditolak sebelum impor (TEST-057, AC-041-3)', function (Closure $keputusan, string $field) {
    $dataset = draftDari(['NIP', 'Birth date', 'Tgl Lahir', 'Kolom X'], [['9X00001ZZ', 32874, 32874, 'x']]);

    impor($dataset, $keputusan($this))->assertUnprocessable()->assertJsonValidationErrors($field);

    expect($dataset->fresh()->status)->toBe('draft')->and(MasterKolomAlias::where('nama', 'Tgl Lahir')->exists())->toBeFalse();
})->with([
    'alias ke kolom yang juga ada di file' => [fn ($t) => [
        ['posisi' => 3, 'aksi' => 'alias', 'master_kolom_id' => $t->lahir->id],
        ['posisi' => 4, 'aksi' => 'abaikan'],
    ], 'keputusan.0.master_kolom_id'],
    'dua header dijadikan alias kolom yang sama' => [fn ($t) => [
        ['posisi' => 3, 'aksi' => 'alias', 'master_kolom_id' => $t->masuk->id],
        ['posisi' => 4, 'aksi' => 'alias', 'master_kolom_id' => $t->masuk->id],
    ], 'keputusan.1.master_kolom_id'],
    'alias ke kolom nonaktif' => [function ($t) {
        $t->masuk->update(['is_active' => false]);

        return [['posisi' => 3, 'aksi' => 'alias', 'master_kolom_id' => $t->masuk->id], ['posisi' => 4, 'aksi' => 'abaikan']];
    }, 'keputusan.0.master_kolom_id'],
    'keputusan untuk header yang sudah dikenal' => [fn ($t) => [
        ['posisi' => 1, 'aksi' => 'abaikan'], ['posisi' => 3, 'aksi' => 'abaikan'], ['posisi' => 4, 'aksi' => 'abaikan'],
    ], 'keputusan.0.posisi'],
    'nama kolom baru sudah dipakai' => [fn ($t) => [
        ['posisi' => 3, 'aksi' => 'kolom_baru', 'nama' => 'nama  lengkap'], ['posisi' => 4, 'aksi' => 'abaikan'],
    ], 'keputusan.0.nama'],
    'dua kolom baru bernama sama' => [fn ($t) => [
        ['posisi' => 3, 'aksi' => 'kolom_baru', 'nama' => 'Kolom Sama'], ['posisi' => 4, 'aksi' => 'kolom_baru', 'nama' => 'kolom sama'],
    ], 'keputusan.1.nama'],
    'aksi tidak dikenal' => [fn ($t) => [['posisi' => 3, 'aksi' => 'hapus'], ['posisi' => 4, 'aksi' => 'abaikan']], 'keputusan.0.aksi'],
]);

test('ringkasan validasi: NIP kosong & duplikat, tanggal tidak valid, presisi angka; impor tetap siap (TEST-062, AC-042-4)', function () {
    $dataset = draftDari(['NIP', 'Birth date', 'Jumlah Tanggungan'], [
        ['9X00001ZZ', 32874, 1],
        ['9X00001ZZ', '-', 2],
        [null, 'belum ada', 3201234567890001],
        ['9X00003ZZ', '31/02/1990', 1],
    ]);

    impor($dataset)
        ->assertOk()
        ->assertJsonPath('status', 'siap')
        ->assertJsonPath('ringkasan_validasi', [
            'jumlah_baris' => 4,
            'baris_kosong_dilewati' => 0,
            'nip_kosong' => ['jumlah' => 1, 'baris' => [4]],
            'nip_duplikat' => ['jumlah' => 2, 'contoh' => [['nip' => '9X00001ZZ', 'baris' => [2, 3]]]],
            'tanggal_tidak_valid' => ['birth_date' => ['jumlah' => 3, 'baris' => [3, 4, 5]]],
            'angka_presisi_hilang' => ['jumlah_tanggungan' => 1],
        ]);

    // Nilai tanggal yang tidak terbaca tetap disimpan apa adanya
    expect(dataBaris($dataset)[3]['birth_date'])->toBe('-');

    // Audit hanya jumlah, tanpa NIP
    $audit = AuditLog::where('action', 'dataset_diimpor')->sole()->metadata['ringkasan_validasi'];
    expect($audit)->toEqual([
        'jumlah_baris' => 4, 'baris_kosong_dilewati' => 0, 'nip_kosong' => 1, 'nip_duplikat' => 2,
        'tanggal_tidak_valid' => ['birth_date' => 3], 'angka_presisi_hilang' => ['jumlah_tanggungan' => 1],
    ]);
});

test('baris dibaca per chunk dengan nomor baris yang tepat, termasuk baris kosong di batas chunk', function () {
    serviceUji(ukuranChunk: 2);
    $dataset = draftDari(['NIP'], [['9X00001ZZ'], [null], ['   '], ['9X00004ZZ'], ['9X00005ZZ']]);

    impor($dataset)->assertOk()->assertJsonPath('jumlah_baris', 3);

    expect(array_keys(dataBaris($dataset)))->toBe([2, 5, 6])
        ->and($dataset->fresh()->ringkasan_validasi['baris_kosong_dilewati'])->toBe(2);
});

test('error di tengah impor membatalkan semuanya; impor ulang berhasil (TEST-063, AC-042-5, EC-19)', function () {
    $folderTemp = config('excel.temporary_files.local_path');
    $sisaTemp = glob($folderTemp.'/*') ?: [];
    $dataset = draftDari(['NIP', 'Kolom Baru X'], array_map(fn ($i) => ["9X0000{$i}ZZ", "x{$i}"], range(1, 7)));
    $keputusan = [['posisi' => 2, 'aksi' => 'kolom_baru']];
    $jumlahKolom = MasterKolom::count();

    serviceUji(ukuranChunk: 2, gagalDiChunk: 3);
    $response = impor($dataset, $keputusan)
        ->assertUnprocessable()
        ->assertJsonPath('code', 'IMPOR_GAGAL')
        ->assertJsonPath('baris', 7);
    expect($response->json('message'))->toContain('baris 7');

    $dataset->refresh();
    expect($dataset->status)->toBe('draft')
        ->and($dataset->jumlah_baris)->toBeNull()
        ->and(DatasetBaris::count())->toBe(0)
        ->and(MasterKolom::count())->toBe($jumlahKolom)
        ->and(MasterKolomAlias::where('nama', 'Kolom Baru X')->exists())->toBeFalse()
        ->and($dataset->kolom()->where('posisi', 2)->value('status_pemetaan'))->toBe('baru')
        ->and(AuditLog::whereIn('action', ['dataset_diimpor', 'kolom_dibuat'])->count())->toBe(0)
        ->and(glob($folderTemp.'/*') ?: [])->toBe($sisaTemp);

    serviceUji(ukuranChunk: 2);
    impor($dataset, $keputusan)->assertOk()->assertJsonPath('jumlah_baris', 7);
    expect(DatasetBaris::count())->toBe(7);
});

test('impor bersamaan: yang kedua langsung 409 SEDANG_DIPROSES (TEST-064, AC-042-6)', function () {
    // Proses lain memegang lock baris dataset, seperti impor yang sedang berjalan
    KoneksiKedua::datasetTerkunci('draft', function (string $id) {
        $mulai = microtime(true);

        $this->postJson("/api/dataset/{$id}/impor", ['keputusan' => []])
            ->assertConflict()
            ->assertJsonPath('code', 'SEDANG_DIPROSES');

        // NOWAIT: ditolak seketika, tidak menunggu impor pertama selesai
        expect(microtime(true) - $mulai)->toBeLessThan(2);
    });
});

test('hanya dataset draft dengan file sementara yang bisa diimpor', function (Closure $siapkan, string $kode) {
    $dataset = draftDari(['NIP'], [['9X00001ZZ']]);
    $siapkan($dataset);

    impor($dataset)->assertConflict()->assertJsonPath('code', $kode);
})->with([
    'sudah siap' => [fn (Dataset $d) => Dataset::whereKey($d->id)->update(['status' => 'siap']), 'STATUS_TIDAK_SESUAI'],
    'sudah dibatalkan' => [fn (Dataset $d) => Dataset::whereKey($d->id)->update(['status' => 'dibatalkan']), 'STATUS_TIDAK_SESUAI'],
    'file sementara hilang' => [fn (Dataset $d) => Storage::disk('local')->delete($d->path_file_sementara), 'FILE_SEMENTARA_HILANG'],
]);

test('file yang barisnya hanya berisi spasi → 422 FILE_KOSONG saat impor', function () {
    $dataset = draftDari(['NIP', 'Nama Lengkap'], [['  ', ' '], [' ', '']]);

    impor($dataset)->assertUnprocessable()->assertJsonPath('code', 'FILE_KOSONG');

    expect($dataset->fresh()->status)->toBe('draft');
});

test('hanya Admin HR yang boleh mengimpor', function () {
    $dataset = draftDari(['NIP'], [['9X00001ZZ']]);
    $this->actingAs(User::factory()->pimpinan()->create());

    impor($dataset)->assertForbidden();
    expect($dataset->fresh()->status)->toBe('draft');
});

// v3: unggah hanya membaca header; isi data diperiksa saat impor
test('isi file yang tidak sah ditolak saat impor, dataset tetap draft', function (array $header, array $baris, string $kode, ?string $rincian) {
    $dataset = draftDari($header, $baris);

    $response = impor($dataset)->assertUnprocessable()->assertJsonPath('code', $kode);
    if ($rincian !== null) {
        expect($response->json('errors.file.0'))->toBe($rincian);
    }

    expect($dataset->fresh()->status)->toBe('draft')
        ->and(DatasetBaris::count())->toBe(0);
})->with([
    'hanya header tanpa data' => [['NIP', 'Nama Lengkap'], [], 'FILE_KOSONG', null],
    'kolom tanpa header tetapi berisi data' => [
        ['NIP', null, 'Nama Lengkap'], [['9X00001ZZ', 'isi', 'A']], 'HEADER_KOSONG', 'Kolom tanpa header tetapi berisi data: B',
    ],
    'data di kanan header terakhir' => [
        ['NIP', 'Nama Lengkap'], [['9X00001ZZ', 'A'], ['9X00002ZZ', 'B', null, 'isi']], 'HEADER_KOSONG', 'Kolom tanpa header tetapi berisi data: D',
    ],
]);

test('lebih dari 20.000 baris data ditolak saat impor', function () {
    $dataset = draftDari(['NIP'], array_map(fn ($i) => ["9X{$i}ZZ"], range(1, 20001)));

    $response = impor($dataset)->assertUnprocessable()->assertJsonPath('code', 'MELEBIHI_BATAS');

    expect($response->json('errors.file.0'))->toBe('Jumlah baris data melebihi 20.000 baris.')
        ->and(DatasetBaris::count())->toBe(0);
});
