<?php

use App\Models\Dataset;
use App\Models\Lembar;
use App\Models\MasterKolom;
use App\Models\PemberianAkses;
use App\Models\PermintaanData;
use App\Models\PernyataanTemplate;
use App\Models\PernyataanUnduhan;
use App\Models\User;
use App\Services\RantaiAudit;
use Database\Seeders\DivisiSeeder;
use Database\Seeders\KamusSinonimSeeder;
use Database\Seeders\MasterKolomSeeder;
use Database\Seeders\PernyataanTemplateSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;

function siapkanDataAwalDemo(): User
{
    test()->seed([DivisiSeeder::class, MasterKolomSeeder::class, PernyataanTemplateSeeder::class, KamusSinonimSeeder::class]);

    return User::factory()->adminHr()->create(['email' => 'admin@contoh.test']);
}

test('mengisi riwayat pemakaian satu tahun lewat alur aplikasi yang sebenarnya', function () {
    Carbon::setTestNow('2026-12-04 02:00:00');
    siapkanDataAwalDemo();

    $folder = storage_path('framework/testing/data-demo-'.uniqid());
    $this->artisan('prism:data-demo', ['--baris' => 200, '--folder' => $folder])
        ->expectsOutputToContain('Data demo selesai')
        ->assertSuccessful();

    // 12 dataset bulanan terbit + 1 rekap LHKPN (v5: file selain data pegawai), satu salah unggah yang
    // ditarik, satu revisi yang tertahan gerbang kualitas
    expect(Dataset::where('status', 'terbit')->count())->toBe(13)
        ->and(Dataset::where('status', 'terbit')->where('judul', 'like', 'Rekap LHKPN%')->sole()->jenisData()->pluck('nama')->all())->toBe(['LHKPN'])
        ->and(Dataset::where('status', 'ditarik')->count())->toBe(1)
        ->and(Dataset::where('status', 'siap')->sole()->perluKonfirmasiKualitas())->toBeTrue();

    // Salinan Excel: 12 periode + revisi + periode berikutnya yang belum diunggah + rekap LHKPN
    $file = collect(File::files($folder))->map->getFilename();
    expect($file)->toHaveCount(15)
        ->and($file->all())->toContain('Data Pegawai Desember 2025.xlsx', 'Data Pegawai November 2026 (revisi).xlsx', 'Data Pegawai Desember 2026.xlsx');
    File::deleteDirectory($folder);

    // Riwayat tersebar setahun ke belakang, tidak ada yang di masa depan
    $unduhan = PernyataanUnduhan::all();
    expect($unduhan->count())->toBeGreaterThan(120)
        ->and($unduhan->min('created_at')->lessThan(now()->subMonths(11)))->toBeTrue()
        ->and($unduhan->max('created_at')->lessThanOrEqualTo(now()))->toBeTrue();

    // Setiap jenis anomali diperagakan, tetapi sebagian besar unduhan normal
    $anomali = $unduhan->pluck('anomali')->filter()->flatten()->unique()->sort()->values()->all();
    expect($anomali)->toBe(['lonjakan_unduhan', 'luar_jam_kerja', 'setelah_reset_password', 'tujuan_berulang'])
        ->and($unduhan->filter(fn ($u) => filled($u->anomali))->count())->toBeLessThan(12);

    expect(PermintaanData::pluck('status')->countBy()->all())
        ->toEqual(['disetujui' => 3, 'ditolak' => 2, 'menunggu' => 2, 'dibatalkan' => 1]);

    // Divisi bergabung bertahap; akses dicabut lalu diaktifkan kembali; PIC berganti; pernyataan versi 2
    expect(PemberianAkses::where('status', 'aktif')->where('mode', 'recurring')->distinct()->count('divisi_id'))->toBe(16)
        ->and(PemberianAkses::where('status', 'dicabut')->exists())->toBeTrue()
        ->and(User::where('email', 'nur.aisyah@contoh.test')->value('is_active'))->toBeFalse()
        ->and(PernyataanTemplate::aktif()->versi)->toBe(2);

    // v3: file bulanan banyak sheet — 9 jenis data selain data pokok; sheet "Diklat" berganti nama
    // dan dikenali lewat alias; kolom jenis data baru sudah ditinjau dan sebagian masuk akses divisi
    expect(Lembar::where('is_utama', false)->pluck('kode')->sort()->values()->all())->toBe([
        'cuti', 'diklat', 'keluarga', 'lhkpn', 'penghargaan', 'penilaian_kinerja', 'referensi_unit', 'riwayat_jabatan', 'riwayat_pendidikan', 'sertifikasi',
    ])
        ->and(Lembar::dariNamaSheet('Riwayat Diklat')?->kode)->toBe('diklat')
        ->and(Lembar::where('kode', 'referensi_unit')->value('kolom_kunci_id'))->toBeNull()
        ->and(Lembar::where('kode', 'keluarga')->value('kolom_kunci_id'))->not->toBeNull()
        ->and(MasterKolom::where('klasifikasi_ditinjau', false)->exists())->toBeFalse()
        ->and($unduhan->contains(fn ($u) => in_array('diklat__nama_diklat', array_column($u->kolom_diunduh, 'kode'), true)))->toBeTrue();

    // Akun demo fiktif & siap dipakai; rantai audit utuh
    expect(User::where('email', 'like', '%@contoh.test')->where('must_change_password', true)->exists())->toBeFalse()
        ->and(RantaiAudit::verifikasi())->toMatchArray(['belum_disegel' => 0, 'rusak' => []]);
})->after(fn () => Carbon::setTestNow());

test('menolak production dan database yang sudah berisi dataset', function () {
    siapkanDataAwalDemo();
    Dataset::factory()->create();

    $this->artisan('prism:data-demo')->expectsOutputToContain('migrate:fresh')->assertFailed();

    app()->detectEnvironment(fn () => 'production');
    $this->artisan('prism:data-demo', ['--paksa' => true])->expectsOutputToContain('production')->assertFailed();

    expect(Dataset::count())->toBe(1);
});
