<?php

use App\Exceptions\BusinessRuleException;
use App\Models\Dataset;
use App\Models\DatasetBaris;
use App\Models\DatasetKolom;
use App\Models\Distribusi;
use App\Models\Divisi;
use App\Models\MasterKolom;
use App\Models\PaketKolom;
use App\Models\PemberianAkses;
use App\Services\EksporDistribusiService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Support\PenandaUji;

beforeEach(function () {
    Storage::fake('local');
    $this->service = app(EksporDistribusiService::class);
});

/**
 * Dataset terbit berisi $baris (data berkunci kode), header untuk semua kode di $kolomDataset,
 * dan distribusi ke divisi dengan paket berisi $kolomPaket.
 */
function distribusiDengan(array $kolomDataset, array $kolomPaket, array $baris): Distribusi
{
    $master = collect(array_unique([...$kolomDataset, ...$kolomPaket]))->mapWithKeys(fn ($kode, $i) => [$kode => MasterKolom::firstWhere('kode', $kode)
        ?? MasterKolom::factory()->create(['kode' => $kode, 'nama' => ucwords(str_replace('_', ' ', $kode)), 'urutan' => $i + 1])]);

    $dataset = Dataset::factory()->terbit(count($baris))->create(['periode' => '2026-10-01']);
    foreach (array_values($kolomDataset) as $i => $kode) {
        DatasetKolom::create([
            'dataset_id' => $dataset->id, 'posisi' => $i + 1, 'header_asli' => $master[$kode]->nama,
            'status_pemetaan' => 'dikenal', 'master_kolom_id' => $master[$kode]->id,
        ]);
    }
    foreach ($baris as $nomor => $data) {
        DatasetBaris::create(['dataset_id' => $dataset->id, 'nomor_baris' => $nomor, 'data' => $data]);
    }

    $paket = PaketKolom::factory()->create();
    $paket->kolom()->attach(collect($kolomPaket)->map(fn ($kode) => $master[$kode]->id));
    $divisi = Divisi::factory()->create(['nama' => 'DIVISI KOMUNIKASI KORPORAT DAN TJSL']);
    $pemberian = PemberianAkses::factory()->create(['divisi_id' => $divisi->id, 'paket_kolom_id' => $paket->id]);

    return Distribusi::factory()->for($pemberian)->create(['dataset_id' => $dataset->id]);
}

function isiFile(string $path): array
{
    return IOFactory::load($path)->getActiveSheet()->toArray(null, false, false, false);
}

test('file berisi header nama resmi kolom paket & semua baris urut nomor baris (TEST-090, BR-054)', function () {
    $distribusi = distribusiDengan(['nip', 'nama_lengkap', 'agama'], ['nip', 'nama_lengkap'], [
        5 => ['nip' => '00123', 'nama_lengkap' => 'Siti', 'agama' => 'X'],
        2 => ['nip' => '9X00001ZZ', 'nama_lengkap' => 'Budi', 'agama' => 'Y'],
        3 => ['nip' => '9X00002ZZ', 'nama_lengkap' => null, 'agama' => 'Z'],
    ]);
    MasterKolom::where('kode', 'nama_lengkap')->update(['nama' => 'Nama Pegawai']);

    $hasil = $this->service->ekspor($distribusi, PenandaUji::buat());

    // Kolom di luar paket (agama) tidak pernah masuk file
    expect(isiFile($hasil['path']))->toBe([
        ['Nip', 'Nama Pegawai'],
        ['9X00001ZZ', 'Budi'],
        ['9X00002ZZ', null],
        ['00123', 'Siti'],
    ])
        ->and($hasil['kolom'])->toBe([['kode' => 'nip', 'nama' => 'Nip'], ['kode' => 'nama_lengkap', 'nama' => 'Nama Pegawai']])
        ->and($hasil['jumlah_baris'])->toBe(3)
        ->and($hasil['hash_file'])->toBe(hash_file('sha256', $hasil['path']))
        ->and(dirname($hasil['path']))->toBe(Storage::disk('local')->path('ekspor'));
});

test('semua sel bertipe teks: formula & nol di depan tidak berubah (TEST-096, BR-055)', function () {
    $distribusi = distribusiDengan(['nip', 'catatan'], ['nip', 'catatan'], [
        2 => ['nip' => '00123', 'catatan' => '=HYPERLINK("http://contoh.test","klik")'],
        3 => ['nip' => '00124', 'catatan' => '+6281234'],
    ]);

    $sheet = IOFactory::load($this->service->ekspor($distribusi, PenandaUji::buat())['path'])->getActiveSheet();

    expect($sheet->getCell('A2')->getDataType())->toBe(DataType::TYPE_STRING)
        ->and($sheet->getCell('A2')->getValue())->toBe('00123')
        ->and($sheet->getCell('B2')->getDataType())->toBe(DataType::TYPE_STRING)
        ->and($sheet->getCell('B2')->getValue())->toBe('=HYPERLINK("http://contoh.test","klik")')
        ->and($sheet->getCell('B3')->getValue())->toBe('+6281234');
});

test('kolom paket yang tidak ada di dataset atau sudah nonaktif tidak masuk file (TEST-097)', function () {
    $distribusi = distribusiDengan(['nip', 'kota'], ['nip', 'kota', 'golongan_darah'], [2 => ['nip' => '9X1', 'kota' => 'Bogor']]);
    MasterKolom::where('kode', 'kota')->update(['is_active' => false]);

    expect(isiFile($this->service->ekspor($distribusi, PenandaUji::buat())['path'])[0])->toBe(['Nip']);
});

