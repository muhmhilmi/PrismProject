<?php

use App\Models\AuditLog;
use App\Models\Dataset;
use App\Models\DatasetKolom;
use App\Models\MasterKolom;
use App\Models\User;
use App\Services\HasilPencocokanHeader;
use App\Services\HeaderMatcher;
use Database\Seeders\MasterKolomSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ExcelFixture;

beforeEach(function () {
    Storage::fake('local');
    $this->seed(MasterKolomSeeder::class);
});

function adminDataset(): User
{
    $admin = User::factory()->adminHr()->create();
    test()->actingAs($admin);

    return $admin;
}

function unggah(UploadedFile $file, array $data = [])
{
    return test()->post('/api/dataset', ['judul' => 'Data Pegawai Oktober 2026', 'periode' => '2026-10', 'file' => $file, ...$data], [
        'Accept' => 'application/json',
    ]);
}

// File pegawai dummy dari Master Kolom, bisa ditambah header di akhir
function filePegawai(array $tanpaKode = [], array $headerTambahan = []): UploadedFile
{
    [$header, $baris] = ExcelFixture::pegawai(3, $tanpaKode);

    return ExcelFixture::unggahan(
        [...$header, ...$headerTambahan],
        array_map(fn (array $isi) => [...$isi, ...array_fill(0, count($headerTambahan), 'isi')], $baris),
    );
}

function fileUnggahanTersimpan(): array
{
    return Storage::disk('local')->allFiles('unggahan');
}

test('unggah file 132 kolom sesuai seed: semua dikenal, tidak ada yang hilang, file disimpan privat (TEST-048, AC-040-1)', function () {
    $admin = adminDataset();
    $file = filePegawai();

    $response = unggah($file, ['judul' => '  Data Pegawai Oktober 2026  '])
        ->assertCreated()
        ->assertJsonPath('judul', 'Data Pegawai Oktober 2026')
        ->assertJsonPath('periode', '2026-10')
        ->assertJsonPath('status', 'draft')
        ->assertJsonPath('nama_file_asli', 'data-pegawai.xlsx')
        ->assertJsonPath('jumlah_kolom_file', 132)
        ->assertJsonPath('jumlah_baris', null)
        ->assertJsonPath('pemetaan.1.header_asli', 'NIP')
        ->assertJsonPath('pemetaan.1.master_kolom.kode', 'nip')
        ->assertJsonPath('kolom_hilang', [])
        ->assertJsonPath('peringatan', [])
        ->assertJsonPath('diunggah_oleh.id', $admin->id);

    expect(collect($response->json('pemetaan'))->pluck('status_pemetaan')->unique()->all())->toBe(['dikenal']);

    $dataset = Dataset::sole();
    expect($dataset->path_file_sementara)->toBe("unggahan/{$dataset->id}.xlsx")
        ->and(fileUnggahanTersimpan())->toBe(["unggahan/{$dataset->id}.xlsx"])
        ->and($dataset->hash_file)->toBe(hash_file('sha256', $file->getPathname()))
        ->and($dataset->ukuran_file)->toBe($file->getSize())
        ->and($dataset->periode->toDateString())->toBe('2026-10-01')
        ->and($dataset->baris()->count())->toBe(0)
        ->and(DatasetKolom::count())->toBe(132);

    $log = AuditLog::where('action', 'dataset_diunggah')->sole();
    expect($log->user_id)->toBe($admin->id)
        ->and($log->object_id)->toBe($dataset->id)
        ->and($log->metadata)->toMatchArray([
            'periode' => '2026-10',
            'nama_file_asli' => 'data-pegawai.xlsx',
            'hash_file' => $dataset->hash_file,
            'jumlah_kolom' => ['dikenal' => 132, 'baru' => 0, 'nonaktif' => 0],
            'jumlah_kolom_hilang' => 0,
        ])
        // Isi file tidak pernah masuk audit (NFR-PR04)
        ->and(json_encode($log->metadata))->not->toContain('9X00001ZZ');
});

test('header tambahan berstatus baru (TEST-049, AC-040-2)', function () {
    adminDataset();

    unggah(filePegawai(headerTambahan: ['Kolom Baru X']))
        ->assertCreated()
        ->assertJsonPath('jumlah_kolom_file', 133)
        ->assertJsonPath('pemetaan.132', [
            // v2: kolom baru membawa saran klasifikasi dari nama header (FR-110)
            'posisi' => 133, 'header_asli' => 'Kolom Baru X', 'status_pemetaan' => 'baru', 'saran_klasifikasi' => 'sensitif', 'saran_kolom' => null, 'master_kolom' => null,
        ]);
});

