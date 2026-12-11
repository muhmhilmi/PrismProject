<?php

use App\Models\AuditLog;
use App\Models\Dataset;
use App\Models\DatasetBaris;
use App\Models\DatasetKolom;
use App\Models\Distribusi;
use App\Models\Divisi;
use App\Models\MasterKolom;
use App\Models\PaketKolom;
use App\Models\PemberianAkses;
use App\Models\PernyataanTemplate;
use App\Models\PernyataanUnduhan;
use App\Models\User;
use App\Services\EksporDistribusiService;
use Database\Seeders\PernyataanTemplateSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;

beforeEach(function () {
    Storage::fake('local');
    $this->seed(PernyataanTemplateSeeder::class);
    $this->template = PernyataanTemplate::aktif();

    $this->divisi = Divisi::factory()->create(['nama' => 'DIVISI KOMUNIKASI KORPORAT']);
    $this->pic = User::factory()->create(['divisi_id' => $this->divisi->id]);
    $this->actingAs($this->pic);

    $kolom = fn (string $kode, string $nama, int $urutan) => MasterKolom::factory()->create(['kode' => $kode, 'nama' => $nama, 'urutan' => $urutan]);
    $this->nip = $kolom('nip', 'NIP', 1);
    $this->nama = $kolom('nama_lengkap', 'Nama Lengkap', 2);
    $this->agama = $kolom('agama', 'Agama', 3);
    $this->golonganDarah = $kolom('golongan_darah', 'Golongan Darah', 4);
    // Paket: NIP, Nama, Golongan Darah (tidak ada di file). Agama ada di file tapi bukan hak divisi.
    $this->paket = PaketKolom::factory()->create();
    $this->paket->kolom()->attach([$this->nip->id, $this->nama->id, $this->golonganDarah->id]);

    $this->dataset = Dataset::factory()->terbit(2)->create(['periode' => '2026-10-01']);
    foreach ([$this->nip, $this->nama, $this->agama] as $i => $k) {
        DatasetKolom::create(['dataset_id' => $this->dataset->id, 'posisi' => $i + 1, 'header_asli' => $k->nama,
            'status_pemetaan' => 'dikenal', 'master_kolom_id' => $k->id]);
    }
    DatasetBaris::create(['dataset_id' => $this->dataset->id, 'nomor_baris' => 2,
        'data' => ['nip' => '00123', 'nama_lengkap' => '=HYPERLINK("http://contoh.test","klik")', 'agama' => 'rahasia']]);
    DatasetBaris::create(['dataset_id' => $this->dataset->id, 'nomor_baris' => 3,
        'data' => ['nip' => '9X00002ZZ', 'nama_lengkap' => 'Budi', 'agama' => 'rahasia']]);

    $pemberian = PemberianAkses::factory()->create(['divisi_id' => $this->divisi->id, 'paket_kolom_id' => $this->paket->id]);
    $this->distribusi = Distribusi::factory()->for($pemberian)->create(['dataset_id' => $this->dataset->id]);
});

function minta(Distribusi $distribusi, array $data = [])
{
    return test()->postJson("/api/data-saya/{$distribusi->id}/unduh", [
        'pernyataan_template_id' => test()->template->id,
        'setuju' => true,
        'tujuan_penggunaan' => '  Penyusunan   daftar undangan town hall Divisi Komunikasi  ',
        'bahasa' => 'id',
        ...$data,
    ], ['User-Agent' => 'PrismTest/1.0']);
}

function isiUnduhan($response): array
{
    return IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray(null, false, false, false);
}

