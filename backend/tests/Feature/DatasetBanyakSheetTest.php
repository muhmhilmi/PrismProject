<?php

use App\Jobs\ImporDatasetJob;
use App\Models\AuditLog;
use App\Models\Dataset;
use App\Models\DatasetBaris;
use App\Models\Distribusi;
use App\Models\Divisi;
use App\Models\Lembar;
use App\Models\MasterKolom;
use App\Models\MasterKolomAlias;
use App\Models\PaketKolom;
use App\Models\PemberianAkses;
use App\Models\User;
use App\Services\EksporDistribusiService;
use App\Services\ProgresImpor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Support\ExcelFixture;
use Tests\Support\PenandaUji;

// v3: satu file bulanan berisi banyak sheet; setiap sheet adalah jenis data tersendiri
beforeEach(function () {
    Storage::fake('local');

    $kolom = fn (string $nama, array $atribut = []) => tap(
        MasterKolom::factory()->create(['nama' => $nama, 'kode' => MasterKolom::kodeUnikDari($nama), 'tipe_data' => 'teks', ...$atribut]),
        fn (MasterKolom $k) => MasterKolomAlias::create(['master_kolom_id' => $k->id, 'nama' => $nama, 'sumber' => 'seed']),
    );
    $kolom('NIP', ['is_kunci' => true, 'urutan' => 1]);
    $kolom('Nama Lengkap', ['urutan' => 2]);

    $this->actingAs(User::factory()->adminHr()->create());
});

function unggahBanyak(UploadedFile $file)
{
    return test()->post('/api/dataset', ['judul' => 'Data Bulanan Oktober 2026', 'periode' => '2026-10', 'file' => $file], ['Accept' => 'application/json']);
}

function fileBulanan(string $namaDiklat = 'Riwayat Diklat', array $headerDiklat = ['NIP', 'Nama Diklat', 'Tanggal Mulai']): UploadedFile
{
    return ExcelFixture::banyakSheet([
        'Data Pegawai' => [['NIP', 'Nama Lengkap'], [['9X00001ZZ', 'Siti'], ['9X00002ZZ', 'Budi'], ['9X00003ZZ', 'Ani']]],
        // Isi kolom ke-4 hanya bila header-nya ada (data tanpa header ditolak)
        $namaDiklat => [$headerDiklat, array_map(fn (array $baris) => array_slice($baris, 0, count($headerDiklat)), [
            ['9X00001ZZ', 'K3 Dasar', new DateTimeImmutable('2026-03-02'), 'x'],
            ['9X00001ZZ', 'Manajemen Risiko', new DateTimeImmutable('2026-05-11'), 'y'],
            ['9X00002ZZ', 'K3 Dasar', new DateTimeImmutable('2026-03-02'), 'z'],
        ])],
        'Referensi Kode' => [['Kode', 'Uraian'], [['A1', 'Satu']]],
        'Catatan' => [[]],
    ]);
}

test('unggah mengenali jenis data setiap sheet dari namanya; sheet tanpa header diabaikan', function () {
    unggahBanyak(fileBulanan())
        ->assertCreated()
        ->assertJsonPath('lembar.*.nama_sheet', ['Data Pegawai', 'Riwayat Diklat', 'Referensi Kode', 'Catatan'])
        ->assertJsonPath('lembar.*.status_pemetaan', ['dikenal', 'baru', 'baru', 'abaikan'])
        ->assertJsonPath('lembar.0.lembar.is_utama', true)
        ->assertJsonPath('lembar.1.pemetaan.*.status_pemetaan', ['baru', 'baru', 'baru'])
        // Kompatibel v2: pemetaan & jumlah kolom tingkat atas = sheet data pokok
        ->assertJsonPath('jumlah_kolom_file', 2)
        ->assertJsonPath('pemetaan.*.header_asli', ['NIP', 'Nama Lengkap']);

    expect(Dataset::sole()->lembar()->count())->toBe(4);
});

test('sheet baru wajib diputuskan sebelum impor', function () {
    unggahBanyak(fileBulanan())->assertCreated();

    test()->postJson('/api/dataset/'.Dataset::sole()->id.'/impor', ['keputusan' => []])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'PEMETAAN_LEMBAR_BELUM_LENGKAP')
        ->assertJsonPath('sheet.*.nama_sheet', ['Riwayat Diklat', 'Referensi Kode']);

    expect(Lembar::count())->toBe(1)->and(DatasetBaris::count())->toBe(0);
});

