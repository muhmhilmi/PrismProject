<?php

use App\Models\AuditLog;
use App\Models\Dataset;
use App\Models\Distribusi;
use App\Models\Divisi;
use App\Models\DivisiRiwayat;
use App\Models\PemberianAkses;
use App\Models\PernyataanTemplate;
use App\Models\PernyataanUnduhan;
use App\Models\User;
use Database\Seeders\PernyataanTemplateSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    Carbon::setTestNow('2026-11-05 03:00:00'); // 10:00 WIB
    $this->seed(PernyataanTemplateSeeder::class);
    $this->actingAs(User::factory()->pimpinan()->create());
    $this->dataset = Dataset::factory()->terbit(3000)->create(['judul' => 'Data Pegawai Oktober 2026', 'periode' => '2026-10-01', 'diterbitkan_pada' => now()->subDay()]);
});

function distribusiRekap(Dataset $dataset, string $namaDivisi, array $atribut = []): Distribusi
{
    $divisi = Divisi::factory()->create(['nama' => $namaDivisi]);
    $pemberian = PemberianAkses::factory()->create(['divisi_id' => $divisi->id]);

    return Distribusi::factory()->for($pemberian)->create(['dataset_id' => $dataset->id, ...$atribut]);
}

function unduhanRekap(Distribusi $distribusi, User $user, array $atribut = []): PernyataanUnduhan
{
    $template = PernyataanTemplate::aktif();
    $bukti = (new PernyataanUnduhan)->forceFill([
        'distribusi_id' => $distribusi->id, 'user_id' => $user->id, 'peran_pengunduh' => 'pic_divisi',
        'divisi_id' => $distribusi->divisi_id, 'divisi_nama' => $distribusi->divisi->nama, 'dataset_id' => $distribusi->dataset_id,
        'paket_kolom_id' => $distribusi->paket_kolom_id, 'pernyataan_template_id' => $template->id, 'pernyataan_versi' => $template->versi,
        'bahasa' => 'id', 'setuju' => true, 'tujuan_penggunaan' => 'Rekap jumlah pegawai per unit kerja',
        'kolom_diunduh' => [['kode' => 'nip', 'nama' => 'NIP']], 'jumlah_baris' => 3000, 'nama_file' => 'PRISM.xlsx',
        'hash_file' => str_repeat('b', 64), 'ip_address' => '10.0.0.5', 'created_at' => now(), ...$atribut,
    ]);
    $bukti->save();

    return $bukti;
}

describe('ringkasan (API-090)', function () {
    test('2 dari 3 distribusi sudah diunduh (TEST-114, AC-090-1)', function () {
        $a = distribusiRekap($this->dataset, 'DIVISI A');
        $b = distribusiRekap($this->dataset, 'DIVISI B');
        distribusiRekap($this->dataset, 'DIVISI C', ['status' => 'dicabut', 'status_berubah_pada' => now()]);
        $pic = User::factory()->create();
        unduhanRekap($a, $pic);
        unduhanRekap($a, $pic);
        unduhanRekap($b, $pic, ['created_at' => now()->subDays(31)]);
        // Dataset lain tidak dihitung di distribusi, tetapi unduhannya tetap masuk 30 hari terakhir
        unduhanRekap(distribusiRekap(Dataset::factory()->terbit()->create(['diterbitkan_pada' => now()->subMonth()]), 'DIVISI D'), $pic);
        User::factory()->create(['is_active' => false]);

        $this->getJson('/api/rekap/ringkasan')
            ->assertOk()
            ->assertJsonPath('dataset_terbaru.id', $this->dataset->id)
            ->assertJsonPath('dataset_terbaru.periode', '2026-10')
            ->assertJsonPath('dataset_terbaru.jumlah_baris', 3000)
            ->assertJsonPath('distribusi', ['total' => 3, 'aktif' => 2, 'sudah_unduh' => 2, 'belum_unduh' => 1])
            ->assertJsonPath('unduhan_30_hari', 3)
            // Pimpinan + PIC + 4 pemberi akses (factory); yang nonaktif tidak dihitung
            ->assertJsonPath('pengguna_aktif', User::where('is_active', true)->count());
    });

    test('tren unduhan 6 bulan terakhir per bulan kalender, bulan kosong bernilai 0', function () {
        $this->travelTo(now()->setDate(2026, 12, 4)->setTime(10, 0));
        $pic = User::factory()->create();
        $d = distribusiRekap($this->dataset, 'DIVISI A');
        unduhanRekap($d, $pic, ['created_at' => now()->subDay()]);
        unduhanRekap($d, $pic, ['created_at' => now()->subDays(2)]);
        unduhanRekap($d, $pic, ['created_at' => now()->setDate(2026, 9, 15)]);
        // 31 Juli 23.30 WIB masih Juli; lebih dari 6 bulan lalu tidak dihitung
        unduhanRekap($d, $pic, ['created_at' => now()->setDate(2026, 7, 31)->setTime(16, 30)]);
        unduhanRekap($d, $pic, ['created_at' => now()->setDate(2026, 5, 20)]);

        $this->getJson('/api/rekap/ringkasan')
            ->assertOk()
            ->assertJsonPath('tren_unduhan', [
                ['bulan' => '2026-07', 'jumlah' => 1], ['bulan' => '2026-08', 'jumlah' => 0], ['bulan' => '2026-09', 'jumlah' => 1],
                ['bulan' => '2026-10', 'jumlah' => 0], ['bulan' => '2026-11', 'jumlah' => 0], ['bulan' => '2026-12', 'jumlah' => 2],
            ]);
    });

    test('belum ada dataset terbit → dataset_terbaru null dan angka distribusi nol', function () {
        $this->dataset->forceFill(['status' => 'ditarik'])->save();

        $this->getJson('/api/rekap/ringkasan')
            ->assertOk()
            ->assertJsonPath('dataset_terbaru', null)
            ->assertJsonPath('distribusi', ['total' => 0, 'aktif' => 0, 'sudah_unduh' => 0, 'belum_unduh' => 0]);
    });
});