test('kolom aktif yang tidak ada di file tercantum di kolom_hilang; kolom nonaktif berstatus nonaktif (TEST-050, AC-040-3)', function () {
    adminDataset();
    MasterKolom::where('kode', 'agama')->update(['is_active' => false]);
    $golonganDarah = MasterKolom::where('kode', 'golongan_darah')->sole();

    // pegawai() hanya memakai kolom aktif, jadi "Agama" ditambahkan manual
    $response = unggah(filePegawai(['golongan_darah'], ['Agama']))
        ->assertCreated()
        ->assertJsonPath('kolom_hilang', [['id' => $golonganDarah->id, 'kode' => 'golongan_darah', 'nama' => 'Golongan Darah']]);

    expect(collect($response->json('pemetaan'))->firstWhere('header_asli', 'Agama')['status_pemetaan'])->toBe('nonaktif')
        // JSONB tidak menjaga urutan key, jadi dibandingkan tanpa urutan
        ->and(Dataset::sole()->kolom_hilang)->toEqual([['master_kolom_id' => $golonganDarah->id, 'kode' => 'golongan_darah', 'nama' => 'Golongan Darah']]);
});

// v3: unggah hanya membaca baris header setiap sheet (cepat untuk puluhan sheet); isi data —
// file kosong, data di kolom tanpa header, jumlah baris — diperiksa saat impor (DatasetImporTest)
test('file yang ditolak tidak membuat dataset dan tidak tertinggal di server', function (Closure $buatFile, string $kode, ?string $rincian) {
    adminDataset();

    $response = unggah($buatFile())->assertUnprocessable()->assertJsonPath('code', $kode);
    if ($rincian !== null) {
        expect($response->json('errors.file.0'))->toBe($rincian);
    }

    expect(Dataset::count())->toBe(0)
        ->and(DatasetKolom::count())->toBe(0)
        ->and(AuditLog::count())->toBe(0)
        ->and(fileUnggahanTersimpan())->toBe([]);
})->with([
    'header duplikat (TEST-051, AC-040-4)' => [
        fn () => ExcelFixture::unggahan(['NIP', 'Nama Lengkap', 'nip '], [['9X00001ZZ', 'A', '9X00001ZZ']]),
        'HEADER_DUPLIKAT', 'Header duplikat: NIP, nip (kolom A, C)',
    ],
    'tanpa NIP (TEST-053, AC-040-6)' => [
        fn () => ExcelFixture::unggahan(['Nama Lengkap', 'Kota'], [['A', 'B']]),
        'KOLOM_NIP_TIDAK_ADA', null,
    ],
    'lebih dari 300 kolom' => [
        fn () => ExcelFixture::unggahan(['NIP', ...array_map(fn ($i) => "Kolom {$i}", range(1, 300))], [['9X00001ZZ']]),
        'MELEBIHI_BATAS', 'Jumlah kolom melebihi 300 kolom.',
    ],
    'header lebih dari 255 karakter' => [
        fn () => ExcelFixture::unggahan(['NIP', str_repeat('a', 256)], [['9X00001ZZ', 'x']]),
        'MELEBIHI_BATAS', 'Header lebih dari 255 karakter di kolom B.',
    ],
    'xlsx rusak (EC-20)' => [function () {
        $file = ExcelFixture::unggahan(['NIP'], [['9X00001ZZ']]);
        $zip = new ZipArchive;
        $zip->open($file->getPathname());
        $zip->addFromString('xl/worksheets/sheet1.xml', '<rusak');
        $zip->close();

        return $file;
    }, 'FILE_TIDAK_VALID', null],
]);

test('kolom tanpa header yang seluruhnya kosong diabaikan diam-diam (BR-035)', function () {
    adminDataset();

    unggah(ExcelFixture::unggahan(['NIP', null, 'Kota'], [['9X00001ZZ', null, 'Bogor']]))
        ->assertCreated()
        ->assertJsonPath('jumlah_kolom_file', 2)
        ->assertJsonPath('pemetaan.*.posisi', [1, 3]);
});

test('hanya file .xlsx yang diterima (TEST-052, AC-040-5)', function (Closure $buatFile) {
    adminDataset();

    unggah($buatFile())
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['file' => 'File harus berformat Excel .xlsx']);

    expect(Dataset::count())->toBe(0)->and(fileUnggahanTersimpan())->toBe([]);
})->with([
    'csv' => fn () => ExcelFixture::fileMentah("NIP,Nama\n9X00001ZZ,A\n", 'pegawai.csv'),
    'xls lama' => fn () => ExcelFixture::fileMentah(hex2bin('D0CF11E0A1B11AE1').str_repeat("\0", 1024), 'pegawai.xls'),
    'csv diganti nama .xlsx' => fn () => ExcelFixture::fileMentah("NIP,Nama\n9X00001ZZ,A\n", 'pegawai.xlsx'),
    'xls lama diganti nama .xlsx' => fn () => ExcelFixture::fileMentah(hex2bin('D0CF11E0A1B11AE1').str_repeat("\0", 1024), 'pegawai.xlsx'),
    'xlsx diganti nama .xlsm' => fn () => new UploadedFile(ExcelFixture::buat(['NIP'], [['9X00001ZZ']]), 'pegawai.xlsm', null, null, true),
]);