test('jenis data baru: kolom dibuat sensitif di jenis data itu, NIP dikenali, baris disimpan per sheet', function () {
    unggahBanyak(fileBulanan())->assertCreated();
    $dataset = Dataset::sole();

    test()->postJson("/api/dataset/{$dataset->id}/impor", [
        'keputusan' => [],
        'keputusan_lembar' => [
            ['posisi' => 2, 'aksi' => 'lembar_baru'],
            ['posisi' => 3, 'aksi' => 'abaikan'],
        ],
    ])->assertOk()
        ->assertJsonPath('status', 'siap')
        ->assertJsonPath('jumlah_baris', 3)
        ->assertJsonPath('lembar.1.status_pemetaan', 'lembar_baru')
        ->assertJsonPath('lembar.1.jumlah_baris', 3)
        ->assertJsonPath('lembar.1.lembar.ada_nip', true)
        ->assertJsonPath('lembar.2.status_pemetaan', 'abaikan');

    $diklat = Lembar::where('kode', 'riwayat_diklat')->sole();
    expect($diklat->nama)->toBe('Riwayat Diklat')
        ->and($diklat->is_utama)->toBeFalse()
        ->and($diklat->kolom()->orderBy('id')->pluck('kode')->all())->toBe(['riwayat_diklat__nip', 'riwayat_diklat__nama_diklat', 'riwayat_diklat__tanggal_mulai'])
        ->and($diklat->kolom()->pluck('klasifikasi')->unique()->all())->toBe(['sensitif'])
        ->and($diklat->kolomKunci->kode)->toBe('riwayat_diklat__nip');

    $baris = DatasetBaris::where('lembar_id', $diklat->id)->orderBy('nomor_baris')->get();
    expect($baris)->toHaveCount(3)
        ->and($baris->pluck('nip')->all())->toBe(['9X00001ZZ', '9X00001ZZ', '9X00002ZZ'])
        // Sel tanggal Excel asli → Y-m-d
        ->and($baris[0]->data)->toBe(['riwayat_diklat__nip' => '9X00001ZZ', 'riwayat_diklat__nama_diklat' => 'K3 Dasar', 'riwayat_diklat__tanggal_mulai' => '2026-03-02'])
        ->and(DatasetBaris::where('lembar_id', Lembar::utamaId())->count())->toBe(3)
        ->and(DatasetBaris::count())->toBe(6);

    expect(AuditLog::where('action', 'lembar_dibuat')->sole()->metadata)->toMatchArray(['kode' => 'riwayat_diklat'])
        ->and(AuditLog::where('action', 'dataset_diimpor')->sole()->metadata['keputusan_sheet'])->toBe([
            ['sheet' => 'Riwayat Diklat', 'aksi' => 'lembar_baru', 'lembar' => 'riwayat_diklat'],
            ['sheet' => 'Referensi Kode', 'aksi' => 'abaikan', 'lembar' => null],
        ]);
});

test('bulan berikutnya: sheet dikenali dari nama; nama sheet lain bisa disamakan dengan jenis data yang ada', function () {
    unggahBanyak(fileBulanan())->assertCreated();
    test()->postJson('/api/dataset/'.Dataset::sole()->id.'/impor', ['keputusan' => [], 'keputusan_lembar' => [
        ['posisi' => 2, 'aksi' => 'lembar_baru'], ['posisi' => 3, 'aksi' => 'abaikan'],
    ]])->assertOk();
    $diklat = Lembar::where('kode', 'riwayat_diklat')->sole();

    // Nama sheet sama: langsung dikenal, header dicocokkan dengan kolom jenis data itu
    $kedua = unggahBanyak(fileBulanan())->assertCreated()
        ->assertJsonPath('lembar.1.status_pemetaan', 'dikenal')
        ->assertJsonPath('lembar.1.pemetaan.*.status_pemetaan', ['dikenal', 'dikenal', 'dikenal']);

    // Nama sheet berubah + satu header baru: disamakan, header baru otomatis jadi kolom baru
    $ketiga = unggahBanyak(fileBulanan('Diklat', ['NIP', 'Nama Diklat', 'Tanggal Mulai', 'Penyelenggara']))->assertCreated()
        ->assertJsonPath('lembar.1.status_pemetaan', 'baru');
    test()->postJson('/api/dataset/'.$ketiga->json('id').'/impor', ['keputusan' => [], 'keputusan_lembar' => [
        ['posisi' => 2, 'aksi' => 'alias', 'lembar_id' => $diklat->id], ['posisi' => 3, 'aksi' => 'abaikan'],
    ]])->assertOk()
        ->assertJsonPath('lembar.1.status_pemetaan', 'alias')
        ->assertJsonPath('lembar.1.pemetaan.*.status_pemetaan', ['dikenal', 'dikenal', 'dikenal', 'kolom_baru']);

    expect(Lembar::dariNamaSheet('diklat')?->id)->toBe($diklat->id)
        ->and(MasterKolom::where('lembar_id', $diklat->id)->where('kode', 'riwayat_diklat__penyelenggara')->exists())->toBeTrue()
        ->and($kedua->json('lembar.1.lembar.id'))->toBe($diklat->id);
});