describe('per divisi (API-091)', function () {
    test('satu baris per distribusi dengan jumlah & pengunduh terakhir, urut nama divisi', function () {
        $b = distribusiRekap($this->dataset, 'DIVISI B', ['berlaku_sampai' => now()->subMinute(), 'tersedia_pada' => now()->subDays(7)]);
        $a = distribusiRekap($this->dataset, 'DIVISI A');
        $siti = User::factory()->create(['name' => 'Siti']);
        $budi = User::factory()->create(['name' => 'Budi']);
        unduhanRekap($a, $siti, ['created_at' => now()->subHours(2)]);
        unduhanRekap($a, $budi, ['created_at' => now()->subHour()]);

        $this->getJson('/api/rekap/divisi')
            ->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('data.0.divisi', ['id' => $a->divisi_id, 'nama' => 'DIVISI A'])
            ->assertJsonPath('data.0.mode', 'recurring')
            ->assertJsonPath('data.0.status_efektif', 'aktif')
            ->assertJsonPath('data.0.jumlah_unduhan', 2)
            ->assertJsonPath('data.0.pengunduh_terakhir', ['id' => $budi->id, 'name' => 'Budi'])
            ->assertJsonPath('data.0.unduhan_terakhir_pada', '2026-11-05T02:00:00.000000Z')
            ->assertJsonPath('data.1.divisi.nama', 'DIVISI B')
            ->assertJsonPath('data.1.status_efektif', 'kedaluwarsa')
            ->assertJsonPath('data.1.jumlah_unduhan', 0)
            ->assertJsonPath('data.1.pengunduh_terakhir', null)
            ->assertJsonPath('data.1.unduhan_terakhir_pada', null);
    });

    test('nama divisi = nama saat data dibagikan (BR-006), tanpa query per baris', function () {
        $d = distribusiRekap($this->dataset, 'DIVISI BARU', ['tersedia_pada' => now()->subDays(3), 'berlaku_sampai' => now()->addDays(4)]);
        DivisiRiwayat::create(['divisi_id' => $d->divisi_id, 'nama_lama' => 'DIVISI LAMA', 'nama_baru' => 'DIVISI BARU', 'berlaku_mulai' => now()->subDay()]);
        foreach (range(1, 5) as $i) {
            distribusiRekap($this->dataset, "DIVISI X{$i}");
        }

        DB::enableQueryLog();
        $this->getJson('/api/rekap/divisi')->assertOk()->assertJsonPath('data.0.divisi.nama', 'DIVISI LAMA');
        $jumlahQuery = count(DB::getQueryLog());

        foreach (range(6, 15) as $i) {
            distribusiRekap($this->dataset, "DIVISI X{$i}");
        }
        DB::flushQueryLog();
        $this->getJson('/api/rekap/divisi')->assertOk();

        expect(count(DB::getQueryLog()))->toBe($jumlahQuery);
    });

    test('dataset bisa dipilih; dataset tidak ada → 422', function () {
        $lama = Dataset::factory()->terbit()->create(['diterbitkan_pada' => now()->subMonth()]);
        $d = distribusiRekap($lama, 'DIVISI LAMA');
        distribusiRekap($this->dataset, 'DIVISI SEKARANG');

        $this->getJson("/api/rekap/divisi?dataset_id={$lama->id}")->assertJsonPath('data.*.id', [$d->id]);
        $this->getJson('/api/rekap/divisi?dataset_id=00000000-0000-0000-0000-000000000000')->assertUnprocessable();
    });
});