test('unduh: file berisi kolom hak divisi & semua baris, bukti lengkap tercatat (TEST-090, TEST-097, AC-061-1)', function () {
    $response = minta($this->distribusi)->assertOk();

    $bukti = PernyataanUnduhan::sole();
    expect($response->headers->get('Content-Type'))->toBe('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
        ->and($response->headers->get('Content-Disposition'))->toStartWith('attachment; filename=PRISM_2026-10_KOMUNIKASI-KORPORAT_')
        ->and($response->headers->get('X-Pernyataan-Id'))->toBe($bukti->id)
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')->toContain('private')->not->toContain('public')
        // Golongan Darah tidak ada di file; Agama bukan hak divisi
        ->and(isiUnduhan($response))->toBe([
            ['NIP', 'Nama Lengkap'],
            ['00123', '=HYPERLINK("http://contoh.test","klik")'],
            ['9X00002ZZ', 'Budi'],
        ]);

    expect($bukti)
        ->distribusi_id->toBe($this->distribusi->id)
        ->user_id->toBe($this->pic->id)
        ->peran_pengunduh->toBe('pic_divisi')
        ->divisi_nama->toBe('DIVISI KOMUNIKASI KORPORAT')
        ->pernyataan_template_id->toBe($this->template->id)
        ->pernyataan_versi->toBe(1)
        ->bahasa->toBe('id')
        ->tujuan_penggunaan->toBe('Penyusunan daftar undangan town hall Divisi Komunikasi')
        ->kolom_diunduh->toEqual([['kode' => 'nip', 'nama' => 'NIP'], ['kode' => 'nama_lengkap', 'nama' => 'Nama Lengkap']])
        ->jumlah_baris->toBe(2)
        ->hash_file->toBe(hash_file('sha256', $response->baseResponse->getFile()->getPathname()))
        ->user_agent->toBe('PrismTest/1.0');

    $audit = AuditLog::where('action', 'data_diunduh')->sole();
    expect($audit->object_id)->toBe($bukti->id)
        ->and($audit->metadata)->toMatchArray(['jumlah_kolom' => 2, 'jumlah_baris' => 2, 'pernyataan_versi' => 1, 'divisi' => 'DIVISI KOMUNIKASI KORPORAT'])
        // Tujuan & nilai data tidak masuk audit (BR-061)
        ->and(json_encode($audit->metadata))->not->toContain('town hall')->not->toContain('00123');
});

test('sel formula tetap teks di file (TEST-096, AC-061-7)', function () {
    $response = minta($this->distribusi)->assertOk();
    $sheet = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();

    expect($sheet->getCell('B2')->getDataType())->toBe(DataType::TYPE_STRING)
        ->and($sheet->getCell('A2')->getValue())->toBe('00123');
});

test('kolom yang dihapus dari paket tidak ikut di unduhan berikutnya (TEST-046, BR-033)', function () {
    $this->paket->kolom()->detach($this->nama->id);

    expect(isiUnduhan(minta($this->distribusi)->assertOk())[0])->toBe(['NIP']);
});

test('bahasa pernyataan yang dipakai tercatat (TEST-120)', function () {
    minta($this->distribusi, ['bahasa' => 'en'])->assertOk();

    expect(PernyataanUnduhan::sole()->bahasa)->toBe('en')
        ->and(PernyataanUnduhan::sole()->template->isi('en'))->toBe(PernyataanTemplateSeeder::ISI_EN);
});

test('unduh ulang = bukti & audit baru (TEST-095, AC-061-6)', function () {
    minta($this->distribusi)->assertOk();
    minta($this->distribusi)->assertOk();

    expect(PernyataanUnduhan::count())->toBe(2)
        ->and(AuditLog::where('action', 'data_diunduh')->count())->toBe(2);
});

test('isian tidak sah ditolak tanpa bukti maupun file (TEST-091, BR-053)', function (array $data, string $field) {
    minta($this->distribusi, $data)->assertUnprocessable()->assertJsonValidationErrors($field);

    expect(PernyataanUnduhan::count())->toBe(0)->and(Storage::disk('local')->allFiles('ekspor'))->toBe([]);
})->with([
    'tidak setuju' => [['setuju' => false], 'setuju'],
    'tanpa setuju' => [['setuju' => null], 'setuju'],
    'tujuan terlalu pendek' => [['tujuan_penggunaan' => 'Untuk laporan saja'], 'tujuan_penggunaan'],
    'tujuan hanya karakter berulang' => [['tujuan_penggunaan' => str_repeat('a', 25)], 'tujuan_penggunaan'],
    'tujuan kurang dari 3 kata' => [['tujuan_penggunaan' => 'Laporanbulanan divisikomunikasi'], 'tujuan_penggunaan'],
    'tujuan terlalu panjang' => [['tujuan_penggunaan' => str_repeat('rekap data pegawai ', 30)], 'tujuan_penggunaan'],
    'bahasa tidak dikenal' => [['bahasa' => 'fr'], 'bahasa'],
    'pernyataan bukan uuid' => [['pernyataan_template_id' => 'v1'], 'pernyataan_template_id'],
]);

test('distribusi divisi lain → 403 dan percobaan dicatat (TEST-092, AC-061-3)', function () {
    $lain = Distribusi::factory()->create(['dataset_id' => $this->dataset->id]);

    minta($lain)->assertForbidden()->assertJsonPath('code', 'BUKAN_DIVISI_ANDA');

    expect(PernyataanUnduhan::count())->toBe(0)
        ->and(AuditLog::where('action', 'unduh_ditolak')->sole())
        ->object_id->toBe($lain->id)
        ->metadata->toBe(['alasan' => 'BUKAN_DIVISI_ANDA']);
});

test('distribusi tidak aktif → 410 dan dicatat (TEST-093, AC-061-4)', function (Closure $siapkan) {
    $siapkan($this);

    minta($this->distribusi)->assertStatus(410)->assertJsonPath('code', 'DISTRIBUSI_TIDAK_AKTIF');

    expect(PernyataanUnduhan::count())->toBe(0)
        ->and(AuditLog::where('action', 'unduh_ditolak')->sole()->metadata)->toBe(['alasan' => 'DISTRIBUSI_TIDAK_AKTIF']);
})->with([
    'lewat masa berlaku, status masih aktif' => [fn ($t) => $t->distribusi->forceFill(['tersedia_pada' => now()->subDays(8), 'berlaku_sampai' => now()->subMinute()])->save()],
    'dicabut' => [fn ($t) => $t->distribusi->forceFill(['status' => 'dicabut'])->save()],
    'dataset ditarik' => [fn ($t) => $t->dataset->forceFill(['status' => 'ditarik'])->save()],
]);

test('versi pernyataan lama → 409, tanpa bukti maupun file (TEST-094, AC-061-5)', function () {
    $lama = $this->template;
    $lama->update(['is_active' => false]);
    PernyataanTemplate::create(['versi' => 2, 'isi_id' => str_repeat('x', 100), 'isi_en' => str_repeat('y', 100), 'is_active' => true]);

    minta($this->distribusi, ['pernyataan_template_id' => $lama->id])->assertConflict()->assertJsonPath('code', 'PERNYATAAN_BERUBAH');

    expect(PernyataanUnduhan::count())->toBe(0)->and(Storage::disk('local')->allFiles('ekspor'))->toBe([]);
});

test('gagal mencatat bukti → file dihapus dan tidak ada bukti (EC-16)', function () {
    $path = Storage::disk('local')->path('ekspor/gagal.xlsx');
    Storage::disk('local')->put('ekspor/gagal.xlsx', 'isi');
    $this->mock(EksporDistribusiService::class)->shouldReceive('ekspor')->andReturn([
        'path' => $path, 'nama_file' => 'a.xlsx', 'jumlah_baris' => 2, 'kolom' => [],
        // char(64): hash 70 karakter ditolak database
        'hash_file' => str_repeat('a', 70),
    ]);

    minta($this->distribusi)->assertServerError();

    expect(PernyataanUnduhan::count())->toBe(0)
        ->and(file_exists($path))->toBeFalse()
        ->and(AuditLog::where('action', 'data_diunduh')->count())->toBe(0);
});

test('khusus PIC divisi: Admin HR & Pimpinan ditolak', function (Closure $buatUser) {
    $this->actingAs($buatUser());

    minta($this->distribusi)->assertForbidden();
    expect(PernyataanUnduhan::count())->toBe(0);
})->with([
    'Admin HR' => fn () => User::factory()->adminHr()->create(),
    'Pimpinan (menunggu OQ-11)' => fn () => User::factory()->pimpinan()->create(),
]);

test('unduh dibatasi 10 kali per menit per pengguna (BR-059)', function () {
    foreach (range(1, 10) as $_) {
        minta($this->distribusi, ['setuju' => false])->assertUnprocessable();
    }

    minta($this->distribusi)->assertTooManyRequests();
});

test('tidak ada jalur lain untuk mengambil file data (TEST-098, AC-061-9)', function () {
    $route = collect(Route::getRoutes()->getRoutes())->map(fn ($r) => implode('|', $r->methods()).' '.$r->uri());

    // Riwayat (api/unduhan) hanya metadata bukti; yang dicari jalur yang mengirim file
    expect($route->filter(fn ($r) => preg_match('#/(unduh|download|ekspor|export|file)(/|$)|storage#', $r))->values()->all())
        ->toBe(['POST api/data-saya/{distribusi}/unduh']);
});

test('file memuat id bukti, pengunduh, tujuan, dan waktu yang sama dengan bukti di database (TEST-104, AC-064-1)', function () {
    Carbon::setTestNow('2026-11-05 03:15:42'); // 10:15 WIB
    $this->pic->forceFill(['name' => 'Rina PIC', 'email' => 'rina@pln.co.id'])->save();

    $response = minta($this->distribusi, ['bahasa' => 'en'])->assertOk();

    $bukti = PernyataanUnduhan::sole();
    $buku = IOFactory::load($response->baseResponse->getFile()->getPathname());
    $keterangan = $buku->getSheetByName('Keterangan');
    expect($keterangan->getCell('B6')->getValue())->toBe($bukti->id)
        ->and($response->headers->get('X-Pernyataan-Id'))->toBe($bukti->id)
        ->and($keterangan->getCell('A1')->getValue())->toBe('Downloaded by')
        ->and($keterangan->getCell('B1')->getValue())->toBe('Rina PIC (rina@pln.co.id)')
        ->and($keterangan->getCell('B2')->getValue())->toBe('DIVISI KOMUNIKASI KORPORAT')
        ->and($keterangan->getCell('B3')->getValue())->toBe('05-11-2026 10:15 WIB')
        ->and($keterangan->getCell('B4')->getValue())->toBe($bukti->tujuan_penggunaan)
        ->and($keterangan->getCell('B5')->getValue())->toBe('1')
        ->and($buku->getProperties()->getKeywords())->toContain($bukti->id)
        ->and($bukti->created_at->equalTo(Carbon::parse('2026-11-05 03:15:42')))->toBeTrue();
});