test('header baru di sheet yang dikenal tetap wajib diputuskan, per sheet', function () {
    unggahBanyak(fileBulanan())->assertCreated();
    test()->postJson('/api/dataset/'.Dataset::sole()->id.'/impor', ['keputusan' => [], 'keputusan_lembar' => [
        ['posisi' => 2, 'aksi' => 'lembar_baru'], ['posisi' => 3, 'aksi' => 'abaikan'],
    ]])->assertOk();

    $id = unggahBanyak(fileBulanan(headerDiklat: ['NIP', 'Nama Diklat', 'Tanggal Mulai', 'Biaya']))->assertCreated()->json('id');
    $keputusanLembar = [['posisi' => 3, 'aksi' => 'abaikan']];

    test()->postJson("/api/dataset/{$id}/impor", ['keputusan' => [], 'keputusan_lembar' => $keputusanLembar])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'PEMETAAN_BELUM_LENGKAP')
        ->assertJsonPath('sheet', 'Riwayat Diklat');

    // Alias hanya ke kolom di jenis data yang sama
    test()->postJson("/api/dataset/{$id}/impor", ['keputusan_lembar' => $keputusanLembar, 'keputusan' => [
        ['lembar' => 2, 'posisi' => 4, 'aksi' => 'alias', 'master_kolom_id' => MasterKolom::where('kode', 'nama_lengkap')->value('id')],
    ]])->assertUnprocessable()->assertJsonValidationErrors('keputusan.0.master_kolom_id');

    test()->postJson("/api/dataset/{$id}/impor", ['keputusan_lembar' => $keputusanLembar, 'keputusan' => [
        ['lembar' => 2, 'posisi' => 4, 'aksi' => 'kolom_baru', 'klasifikasi' => 'pribadi'],
    ]])->assertOk();

    expect(MasterKolom::where('kode', 'riwayat_diklat__biaya')->value('klasifikasi'))->toBe('pribadi');
});

test('v5: file tanpa sheet data pokok (mis. hanya LHKPN) bisa diimpor; sheet acuan = sheet pertama', function () {
    unggahBanyak(ExcelFixture::banyakSheet([
        'LHKPN' => [['NIP', 'Tahun Lapor', 'Status Lapor'], [['9X00001ZZ', '2026', 'SUDAH'], ['9X00002ZZ', '2026', 'BELUM']]],
        'Catatan' => [['Keterangan'], [['Dikirim Divisi Kepatuhan']]],
    ]))->assertCreated()->assertJsonPath('pemetaan', []);

    test()->postJson('/api/dataset/'.Dataset::sole()->id.'/impor', ['keputusan' => [], 'keputusan_lembar' => [
        ['posisi' => 1, 'aksi' => 'lembar_baru'], ['posisi' => 2, 'aksi' => 'abaikan'],
    ]])->assertOk()->assertJsonPath('status', 'siap')->assertJsonPath('jumlah_baris', 2);

    $lhkpn = Lembar::firstWhere('kode', 'lhkpn');
    expect(Dataset::sole()->lembar_acuan_id)->toBe($lhkpn->id)
        ->and($lhkpn->kolom_kunci_id)->toBe(MasterKolom::firstWhere('kode', 'lhkpn__nip')->id);

    test()->postJson('/api/dataset/'.Dataset::sole()->id.'/impor', ['keputusan' => []])->assertConflict();
});

