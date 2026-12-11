<?php

use App\Models\AuditLog;
use App\Models\Dataset;
use App\Models\Distribusi;
use App\Models\Divisi;
use App\Models\MasterKolom;
use App\Models\PaketKolom;
use App\Models\PemberianAkses;
use App\Models\PernyataanTemplate;
use App\Models\User;
use App\Services\FilterBaris;
use Database\Seeders\DivisiSeeder;
use Database\Seeders\MasterKolomSeeder;
use Database\Seeders\PernyataanTemplateSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\ExcelFixture;

// Uji kinerja NFR-P01…P04 (TEST-059, TEST-131) di lingkungan lokal. Berat (±1 menit, ±330 MB
// untuk membuat file), jadi hanya dijalankan bila diminta:
//   PRISM_UJI_PERFORMA=1 php artisan test --compact tests/Feature/PerformaTest.php
// Hasil dicetak ke STDERR agar bisa dicatat di PRD (TASK-062).

function catatKinerja(string $teks): void
{
    fwrite(STDERR, "\n{$teks}");
}

// Paket berisi $jumlah kolom aktif pertama, didistribusikan ke divisi PIC
function distribusiUntukUnduh(Dataset $dataset, Divisi $divisi, int $jumlah): Distribusi
{
    $paket = PaketKolom::factory()->create();
    $paket->kolom()->attach(MasterKolom::where('is_active', true)->orderBy('urutan')->limit($jumlah)->pluck('id'));
    $pemberian = PemberianAkses::factory()->create(['paket_kolom_id' => $paket->id, 'divisi_id' => $divisi->id]);

    return Distribusi::factory()->for($pemberian)->create(['dataset_id' => $dataset->id]);
}

function unduhTerukur(Distribusi $distribusi): array
{
    gc_collect_cycles();
    memory_reset_peak_usage();
    $memoriAwal = memory_get_usage();

    $mulai = microtime(true);
    test()->postJson("/api/data-saya/{$distribusi->id}/unduh", [
        'pernyataan_template_id' => PernyataanTemplate::aktif()->id,
        'setuju' => true,
        'tujuan_penggunaan' => 'Uji kinerja unduhan data pegawai divisi',
        'bahasa' => 'id',
    ])->assertOk();

    return [microtime(true) - $mulai, (memory_get_peak_usage() - $memoriAwal) / 1048576];
}