test('file identik dengan dataset lain memberi peringatan, kecuali dataset itu dibatalkan (TEST-054, AC-040-7)', function () {
    adminDataset();
    $path = ExcelFixture::buat(['NIP'], [['9X00001ZZ']]);
    $file = fn () => new UploadedFile($path, 'pegawai.xlsx', null, null, true);

    $pertama = unggah($file())->assertCreated()->assertJsonPath('peringatan', [])->json('id');

    unggah($file(), ['periode' => '2026-11'])
        ->assertCreated()
        ->assertJsonPath('peringatan', [['code' => 'FILE_PERNAH_DIUNGGAH', 'dataset_id' => $pertama, 'judul' => 'Data Pegawai Oktober 2026']]);

    Dataset::query()->update(['status' => 'dibatalkan']);
    unggah($file())->assertCreated()->assertJsonPath('peringatan', []);
});

test('nama file asli disimpan tanpa folder dan karakter kontrol', function () {
    adminDataset();
    $file = new UploadedFile(ExcelFixture::buat(['NIP'], [['9X00001ZZ']]), "..\\..\\data\x07 okt.xlsx", null, null, true);

    unggah($file)->assertCreated()->assertJsonPath('nama_file_asli', 'data okt.xlsx');
});

test('data request tidak valid ditolak sebelum file dibaca', function (array $data, string $field, string $pesan) {
    adminDataset();

    unggah(ExcelFixture::unggahan(['NIP'], [['9X00001ZZ']]), $data)
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$field => $pesan]);

    expect(fileUnggahanTersimpan())->toBe([]);
})->with([
    'judul kosong' => [['judul' => '   '], 'judul', 'judul wajib diisi'],
    'periode salah format' => [['periode' => '10-2026'], 'periode', 'Periode harus berformat tahun-bulan'],
]);

test('file yang gagal diterima PHP dijelaskan penyebabnya, bukan sekadar "gagal diunggah"', function (int $kodeError, string $pesan) {
    adminDataset();
    // Meniru $_FILES saat PHP menolak unggahan: file ada tetapi berstatus error
    $file = new UploadedFile(ExcelFixture::buat(['NIP'], [['9X00001ZZ']]), 'pegawai.xlsx', null, $kodeError, true);

    unggah($file)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['file' => $pesan]);

    expect(Dataset::count())->toBe(0)->and(fileUnggahanTersimpan())->toBe([]);
})->with([
    'melebihi upload_max_filesize' => [UPLOAD_ERR_INI_SIZE, 'melebihi batas unggah PHP ('.ini_get('upload_max_filesize').')'],
    'folder temp penuh' => [UPLOAD_ERR_CANT_WRITE, 'folder temp penuh atau tidak dapat ditulis'],
    'tanpa folder temp' => [UPLOAD_ERR_NO_TMP_DIR, 'folder temp penuh atau tidak dapat ditulis'],
    'koneksi terputus' => [UPLOAD_ERR_PARTIAL, 'terkirim sebagian'],
]);

test('kegagalan saat menyimpan ke database tidak meninggalkan file maupun dataset setengah jadi', function () {
    adminDataset();
    $nip = MasterKolom::where('kode', 'nip')->sole();
    // Status pemetaan yang tidak sah ditolak CHECK constraint di tengah transaksi
    $this->mock(HeaderMatcher::class)->shouldReceive('cocokkan')->andReturn(new HasilPencocokanHeader(
        pemetaan: [['posisi' => 1, 'header_asli' => 'NIP', 'status_pemetaan' => 'rusak', 'master_kolom' => $nip]],
        headerKosong: [],
        duplikat: [],
        adaNip: true,
        kolomHilang: MasterKolom::query()->whereRaw('false')->get(),
    ));

    unggah(ExcelFixture::unggahan(['NIP'], [['9X00001ZZ']]))->assertServerError();

    expect(Dataset::count())->toBe(0)
        ->and(AuditLog::count())->toBe(0)
        ->and(fileUnggahanTersimpan())->toBe([]);
});

test('hanya Admin HR yang boleh mengunggah', function (Closure $buatUser) {
    $this->actingAs($buatUser());

    unggah(ExcelFixture::unggahan(['NIP'], [['9X00001ZZ']]))->assertForbidden();
    expect(fileUnggahanTersimpan())->toBe([]);
})->with([
    'pimpinan' => fn () => User::factory()->pimpinan()->create(),
    'PIC divisi' => fn () => User::factory()->create(),
]);

test('unggah dibatasi 10 kali per menit per pengguna', function () {
    adminDataset();

    foreach (range(1, 10) as $_) {
        $this->postJson('/api/dataset')->assertUnprocessable();
    }

    $this->postJson('/api/dataset')->assertTooManyRequests();
});