describe('per individu (API-092)', function () {
    test('angka sama dengan hitungan bukti pada rentang yang sama (TEST-116, AC-090-3)', function () {
        $a = distribusiRekap($this->dataset, 'DIVISI A');
        $lain = distribusiRekap(Dataset::factory()->terbit()->create(['diterbitkan_pada' => now()->subMonth()]), 'DIVISI A2');
        $siti = User::factory()->create(['name' => 'Siti']);
        $budi = User::factory()->create(['name' => 'Budi']);
        unduhanRekap($a, $siti, ['created_at' => now()->subHours(3)]);
        unduhanRekap($a, $siti, ['created_at' => now()->subHours(2)]);
        unduhanRekap($lain, $siti, ['created_at' => now()->subDays(29)->startOfDay()->addHours(-7)]); // awal hari ke-30 (WIB)
        unduhanRekap($a, $budi, ['created_at' => now()->subHour()]);
        unduhanRekap($a, $budi, ['created_at' => now()->subDays(31)]); // di luar 30 hari

        $respons = $this->getJson('/api/rekap/pengguna')->assertOk()
            ->assertJsonPath('total', 3)
            ->assertJsonPath('data.0.user', ['id' => $siti->id, 'name' => 'Siti', 'email' => $siti->email])
            ->assertJsonPath('data.0.divisi', ['id' => $a->divisi_id, 'nama' => 'DIVISI A'])
            ->assertJsonPath('data.0.jumlah_unduhan', 2)
            ->assertJsonPath('data.0.jumlah_dataset', 1)
            ->assertJsonPath('data.0.unduhan_terakhir_pada', '2026-11-05T01:00:00.000000Z');

        // Total rekap = jumlah bukti dalam rentang default (30 hari WIB)
        $dari = Carbon::parse('2026-10-07', 'Asia/Jakarta')->startOfDay()->utc();
        expect(collect($respons->json('data'))->sum('jumlah_unduhan'))
            ->toBe(PernyataanUnduhan::where('created_at', '>=', $dari)->count());

        $this->getJson("/api/rekap/pengguna?divisi_id={$a->divisi_id}&dari=2026-11-05&sampai=2026-11-05")
            ->assertJsonPath('total', 2)
            ->assertJsonPath('data.*.jumlah_unduhan', [2, 1]);
    });
});

test('PIC ditolak di semua rekap (TEST-115, AC-090-2)', function (string $url) {
    $this->actingAs(User::factory()->create());
    $this->getJson($url)->assertForbidden();
})->with(['/api/rekap/ringkasan', '/api/rekap/divisi', '/api/rekap/pengguna']);

test('Admin HR boleh melihat rekap', function () {
    $this->actingAs(User::factory()->adminHr()->create());
    $this->getJson('/api/rekap/ringkasan')->assertOk();
});