test('unggah, impor, dan unduh 3.000 baris × 132 kolom (NFR-P02…P04, TEST-059, TEST-131)', function () {
    ini_set('memory_limit', '1G');
    Storage::fake('local');
    $this->seed([MasterKolomSeeder::class, PernyataanTemplateSeeder::class]);
    $this->actingAs(User::factory()->adminHr()->create());

    [$header, $baris] = ExcelFixture::pegawai(3000);
    $file = ExcelFixture::unggahan($header, $baris);
    unset($baris);

    // NFR-P02: unggah + baca header
    $mulai = microtime(true);
    $this->post('/api/dataset', ['judul' => 'Uji Performa', 'periode' => '2026-10', 'file' => $file], ['Accept' => 'application/json'])
        ->assertCreated();
    $durasiUnggah = microtime(true) - $mulai;
    catatKinerja(sprintf('NFR-P02 unggah + baca header %d kolom: %.1f detik (batas 15)', count($header), $durasiUnggah));

    // NFR-P03: impor
    gc_collect_cycles();
    memory_reset_peak_usage();
    $memoriAwal = memory_get_usage();
    $mulai = microtime(true);
    $this->postJson('/api/dataset/'.Dataset::sole()->id.'/impor', ['keputusan' => []])
        ->assertOk()
        ->assertJsonPath('jumlah_baris', 3000);
    $durasiImpor = microtime(true) - $mulai;
    $memoriImpor = (memory_get_peak_usage() - $memoriAwal) / 1048576;
    catatKinerja(sprintf('NFR-P03 impor 3.000×132: %.1f detik (batas 60), tambahan memori puncak %d MB (batas 512)', $durasiImpor, $memoriImpor));

    // NFR-P04: unduh lewat endpoint asli (pemeriksaan, ekspor, bukti, audit)
    $dataset = Dataset::sole();
    $dataset->forceFill(['status' => 'terbit', 'diterbitkan_pada' => now()])->save();
    $divisi = Divisi::factory()->create(['nama' => 'DIVISI KOMUNIKASI KORPORAT DAN TJSL']);
    $semua = distribusiUntukUnduh($dataset, $divisi, 132);
    $sebagian = distribusiUntukUnduh($dataset, Divisi::factory()->create(), 18);
    $this->actingAs(User::factory()->create(['divisi_id' => $divisi->id]));

    // Waktu query proyeksi saja, untuk membedakan beban database dari penulisan XLSX
    $mulai = microtime(true);
    $jumlahQuery = FilterBaris::barisPokok($dataset->id)->get(['data'])->count();
    catatKinerja(sprintf('  (query proyeksi 132 kolom: %.2f detik, %d baris)', microtime(true) - $mulai, $jumlahQuery));

    [$durasi132, $memori132] = unduhTerukur($semua);
    catatKinerja(sprintf('NFR-P04 unduh 3.000×132: %.1f detik (batas 15), tambahan memori puncak %d MB', $durasi132, $memori132));

    $this->actingAs(User::factory()->create(['divisi_id' => $sebagian->divisi_id]));
    [$durasi18, $memori18] = unduhTerukur($sebagian);
    catatKinerja(sprintf("NFR-P04 unduh 3.000×18: %.1f detik (batas 5), tambahan memori puncak %d MB\n", $durasi18, $memori18));

    expect($durasiUnggah)->toBeLessThan(15)
        ->and($durasiImpor)->toBeLessThan(60)
        ->and($memoriImpor)->toBeLessThan(512)
        ->and($durasi132)->toBeLessThan(15)
        ->and($durasi18)->toBeLessThan(5);
})->skip(! env('PRISM_UJI_PERFORMA'), 'Jalankan dengan PRISM_UJI_PERFORMA=1');

