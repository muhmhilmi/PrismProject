<?php

use App\Models\Dataset;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\Support\KoneksiKedua;

beforeEach(function () {
    $this->disk = Storage::fake('local');
    $this->folderKerja = sys_get_temp_dir().DIRECTORY_SEPARATOR.'prism-uji-excel-temp-'.getmypid();
    File::deleteDirectory($this->folderKerja);
    File::ensureDirectoryExists($this->folderKerja);
    config(['excel.temporary_files.local_path' => $this->folderKerja]);
});

afterEach(function () {
    File::deleteDirectory($this->folderKerja);
});

// Simpan file di disk privat dengan waktu ubah $jam jam yang lalu
function fileBerumur(string $path, float $jam): string
{
    Storage::disk('local')->put($path, 'isi');
    touch(Storage::disk('local')->path($path), (int) (time() - $jam * 3600));

    return $path;
}

test('unggahan dataset draft > 24 jam dihapus, dataset tetap draft; yang lebih baru & milik dataset siap tetap', function () {
    $draftLama = Dataset::factory()->create();
    fileBerumur($draftLama->path_file_sementara, 25);
    $draftBaru = Dataset::factory()->create();
    fileBerumur($draftBaru->path_file_sementara, 23);
    $siapLama = Dataset::factory()->siap()->create();
    fileBerumur($siapLama->path_file_sementara, 48);
    $yatimLama = fileBerumur('unggahan/tanpa-dataset-lama.xlsx', 25);
    $yatimBaru = fileBerumur('unggahan/tanpa-dataset-baru.xlsx', 1);

    $this->artisan('prism:bersihkan-unggahan')
        ->expectsOutput('2 file unggahan, 0 file ekspor, 0 file kerja Excel dihapus.')
        ->assertSuccessful();

    $draftLama->refresh();
    expect($draftLama->status)->toBe('draft')
        ->and($draftLama->path_file_sementara)->toBeNull()
        ->and($this->disk->allFiles('unggahan'))->toEqualCanonicalizing([
            $draftBaru->path_file_sementara, $siapLama->path_file_sementara, $yatimBaru,
        ])
        ->and($yatimLama)->not->toBeIn($this->disk->allFiles('unggahan'));
});

test('impor dataset yang file-nya sudah dibersihkan → FILE_SEMENTARA_HILANG', function () {
    $this->actingAs(User::factory()->adminHr()->create());
    $dataset = Dataset::factory()->create();
    fileBerumur($dataset->path_file_sementara, 25);

    $this->artisan('prism:bersihkan-unggahan')->assertSuccessful();

    $this->postJson("/api/dataset/{$dataset->id}/impor", ['keputusan' => []])->assertConflict()->assertJsonPath('code', 'FILE_SEMENTARA_HILANG');
});

test('dataset draft yang sedang diimpor (baris terkunci) dilewati dan dicoba lagi nanti', function () {
    KoneksiKedua::datasetTerkunci('draft', function (string $id) {
        $path = fileBerumur("unggahan/{$id}.xlsx", 25);

        $this->artisan('prism:bersihkan-unggahan')
            ->expectsOutput('0 file unggahan, 0 file ekspor, 0 file kerja Excel dihapus.')
            ->assertSuccessful();

        expect($this->disk->exists($path))->toBeTrue();
    });
});

test('file ekspor dan file kerja Excel yang tertinggal > 1 jam dihapus', function () {
    $eksporLama = fileBerumur('ekspor/lama.xlsx', 2);
    $eksporBaru = fileBerumur('ekspor/baru.xlsx', 0.5);

    $folderLama = $this->folderKerja.DIRECTORY_SEPARATOR.'impor-lama';
    File::ensureDirectoryExists($folderLama);
    File::put($folderLama.DIRECTORY_SEPARATOR.'laravel-excel-x.xlsx', 'isi');
    touch($folderLama, time() - 7200);
    $fileLama = $this->folderKerja.DIRECTORY_SEPARATOR.'laravel-excel-lama.xlsx';
    File::put($fileLama, 'isi');
    touch($fileLama, time() - 7200);
    $folderBaru = $this->folderKerja.DIRECTORY_SEPARATOR.'ekspor-baru';
    File::ensureDirectoryExists($folderBaru);

    $this->artisan('prism:bersihkan-unggahan')
        ->expectsOutput('0 file unggahan, 1 file ekspor, 2 file kerja Excel dihapus.')
        ->assertSuccessful();

    expect($this->disk->allFiles('ekspor'))->toBe([$eksporBaru])
        ->and(File::exists($folderLama))->toBeFalse()
        ->and(File::exists($fileLama))->toBeFalse()
        ->and(File::isDirectory($folderBaru))->toBeTrue()
        ->and($this->disk->exists($eksporLama))->toBeFalse();
});

test('terjadwal harian tanpa tumpang tindih; kedua command PRISM terjadwal (TEST-108, AC-070-4)', function () {
    $prism = collect(app(Schedule::class)->events())
        ->filter(fn ($event) => str_contains($event->command ?? '', 'prism:'))
        ->mapWithKeys(fn ($event) => [trim(strrchr($event->command, ' ')) => $event]);

    // v2: segel & verifikasi audit, pengingat akses, retensi (PRD Bagian 37)
    expect($prism->keys()->sort()->values()->all())->toBe([
        'prism:bersihkan-unggahan', 'prism:kedaluwarsakan-akses', 'prism:pengingat-akses',
        'prism:retensi-data', 'prism:segel-audit', 'prism:verifikasi-audit',
    ])
        ->and($prism['prism:bersihkan-unggahan']->expression)->toBe('0 0 * * *')
        ->and($prism['prism:bersihkan-unggahan']->withoutOverlapping)->toBeTrue();
});