describe('beranda (Dashboard)', function () {
    test('statistik: dataset terbit, divisi yang punya akses aktif, unduhan 7 hari', function () {
        Dataset::factory()->terbit()->create(['periode' => '2026-09-01', 'diterbitkan_pada' => now()->subMonth()]);
        Dataset::factory()->create(['periode' => '2026-11-01']); // draft
        $a = distribusiRekap($this->dataset, 'DIVISI B KEUANGAN');
        $b = distribusiRekap($this->dataset, 'DIVISI A AKUNTANSI');
        PemberianAkses::factory()->dicabut()->create(['divisi_id' => Divisi::factory()->create(['nama' => 'DIVISI C'])->id]);
        $pic = User::factory()->create();
        unduhanRekap($a, $pic, ['created_at' => now()->subDays(6)]);
        unduhanRekap($b, $pic);
        unduhanRekap($b, $pic, ['created_at' => now()->subDays(8)]);

        $this->getJson('/api/rekap/beranda')
            ->assertOk()
            ->assertJsonPath('statistik', [
                'dataset_terbit' => 2,
                'divisi_berakses' => 2,
                'contoh_divisi' => ['DIVISI A AKUNTANSI', 'DIVISI B KEUANGAN'],
                'unduhan_7_hari' => 2,
            ]);
    });

    test('aktivitas: 5 terakhir dari aksi penting dengan label objek & pelaku', function () {
        $admin = User::factory()->adminHr()->create(['name' => 'Siti Pratiwi']);
        $pic = User::factory()->create(['name' => 'Budi Santoso']);
        $d = distribusiRekap($this->dataset, 'DIVISI AKUNTANSI');
        $bukti = unduhanRekap($d, $pic);
        $catat = function (string $aksi, ?User $user, ?object $objek, array $metadata, int $menitLalu) {
            $log = (new AuditLog)->forceFill([
                'action' => $aksi, 'user_id' => $user?->id, 'object_type' => $objek ? class_basename($objek) : null,
                'object_id' => $objek?->getKey(), 'metadata' => $metadata, 'created_at' => now()->subMinutes($menitLalu),
            ]);
            $log->save();
        };
        $catat('data_diunduh', $pic, $bukti, ['divisi' => 'DIVISI AKUNTANSI', 'dataset_id' => $this->dataset->id], 10);
        $catat('login', $pic, null, [], 5); // bukan aktivitas dashboard
        $catat('akses_dicabut', $admin, $d->pemberianAkses, ['alasan' => 'Tidak dibutuhkan lagi.'], 45);
        $catat('dataset_diunggah', $admin, $this->dataset, [], 120);
        $catat('pernyataan_template_dibuat', $admin, PernyataanTemplate::aktif(), ['versi' => 1], 240);
        $catat('distribusi_kedaluwarsa', null, $d, ['aktor' => 'system'], 1); // bukan aktivitas dashboard
        $catat('dataset_diterbitkan', $admin, $this->dataset, [], 300);
        $catat('dataset_ditarik', $admin, $this->dataset, [], 400); // ke-6, terpotong

        $respons = $this->getJson('/api/rekap/beranda')->assertOk();

        expect(collect($respons->json('aktivitas'))->pluck('action')->all())
            ->toBe(['data_diunduh', 'akses_dicabut', 'dataset_diunggah', 'pernyataan_template_dibuat', 'dataset_diterbitkan']);
        $respons
            ->assertJsonPath('aktivitas.0.pelaku', ['id' => $pic->id, 'nama' => 'Budi Santoso', 'peran' => 'pic_divisi', 'divisi' => 'DIVISI AKUNTANSI'])
            ->assertJsonPath('aktivitas.0.objek', ['jenis' => 'unduhan', 'id' => $bukti->id, 'label' => 'Data Pegawai Oktober 2026', 'dataset_id' => $this->dataset->id])
            ->assertJsonPath('aktivitas.1.pelaku.peran', 'admin_hr')
            ->assertJsonPath('aktivitas.1.pelaku.divisi', null)
            ->assertJsonPath('aktivitas.1.objek', ['jenis' => 'akses', 'id' => $d->pemberian_akses_id, 'label' => 'DIVISI AKUNTANSI'])
            ->assertJsonPath('aktivitas.2.objek', ['jenis' => 'dataset', 'id' => $this->dataset->id, 'label' => 'Data Pegawai Oktober 2026'])
            ->assertJsonPath('aktivitas.3.objek.label', '1');
    });

    test('aktivitas permintaan data diberi nomor permintaan sebagai label', function () {
        $id = (string) Str::uuid();
        (new AuditLog)->forceFill([
            'action' => 'permintaan_diajukan', 'user_id' => User::factory()->create()->id, 'object_type' => 'PermintaanData',
            'object_id' => $id, 'metadata' => ['nomor' => 7, 'jenis' => 'akses_baru'],
        ])->save();

        $this->getJson('/api/rekap/beranda')
            ->assertOk()
            ->assertJsonPath('aktivitas.0.objek', ['jenis' => 'permintaan', 'id' => $id, 'label' => '#7']);
    });

    test('belum ada aktivitas', function () {
        $this->getJson('/api/rekap/beranda')->assertOk()->assertJsonPath('aktivitas', []);
    });
});