test('endpoint baca p95 ≤ 500 ms dengan volume data realistis (NFR-P01)', function () {
    // Volume ± satu tahun pemakaian: 89 divisi, 200 pengguna, 12 dataset, ±1.000 distribusi,
    // 3.000 bukti unduhan, 100.000 baris audit
    $this->seed([DivisiSeeder::class, MasterKolomSeeder::class, PernyataanTemplateSeeder::class]);
    $admin = User::factory()->adminHr()->create();
    $divisi = Divisi::all();
    $pic = $divisi->map(fn (Divisi $d) => User::factory()->create(['divisi_id' => $d->id]));
    User::factory()->count(200 - $pic->count() - 1)->create(['role' => 'pimpinan']);
    $kolomIds = MasterKolom::orderBy('urutan')->limit(18)->pluck('id');
    $pemberian = $divisi->map(fn (Divisi $d) => PemberianAkses::factory()->create([
        'divisi_id' => $d->id, 'paket_kolom_id' => PaketKolom::buatPaket($kolomIds, $admin->id)->id, 'diberikan_oleh' => $admin->id,
    ]));

    $template = PernyataanTemplate::aktif();
    $terbaru = null;
    foreach (range(1, 12) as $bulan) {
        $dataset = Dataset::factory()->terbit(0)->create([
            'periode' => sprintf('2025-%02d-01', $bulan), 'diterbitkan_pada' => now()->subMonths(12 - $bulan), 'jumlah_baris' => 3000,
        ]);
        $terbaru = $dataset;
        $distribusi = $pemberian->map(fn (PemberianAkses $p) => [
            'id' => (string) Str::uuid7(), 'pemberian_akses_id' => $p->id, 'dataset_id' => $dataset->id, 'divisi_id' => $p->divisi_id,
            'paket_kolom_id' => $p->paket_kolom_id, 'tersedia_pada' => now()->subMonths(12 - $bulan), 'berlaku_sampai' => now()->subMonths(12 - $bulan)->addDays(7),
            'status' => $bulan === 12 ? 'aktif' : 'kedaluwarsa', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('distribusi')->insert($distribusi->all());
        $unduhan = $distribusi->take(80)->flatMap(fn ($d, $i) => array_fill(0, 3, [
            'id' => (string) Str::uuid7(), 'distribusi_id' => $d['id'], 'user_id' => $pic[$i]->id, 'peran_pengunduh' => 'pic_divisi',
            'divisi_id' => $d['divisi_id'], 'divisi_nama' => $divisi[$i]->nama, 'dataset_id' => $dataset->id, 'paket_kolom_id' => $d['paket_kolom_id'],
            'pernyataan_template_id' => $template->id, 'pernyataan_versi' => 1, 'bahasa' => 'id', 'setuju' => true,
            'tujuan_penggunaan' => 'Rekap jumlah pegawai per unit kerja', 'kolom_diunduh' => json_encode([['kode' => 'nip', 'nama' => 'NIP']]),
            'jumlah_baris' => 3000, 'nama_file' => 'PRISM.xlsx', 'hash_file' => str_repeat('a', 64), 'ip_address' => '10.0.0.1',
            'created_at' => now()->subMonths(12 - $bulan)->subHour(),
        ]))->map(fn ($u) => ['id' => (string) Str::uuid7()] + $u);
        DB::table('pernyataan_unduhan')->insert($unduhan->all());
    }
    foreach (range(1, 100) as $_) {
        DB::table('audit_logs')->insert(array_map(fn ($i) => [
            'user_id' => $admin->id, 'action' => ['login', 'dataset_dilihat', 'data_diunduh', 'divisi_diubah'][$i % 4],
            'object_type' => 'Dataset', 'object_id' => (string) $terbaru->id, 'metadata' => json_encode(['halaman' => $i]),
            'ip_address' => '10.0.0.1', 'created_at' => now()->subMinutes($i),
        ], range(1, 1000)));
    }
    AuditLog::query()->count(); // pastikan tersimpan sebelum pengukuran

    $ukur = function (string $url, int $kali = 20): array {
        $durasi = [];
        foreach (range(1, $kali) as $_) {
            $mulai = microtime(true);
            $this->getJson($url)->assertOk();
            $durasi[] = (microtime(true) - $mulai) * 1000;
        }
        sort($durasi);

        return [$durasi[(int) ceil(0.95 * $kali) - 1], $durasi[intdiv($kali, 2)]];
    };

    $this->actingAs($admin);
    $endpoint = [
        '/api/divisi', '/api/users', '/api/kolom', '/api/dataset', "/api/dataset/{$terbaru->id}",
        '/api/pemberian-akses', '/api/distribusi', '/api/unduhan', '/api/audit-log',
        '/api/audit-log/pilihan', '/api/rekap/ringkasan', '/api/rekap/divisi', '/api/rekap/pengguna', '/api/pernyataan-template',
    ];
    $hasil = [];
    foreach ($endpoint as $url) {
        $hasil[$url] = $ukur($url);
    }
    $this->actingAs($pic[0]);
    $hasil['/api/data-saya (PIC)'] = $ukur('/api/data-saya?riwayat=1');
    $hasil['/api/unduhan (PIC)'] = $ukur('/api/unduhan');

    catatKinerja('NFR-P01 endpoint baca (p95 / median, ms; batas p95 500):');
    foreach ($hasil as $url => [$p95, $median]) {
        catatKinerja(sprintf('  %-52s %6.0f / %4.0f', $url, $p95, $median));
    }
    fwrite(STDERR, "\n");

    expect(collect($hasil)->filter(fn ($h) => $h[0] > 500)->keys()->all())->toBe([]);
})->skip(! env('PRISM_UJI_PERFORMA'), 'Jalankan dengan PRISM_UJI_PERFORMA=1');

test('v3: file 40 sheet ±200.000 baris — unggah, impor, unduh multi-sheet', function () {
    ini_set('memory_limit', '1G');
    Storage::fake('local');
    $this->seed([MasterKolomSeeder::class, PernyataanTemplateSeeder::class]);
    $this->actingAs(User::factory()->adminHr()->create());

    // Data pokok 3.000×132 + 39 sheet riwayat × 5.000 baris × 8 kolom (semua ber-NIP)
    [$header, $baris] = ExcelFixture::pegawai(3000);
    $sheet = ['Data Pegawai' => [$header, $baris]];
    foreach (range(1, 39) as $s) {
        $sheet[sprintf('Riwayat %02d', $s)] = [
            ['NIP', 'Uraian', 'Kode', 'Tanggal', 'Nilai', 'Unit', 'Keterangan', 'Status'],
            (function () use ($s) {
                foreach (range(1, 5000) as $i) {
                    yield [sprintf('9X%05dZZ', ($i % 3000) + 1), "Riwayat {$s} ke-{$i}", "K{$s}-{$i}", new DateTimeImmutable('2026-01-01 +'.($i % 300).' days'), $i * 1.5, 'UNIT '.($i % 40), null, $i % 2 ? 'AKTIF' : 'SELESAI'];
                }
            })(),
        ];
    }
    $file = ExcelFixture::banyakSheet($sheet);
    unset($baris, $sheet);
    catatKinerja(sprintf('v3 file uji: %.1f MB', $file->getSize() / 1048576));

    $mulai = microtime(true);
    $dataset = $this->post('/api/dataset', ['judul' => 'Uji Performa v3', 'periode' => '2026-10', 'file' => $file], ['Accept' => 'application/json'])
        ->assertCreated()->json();
    catatKinerja(sprintf('v3 unggah + baca header 40 sheet: %.1f detik', microtime(true) - $mulai));

    gc_collect_cycles();
    memory_reset_peak_usage();
    $memoriAwal = memory_get_usage();
    $mulai = microtime(true);
    $this->postJson("/api/dataset/{$dataset['id']}/impor", [
        'keputusan' => [],
        'keputusan_lembar' => collect($dataset['lembar'])->where('status_pemetaan', 'baru')->map(fn ($s) => ['posisi' => $s['posisi'], 'aksi' => 'lembar_baru'])->values()->all(),
    ])->assertOk()->assertJsonPath('jumlah_baris', 3000);
    catatKinerja(sprintf('v3 impor 3.000×132 + 39×5.000×8 (198.000 baris): %.1f detik, tambahan memori puncak %d MB',
        microtime(true) - $mulai, (memory_get_peak_usage() - $memoriAwal) / 1048576));

    $ds = Dataset::sole();
    $ds->forceFill(['status' => 'terbit', 'diterbitkan_pada' => now()])->save();
    $divisi = Divisi::factory()->create(['nama' => 'DIVISI KOMUNIKASI KORPORAT DAN TJSL']);
    $paket = PaketKolom::factory()->create();
    $paket->kolom()->attach(MasterKolom::where('is_active', true)->where(fn ($q) => $q->where('urutan', '<=', 18)->orWhere('kode', 'like', '%\_\_nip')->orWhere('kode', 'like', '%\_\_uraian'))->pluck('id'));
    $pemberian = PemberianAkses::factory()->create(['paket_kolom_id' => $paket->id, 'divisi_id' => $divisi->id]);
    $distribusi = Distribusi::factory()->for($pemberian)->create(['dataset_id' => $ds->id]);
    $this->actingAs(User::factory()->create(['divisi_id' => $divisi->id]));

    [$durasi, $memori] = unduhTerukur($distribusi);
    catatKinerja(sprintf("v3 unduh 40 sheet (3.000×18 + 39×5.000×2): %.1f detik, tambahan memori puncak %d MB\n", $durasi, $memori));

    expect($durasi)->toBeLessThan(60);
})->skip(! env('PRISM_UJI_PERFORMA'), 'Jalankan dengan PRISM_UJI_PERFORMA=1');