test('v5: semua sheet dilewati → ditolak', function () {
    unggahBanyak(ExcelFixture::banyakSheet([
        'Diklat' => [['NIP', 'Nama Diklat'], [['9X00001ZZ', 'K3']]],
        'Mutasi' => [['NIP', 'Unit Baru'], [['9X00001ZZ', 'UIP']]],
    ]))->assertCreated();

    test()->postJson('/api/dataset/'.Dataset::sole()->id.'/impor', ['keputusan' => [], 'keputusan_lembar' => [
        ['posisi' => 1, 'aksi' => 'abaikan'], ['posisi' => 2, 'aksi' => 'abaikan'],
    ]])->assertUnprocessable()->assertJsonPath('code', 'TIDAK_ADA_SHEET_DIIMPOR');
});

test('dua sheet ke jenis data yang sama ditolak', function () {
    unggahBanyak(fileBulanan())->assertCreated();

    test()->postJson('/api/dataset/'.Dataset::sole()->id.'/impor', ['keputusan' => [], 'keputusan_lembar' => [
        ['posisi' => 2, 'aksi' => 'alias', 'lembar_id' => Lembar::utamaId()], ['posisi' => 3, 'aksi' => 'abaikan'],
    ]])->assertUnprocessable()->assertJsonValidationErrors('keputusan_lembar.0.lembar_id');
});

test('file besar diimpor di latar: 202 + antre, worker menyelesaikan dengan audit atas nama pemulai', function () {
    config(['queue.default' => 'database', 'prism.impor_latar_mulai_kb' => 0]);
    Queue::fake();
    $admin = auth()->user();
    unggahBanyak(fileBulanan())->assertCreated();
    $dataset = Dataset::sole();
    $keputusanLembar = [['posisi' => 2, 'aksi' => 'lembar_baru'], ['posisi' => 3, 'aksi' => 'abaikan']];

    test()->postJson("/api/dataset/{$dataset->id}/impor", ['keputusan' => [], 'keputusan_lembar' => $keputusanLembar])
        ->assertAccepted()
        ->assertJsonPath('status', 'draft')
        ->assertJsonPath('impor.status', 'antre');
    // Klik kedua selagi antre
    test()->postJson("/api/dataset/{$dataset->id}/impor", ['keputusan' => [], 'keputusan_lembar' => $keputusanLembar])
        ->assertConflict()->assertJsonPath('code', 'IMPOR_SEDANG_BERJALAN');

    Queue::assertPushed(ImporDatasetJob::class, 1);
    $job = Queue::pushed(ImporDatasetJob::class)->first();
    app()->call([$job, 'handle']);

    $dataset->refresh();
    expect($dataset->status)->toBe('siap')
        ->and($dataset->impor_status)->toBeNull()
        ->and(DatasetBaris::count())->toBe(6)
        ->and(AuditLog::where('action', 'dataset_diimpor')->sole()->user_id)->toBe($admin->id)
        ->and(app(ProgresImpor::class)->baca($dataset->id))->toBeNull();
});

test('impor latar yang gagal dicatat di dataset dan bisa diulang', function () {
    config(['queue.default' => 'database', 'prism.impor_latar_mulai_kb' => 0]);
    Queue::fake();
    unggahBanyak(fileBulanan())->assertCreated();
    $dataset = Dataset::sole();

    // Keputusan sheet tidak lengkap baru ketahuan di worker (kelengkapan diperiksa di dalam lock)
    test()->postJson("/api/dataset/{$dataset->id}/impor", ['keputusan' => [], 'keputusan_lembar' => [['posisi' => 3, 'aksi' => 'abaikan']]])
        ->assertAccepted();
    app()->call([Queue::pushed(ImporDatasetJob::class)->first(), 'handle']);

    test()->getJson("/api/dataset/{$dataset->id}")
        ->assertJsonPath('status', 'draft')
        ->assertJsonPath('impor.status', 'gagal')
        ->assertJsonPath('impor.galat.code', 'PEMETAAN_LEMBAR_BELUM_LENGKAP');

    test()->postJson("/api/dataset/{$dataset->id}/impor", ['keputusan' => [], 'keputusan_lembar' => [
        ['posisi' => 2, 'aksi' => 'lembar_baru'], ['posisi' => 3, 'aksi' => 'abaikan'],
    ]])->assertAccepted()->assertJsonPath('impor.status', 'antre')->assertJsonPath('impor.galat', null);
});

