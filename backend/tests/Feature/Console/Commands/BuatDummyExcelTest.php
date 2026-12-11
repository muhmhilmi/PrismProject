<?php

use App\Models\MasterKolom;
use Carbon\CarbonImmutable;
use Database\Seeders\MasterKolomSeeder;
use Illuminate\Support\Facades\File;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

function fileUjiDummy(string $nama = 'a'): string
{
    return sys_get_temp_dir().DIRECTORY_SEPARATOR."prism-uji-dummy-{$nama}.xlsx";
}

function bacaSheet(string $path): Worksheet
{
    return IOFactory::load($path)->getActiveSheet();
}

// Nilai mentah per baris (tanpa format), baris 0 = header
function isiSheet(string $path): array
{
    return bacaSheet($path)->toArray(null, false, false, false);
}

// Nilai satu kolom (berdasarkan header) untuk semua baris data
function nilaiKolom(array $isi, string $header): array
{
    return array_column(array_slice($isi, 1), array_search($header, $isi[0], true));
}

beforeEach(fn () => $this->seed(MasterKolomSeeder::class));

afterEach(function () {
    foreach (glob(sys_get_temp_dir().DIRECTORY_SEPARATOR.'prism-uji-dummy-*.xlsx') as $file) {
        unlink($file);
    }
});

test('header = Master Kolom aktif urut posisi di file, berisi pegawai fiktif yang konsisten', function () {
    MasterKolom::where('kode', 'agama')->update(['is_active' => false]);

    $this->artisan('prism:dummy-excel', ['--baris' => 20, '--output' => fileUjiDummy()])
        ->expectsOutputToContain('20 baris × 131 kolom')
        ->assertSuccessful();

    $isi = isiSheet(fileUjiDummy());
    expect($isi[0])->toBe(MasterKolom::where('is_active', true)->orderBy('urutan')->pluck('nama')->all())
        ->and($isi)->toHaveCount(21);

    $nip = nilaiKolom($isi, 'NIP');
    expect($nip)->each->toMatch('/^9X\d{5}ZZ$/')
        ->and(array_unique($nip))->toHaveCount(20)
        ->and(nilaiKolom($isi, 'E-mail'))->each->toEndWith('@contoh.test')
        ->and(nilaiKolom($isi, 'No KTP'))->each->toStartWith('99');

    foreach (array_slice($isi, 1) as $baris) {
        $pegawai = array_combine($isi[0], $baris);
        expect($pegawai['Jenis Kelamin'])->toBe($pegawai['Gen.'] === '1' ? 'Laki-laki' : 'Perempuan');

        // Bandingkan per tanggal saja agar tidak terpengaruh zona waktu
        $lahir = CarbonImmutable::parse(Date::excelToDateTimeObject($pegawai['Birth date'])->format('Y-m-d'));
        expect($lahir->diff(CarbonImmutable::today())->y)->toBe($pegawai['thn_umur'])
            ->and($pegawai['thn_umur'])->toBeGreaterThanOrEqual(20)->toBeLessThanOrEqual(57);
    }

    // Kolom hukuman disiplin di file asli hampir selalu kosong
    expect(count(array_filter(nilaiKolom($isi, 'Sanksi Disiplin'))))->toBeLessThanOrEqual(5);
});

test('NIP & teks disimpan sebagai teks, tanggal sebagai serial Excel berformat tanggal', function () {
    $this->artisan('prism:dummy-excel', ['--baris' => 2, '--output' => fileUjiDummy()])->assertSuccessful();

    $sheet = bacaSheet(fileUjiDummy());
    $kolomNip = array_search('NIP', $sheet->toArray()[0], true) + 1;
    $kolomLahir = array_search('Birth date', $sheet->toArray()[0], true) + 1;

    expect($sheet->getCell([$kolomNip, 2])->getDataType())->toBe(DataType::TYPE_STRING)
        ->and($sheet->getCell([1, 2])->getDataType())->toBe(DataType::TYPE_STRING) // Personel Number
        ->and($sheet->getCell([$kolomLahir, 2])->getDataType())->toBe(DataType::TYPE_NUMERIC)
        ->and(Date::isDateTime($sheet->getCell([$kolomLahir, 2])))->toBeTrue();
});