test('nama file: periode, divisi tanpa kata DIVISI, waktu WIB', function () {
    Carbon::setTestNow('2026-10-28 03:15:00'); // 10:15 WIB
    $distribusi = distribusiDengan(['nip'], ['nip'], [2 => ['nip' => '9X1']]);

    expect($this->service->ekspor($distribusi, PenandaUji::buat())['nama_file'])->toBe('PRISM_2026-10_KOMUNIKASI-KORPORAT-DAN-TJSL_20261028T1015.xlsx');
});

test('paket tanpa kolom yang bisa diunduh → 409 PAKET_KOLOM_TIDAK_VALID, tanpa file', function () {
    $distribusi = distribusiDengan(['nip'], ['golongan_darah'], [2 => ['nip' => '9X1']]);

    expect(fn () => $this->service->ekspor($distribusi, PenandaUji::buat()))->toThrow(BusinessRuleException::class, 'tidak memiliki kolom aktif')
        ->and(Storage::disk('local')->allFiles('ekspor'))->toBe([]);
});

test('tidak meninggalkan file sementara Laravel Excel', function () {
    $folder = config('excel.temporary_files.local_path');
    $sebelum = glob($folder.'/*') ?: [];

    $this->service->ekspor(distribusiDengan(['nip'], ['nip'], [2 => ['nip' => '9X1']]), PenandaUji::buat());

    expect(glob($folder.'/*') ?: [])->toBe($sebelum);
});

test('file memuat sheet Keterangan berisi pengunduh, tujuan, versi, dan id bukti (TEST-104, FR-064)', function () {
    $distribusi = distribusiDengan(['nip'], ['nip'], [2 => ['nip' => '9X1']]);
    $penanda = PenandaUji::buat([
        'waktu' => Carbon::parse('2026-11-05 03:15:00'), // 10:15 WIB
        'tujuan' => '=HYPERLINK("http://contoh.test") analisis pelatihan',
        'versi' => 2,
    ]);

    $buku = IOFactory::load($this->service->ekspor($distribusi, $penanda)['path']);
    $keterangan = $buku->getSheetByName('Keterangan');

    expect($buku->getSheetNames())->toBe(['Data', 'Keterangan'])
        ->and($buku->getActiveSheet()->getTitle())->toBe('Data')
        ->and($keterangan->toArray(null, false, false, false))->toBe([
            ['Diunduh oleh', 'PIC Uji (pic@pln.co.id)'],
            ['Divisi', 'DIVISI KOMUNIKASI KORPORAT DAN TJSL'],
            ['Waktu unduh', '05-11-2026 10:15 WIB'],
            ['Tujuan penggunaan', '=HYPERLINK("http://contoh.test") analisis pelatihan'],
            ['Versi pernyataan', '2'],
            ['ID bukti unduhan', $penanda->id],
            // v2: cakupan baris & kolom tersamar (FR-131, FR-151)
            ['Cakupan baris', 'Semua baris dataset'],
            ['Kolom disamarkan', '—'],
            ['Dokumen berisi data pribadi — dilarang disebarkan di luar keperluan yang dinyatakan.', null],
        ])
        // Tujuan diketik pengguna: tidak pernah menjadi formula (BR-055)
        ->and($keterangan->getCell('B4')->getDataType())->toBe(DataType::TYPE_STRING);
});

test('properti dokumen dan header/footer cetak memuat id bukti; "&" di nama tidak menjadi kode format', function () {
    $distribusi = distribusiDengan(['nip'], ['nip'], [2 => ['nip' => '9X1']]);
    $penanda = PenandaUji::buat(['nama' => 'Tim R&D', 'waktu' => Carbon::parse('2026-11-05 03:15:00')]);

    $buku = IOFactory::load($this->service->ekspor($distribusi, $penanda)['path']);
    $properti = $buku->getProperties();
    $cetak = $buku->getSheetByName('Data')->getHeaderFooter();

    expect($properti->getTitle())->toBe("PRISM 2026-10 — bukti {$penanda->id}")
        ->and($properti->getSubject())->toContain($penanda->id)
        ->and($properti->getKeywords())->toBe("PRISM, {$penanda->id}")
        ->and($properti->getCreator())->toBe('PRISM')
        ->and($cetak->getOddHeader())->toBe('&LDiunduh oleh Tim R&&D (pic@pln.co.id)&R05-11-2026 10:15 WIB')
        ->and($cetak->getOddFooter())->toBe("&LID bukti {$penanda->id}&R&P / &N");
});

test('teks penanda mengikuti bahasa pernyataan yang disetujui', function () {
    $distribusi = distribusiDengan(['nip'], ['nip'], [2 => ['nip' => '9X1']]);
    $penanda = PenandaUji::buat(['bahasa' => 'en']);

    $keterangan = IOFactory::load($this->service->ekspor($distribusi, $penanda)['path'])->getSheetByName('Keterangan');

    expect($keterangan->getCell('A1')->getValue())->toBe('Downloaded by')
        ->and($keterangan->getCell('A7')->getValue())->toBe('Row scope')
        ->and($keterangan->getCell('A9')->getValue())->toStartWith('This document contains personal data');
});