test('progres impor latar terbaca dari request lain', function () {
    unggahBanyak(fileBulanan())->assertCreated();
    $dataset = Dataset::sole();
    Dataset::whereKey($dataset->id)->update(['impor_status' => 'berjalan']);

    app(ProgresImpor::class)->catat($dataset->id, ['sheet' => 'Riwayat Diklat', 'sheet_ke' => 2, 'total_sheet' => 2, 'baris' => 4000]);
    try {
        test()->getJson("/api/dataset/{$dataset->id}")
            ->assertJsonPath('impor.status', 'berjalan')
            ->assertJsonPath('impor.progres.sheet', 'Riwayat Diklat')
            ->assertJsonPath('impor.progres.baris', 4000);
    } finally {
        // Koneksi progres di luar transaksi test
        app(ProgresImpor::class)->hapus($dataset->id);
    }
});

// Impor file bulanan: Riwayat Diklat (ber-NIP) & Referensi Kode (tanpa NIP) menjadi jenis data baru
function datasetBulananTerimpor(): Dataset
{
    unggahBanyak(fileBulanan())->assertCreated();
    $dataset = Dataset::sole();
    test()->postJson("/api/dataset/{$dataset->id}/impor", ['keputusan' => [], 'keputusan_lembar' => [
        ['posisi' => 2, 'aksi' => 'lembar_baru'], ['posisi' => 3, 'aksi' => 'lembar_baru'],
    ]])->assertOk();

    return $dataset;
}

function distribusiBulanan(Dataset $dataset, ?array $filter): Distribusi
{
    $paket = PaketKolom::factory()->create();
    $paket->kolom()->attach(MasterKolom::whereIn('kode', [
        'nip', 'nama_lengkap', 'riwayat_diklat__nip', 'riwayat_diklat__nama_diklat', 'referensi_kode__kode',
    ])->pluck('id'));
    $pemberian = PemberianAkses::factory()->create([
        'divisi_id' => Divisi::factory()->create()->id, 'paket_kolom_id' => $paket->id, 'filter_baris' => $filter,
    ]);

    return Distribusi::factory()->for($pemberian)->create(['dataset_id' => $dataset->id]);
}

test('unduhan: satu sheet per jenis data di paket, urut data pokok dulu', function () {
    $hasil = app(EksporDistribusiService::class)->ekspor(distribusiBulanan(datasetBulananTerimpor(), null), PenandaUji::buat());
    $buku = IOFactory::load($hasil['path']);

    expect($buku->getSheetNames())->toBe(['Data Pegawai', 'Riwayat Diklat', 'Referensi Kode', 'Keterangan'])
        ->and($buku->getSheetByName('Riwayat Diklat')->toArray(null, false, false, false))->toBe([
            ['NIP', 'Nama Diklat'],
            ['9X00001ZZ', 'K3 Dasar'],
            ['9X00001ZZ', 'Manajemen Risiko'],
            ['9X00002ZZ', 'K3 Dasar'],
        ])
        ->and($buku->getSheetByName('Referensi Kode')->toArray(null, false, false, false))->toBe([['Kode'], ['A1']])
        ->and($hasil['jumlah_baris'])->toBe(3)
        ->and(array_column($hasil['lembar'], 'jumlah_baris'))->toBe([3, 3, 1]);
});

test('unduhan: syarat pegawai diteruskan lewat NIP; jenis data tanpa NIP tidak disertakan', function () {
    MasterKolom::where('kode', 'nama_lengkap')->update(['dapat_difilter' => true]);
    $filter = ['atau' => [['label' => null, 'dan' => [['kolom' => 'nama_lengkap', 'operator' => 'sama', 'nilai' => ['siti']]]]]];

    $hasil = app(EksporDistribusiService::class)->ekspor(distribusiBulanan(datasetBulananTerimpor(), $filter), PenandaUji::buat());
    $buku = IOFactory::load($hasil['path']);

    expect($buku->getSheetNames())->toBe(['Data Pegawai', 'Riwayat Diklat', 'Keterangan'])
        ->and($buku->getSheetByName('Data Pegawai')->toArray(null, false, false, false))->toBe([['NIP', 'Nama Lengkap'], ['9X00001ZZ', 'Siti']])
        ->and(array_column($buku->getSheetByName('Riwayat Diklat')->toArray(null, false, false, false), 1))->toBe(['Nama Diklat', 'K3 Dasar', 'Manajemen Risiko'])
        ->and($buku->getSheetByName('Keterangan')->getCell('B9')->getValue())->toBe('Referensi Kode')
        ->and($hasil['lembar_tidak_disertakan'])->toBe(['Referensi Kode'])
        ->and($hasil['jumlah_baris'])->toBe(1);
});