test('--tanpa (nama atau kode) dan --kolom-tambahan meniru kolom hilang & kolom baru', function () {
    $this->artisan('prism:dummy-excel', [
        '--baris' => 3,
        '--tanpa' => 'birth_date, nama lengkap ',
        '--kolom-tambahan' => 'Nomor BPJS,Hobi',
        '--output' => fileUjiDummy(),
    ])->assertSuccessful();

    $isi = isiSheet(fileUjiDummy());
    expect($isi[0])->toHaveCount(132)
        ->not->toContain('Birth date', 'Nama Lengkap')
        ->and(array_slice($isi[0], -2))->toBe(['Nomor BPJS', 'Hobi'])
        ->and(nilaiKolom($isi, 'Hobi'))->each->toBeString()->not->toBeEmpty();
});

test('--seed yang sama menghasilkan isi yang sama', function () {
    $this->artisan('prism:dummy-excel', ['--baris' => 5, '--seed' => 42, '--output' => fileUjiDummy('a')])->assertSuccessful();
    $this->artisan('prism:dummy-excel', ['--baris' => 5, '--seed' => 42, '--output' => fileUjiDummy('b')])->assertSuccessful();
    $this->artisan('prism:dummy-excel', ['--baris' => 5, '--seed' => 7, '--output' => fileUjiDummy('c')])->assertSuccessful();

    expect(isiSheet(fileUjiDummy('a')))->toBe(isiSheet(fileUjiDummy('b')))
        ->not->toBe(isiSheet(fileUjiDummy('c')));
});

test('tanpa --output file disimpan di storage/app/private/dummy', function () {
    $folder = storage_path('app/private/dummy');
    $sebelum = glob($folder.'/*.xlsx') ?: [];

    $this->artisan('prism:dummy-excel', ['--baris' => 1])->assertSuccessful();

    $baru = array_values(array_diff(glob($folder.'/*.xlsx'), $sebelum));
    expect($baru)->toHaveCount(1)
        ->and(basename($baru[0]))->toMatch('/^dummy-pegawai-\d{8}-\d{6}-1x132\.xlsx$/');
    File::delete($baru[0]);
});

test('opsi tidak valid ditolak tanpa membuat file', function (array $opsi, string $pesan) {
    $this->artisan('prism:dummy-excel', [...$opsi, '--output' => $opsi['--output'] ?? fileUjiDummy()])
        ->expectsOutputToContain($pesan)
        ->assertFailed();

    expect(glob(sys_get_temp_dir().DIRECTORY_SEPARATOR.'prism-uji-dummy-*'))->toBe([]);
})->with([
    'baris 0' => [['--baris' => 0], '--baris harus bilangan bulat'],
    'baris bukan angka' => [['--baris' => 'banyak'], '--baris harus bilangan bulat'],
    'baris melebihi batas' => [['--baris' => 20002], '--baris harus bilangan bulat'],
    'kolom --tanpa tidak dikenal' => [['--baris' => 1, '--tanpa' => 'NIP,Kolom Khayalan'], 'Kolom Khayalan'],
    'bukan .xlsx' => [['--baris' => 1, '--output' => sys_get_temp_dir().'/prism-uji-dummy-x.csv'], 'berakhiran .xlsx'],
]);

test('Master Kolom kosong → diminta menjalankan seeder', function () {
    MasterKolom::query()->update(['is_active' => false]);

    $this->artisan('prism:dummy-excel', ['--baris' => 1, '--output' => fileUjiDummy()])
        ->expectsOutputToContain('db:seed --class=MasterKolomSeeder')
        ->assertFailed();
});