test('saran "mirip dengan…" untuk judul kolom & nama sheet baru, tanpa diterapkan otomatis (v4)', function () {
    $kinerja = tap(new Lembar(['nama' => 'Penilaian Kinerja', 'urutan' => 2]), function (Lembar $l) {
        $l->kode = 'penilaian_kinerja';
        $l->save();
    });
    $file = ExcelFixture::banyakSheet([
        'Data Pegawai' => [['NIP', 'Nama Lengkp', 'Golongan Darah'], [['9X00001ZZ', 'Siti', 'A']]],
        'Kinerja 2026' => [['NIP', 'Nilai'], [['9X00001ZZ', 'B']]],
        'Referensi Kode' => [['Kode', 'Uraian'], [['A1', 'Satu']]],
    ]);

    unggahBanyak($file)
        ->assertCreated()
        ->assertJsonPath('pemetaan.1.status_pemetaan', 'baru')
        ->assertJsonPath('pemetaan.1.saran_kolom.nama', 'Nama Lengkap')
        ->assertJsonPath('pemetaan.2.saran_kolom', null)
        ->assertJsonPath('lembar.1.status_pemetaan', 'baru')
        ->assertJsonPath('lembar.1.saran_lembar.id', $kinerja->id)
        ->assertJsonPath('lembar.2.saran_lembar', null);

    expect(Dataset::sole()->lembar()->where('status_pemetaan', 'baru')->count())->toBe(2);
});

// ---- v5: file Excel apa saja (Data Pegawai, LHKPN, …) dalam satu periode ----

function unggahDanImpor(UploadedFile $file, string $judul, array $keputusanLembar = []): Dataset
{
    $id = test()->post('/api/dataset', ['judul' => $judul, 'periode' => '2026-10', 'file' => $file], ['Accept' => 'application/json'])->assertCreated()->json('id');
    test()->postJson("/api/dataset/{$id}/impor", ['keputusan' => [], 'keputusan_lembar' => $keputusanLembar])->assertOk();

    return Dataset::findOrFail($id);
}

function fileLhkpn(): UploadedFile
{
    return ExcelFixture::banyakSheet(['LHKPN' => [['NIP', 'Tahun Lapor', 'Harta'], [
        ['9X00001ZZ', '2026', '1500000000'], ['9X00002ZZ', '2026', '800000000'], ['9X00003ZZ', '2026', '650000000'],
    ]]]);
}

test('v5: Data Pegawai & LHKPN terbit di periode yang sama; LHKPN kedua untuk periode itu ditolak', function () {
    $pegawai = unggahDanImpor(ExcelFixture::banyakSheet(['Data Pegawai' => [['NIP', 'Nama Lengkap'], [['9X00001ZZ', 'Siti'], ['9X00002ZZ', 'Budi']]]]), 'Data Pegawai Oktober 2026');
    test()->postJson("/api/dataset/{$pegawai->id}/terbitkan")->assertOk();

    $lhkpn = unggahDanImpor(fileLhkpn(), 'LHKPN Oktober 2026', [['posisi' => 1, 'aksi' => 'lembar_baru']]);
    test()->postJson("/api/dataset/{$lhkpn->id}/terbitkan")->assertOk()->assertJsonPath('status', 'terbit');

    // Sheet bernama sama dikenali otomatis sebagai jenis data LHKPN pada unggahan berikutnya
    $ulang = unggahDanImpor(fileLhkpn(), 'LHKPN Oktober 2026 (revisi)');
    test()->postJson("/api/dataset/{$ulang->id}/terbitkan")
        ->assertConflict()
        ->assertJsonPath('code', 'PERIODE_SUDAH_TERBIT')
        ->assertJsonPath('dataset_id', $lhkpn->id)
        ->assertJsonPath('message', 'Jenis data LHKPN untuk periode ini sudah terbit di dataset “LHKPN Oktober 2026”. Tarik dataset tersebut terlebih dahulu bila ingin menggantinya.');

    // Daftar dataset menyebut jenis data tiap file
    test()->getJson('/api/dataset')->assertJsonPath('data.*.jenis_data', [['LHKPN'], ['LHKPN'], ['Data Pegawai']]);
});

test('v5: file LHKPN hanya dibagikan ke divisi yang paketnya memuat kolom LHKPN; syarat pegawai memakai Data Pegawai periode itu', function () {
    MasterKolom::factory()->create(['kode' => 'jenjang', 'nama' => 'Jenjang', 'urutan' => 3, 'klasifikasi' => 'umum', 'dapat_difilter' => true]);
    MasterKolomAlias::create(['master_kolom_id' => MasterKolom::firstWhere('kode', 'jenjang')->id, 'nama' => 'Jenjang', 'sumber' => 'seed']);
    $pegawai = unggahDanImpor(ExcelFixture::banyakSheet(['Data Pegawai' => [['NIP', 'Nama Lengkap', 'Jenjang'], [
        ['9X00001ZZ', 'Siti', 'MANAJEMEN ATAS'], ['9X00002ZZ', 'Budi', 'FUNGSIONAL'], ['9X00003ZZ', 'Ani', 'MANAJEMEN ATAS'],
    ]]]), 'Data Pegawai Oktober 2026');
    test()->postJson("/api/dataset/{$pegawai->id}/terbitkan")->assertOk();

    $lhkpn = unggahDanImpor(fileLhkpn(), 'LHKPN Oktober 2026', [['posisi' => 1, 'aksi' => 'lembar_baru']]);

    // Kepatuhan: paket berisi kolom LHKPN, hanya pejabat; Divisi lain: hanya Data Pegawai
    $paketKepatuhan = PaketKolom::factory()->create();
    $paketKepatuhan->kolom()->attach(MasterKolom::whereIn('kode', ['nip', 'lhkpn__nip', 'lhkpn__harta'])->pluck('id'));
    $kepatuhan = PemberianAkses::factory()->create(['paket_kolom_id' => $paketKepatuhan->id, 'filter_baris' => [
        'atau' => [['label' => 'pejabat', 'dan' => [['kolom' => 'jenjang', 'operator' => 'sama', 'nilai' => ['MANAJEMEN ATAS']]]]],
    ]]);
    $paketLain = PaketKolom::factory()->create();
    $paketLain->kolom()->attach(MasterKolom::where('kode', 'nama_lengkap')->pluck('id'));
    PemberianAkses::factory()->create(['paket_kolom_id' => $paketLain->id]);

    test()->getJson("/api/dataset/{$lhkpn->id}")->assertJsonPath('jumlah_penerima_recurring', 1);
    test()->postJson("/api/dataset/{$lhkpn->id}/terbitkan")->assertOk()->assertJsonPath('distribusi_dibuat', 1);

    $distribusi = Distribusi::where('dataset_id', $lhkpn->id)->sole();
    expect($distribusi->pemberian_akses_id)->toBe($kepatuhan->id);

    $hasil = app(EksporDistribusiService::class)->ekspor($distribusi, PenandaUji::buat());
    $buku = IOFactory::load($hasil['path']);
    expect($buku->getSheetNames())->toBe(['LHKPN', 'Keterangan'])
        ->and(array_column($buku->getSheetByName('LHKPN')->toArray(null, false, false, false), 0))->toBe(['NIP', '9X00001ZZ', '9X00003ZZ'])
        ->and($hasil['jumlah_baris'])->toBe(2);
});

test('v5: satu sheet "Sheet1" berisi kolom lain (bukan data pegawai) tidak dianggap data pokok', function () {
    MasterKolom::factory()->create(['kode' => 'jenjang', 'nama' => 'Jenjang', 'urutan' => 3]);
    test()->post('/api/dataset', ['judul' => 'LHKPN', 'periode' => '2026-10', 'file' => ExcelFixture::banyakSheet([
        'Sheet1' => [['NIP', 'Tahun Lapor', 'Harta', 'Status Lapor'], [['9X00001ZZ', '2026', '1', 'SUDAH']]],
    ])], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('lembar.0.status_pemetaan', 'baru');
});
