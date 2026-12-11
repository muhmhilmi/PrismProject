<?php

use App\Models\AuditLog;
use App\Models\Dataset;
use App\Models\DatasetBaris;
use App\Models\Distribusi;
use App\Models\Divisi;
use App\Models\MasterKolomAlias;
use App\Models\Notifikasi;
use App\Models\User;
use App\Services\PemeriksaKualitas;
use App\Services\RantaiAudit;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\DataV2;
use Tests\Support\ExcelFixture;

describe('gerbang kualitas data (FR-110…FR-112)', function () {
    test('perbandingan dengan dataset terbit sebelumnya: jumlah baris, NIP hilang, keterisian turun', function () {
        DataV2::dataset(['periode' => '2026-09-01']);
        // Bulan ini: 6 dari 10 pegawai, kolom unit kosong semua
        $baris = collect(DataV2::baris())->take(6)->map(fn ($b) => [...$b, 'unit' => ''])->all();
        $dataset = DataV2::dataset(['periode' => '2026-10-01', 'status' => 'siap'], $baris);

        $hasil = app(PemeriksaKualitas::class)->periksa($dataset);
        $temuan = collect($hasil['temuan'])->keyBy(fn ($t) => $t['kode'].($t['kolom'] ?? ''));

        expect($hasil['pembanding']['periode'])->toBe('2026-09')
            ->and($hasil['ringkasan'])->toMatchArray(['jumlah_baris' => 6, 'jumlah_baris_pembanding' => 10, 'nip_baru' => 0, 'nip_hilang' => 4])
            ->and($temuan['JUMLAH_BARIS_BERUBAH'])->toMatchArray(['tingkat' => 'kritis', 'nilai' => ['sebelum' => 10, 'sesudah' => 6, 'persen' => -40.0]])
            ->and($temuan['NIP_HILANG']['tingkat'])->toBe('kritis')
            ->and($temuan['KETERISIAN_TURUNunit'])->toMatchArray(['tingkat' => 'kritis', 'nilai' => ['sebelum' => 100.0, 'sesudah' => 0.0]])
            // Hanya angka & kode kolom, tidak pernah nilai data pegawai
            ->and(json_encode($hasil))->not->toContain('9000ZY');
    });

    test('pola NIK di kolom berklasifikasi umum = kritis; di kolom pribadi = peringatan', function () {
        $kolom = DataV2::kolom();
        $kolom['unit']->update(['klasifikasi' => 'umum']);
        $kolom['nama_lengkap']->update(['klasifikasi' => 'pribadi']);
        $baris = collect(DataV2::baris())->map(fn ($b) => [...$b, 'unit' => $b['nik'], 'nama_lengkap' => $b['nik']])->all();
        $dataset = DataV2::dataset(['status' => 'siap'], $baris);

        $temuan = collect(app(PemeriksaKualitas::class)->periksa($dataset)['temuan'])->where('kode', 'POLA_SENSITIF')->keyBy('kolom');

        expect($temuan['unit'])->toMatchArray(['tingkat' => 'kritis', 'nilai' => ['pola' => 'nik_npwp', 'persen' => 100.0, 'klasifikasi' => 'umum', 'sampel' => 10]])
            ->and($temuan['nama_lengkap']['tingkat'])->toBe('peringatan')
            // Kolom yang sudah sensitif tidak diperiksa
            ->and($temuan->has('nik'))->toBeFalse();
    });

    test('impor menyimpan hasil pemeriksaan; terbit ditolak sampai temuan kritis dikonfirmasi', function () {
        Storage::fake('local');
        DataV2::kolom()->each(fn ($k) => MasterKolomAlias::create(['master_kolom_id' => $k->id, 'nama' => $k->nama, 'sumber' => 'seed']));
        $baris = collect(DataV2::baris())->map(fn ($b) => [$b['nip'], $b['nama_lengkap'], $b['jenjang'], $b['nik'], $b['nik']])->values()->all();
        $admin = User::factory()->adminHr()->create();
        $this->actingAs($admin)->post('/api/dataset', [
            'judul' => 'Data Pegawai Oktober 2026', 'periode' => '2026-10',
            // Kolom "Organizational Unit" (umum) berisi NIK
            'file' => ExcelFixture::unggahan(['NIP', 'Nama Lengkap', 'Jenjang - Main Grp Text', 'Organizational Unit', 'Nomor KTP'], $baris),
        ], ['Accept' => 'application/json'])->assertCreated();
        $dataset = Dataset::latest()->firstOrFail();

        $this->postJson("/api/dataset/{$dataset->id}/impor", ['keputusan' => []])->assertOk()
            ->assertJsonPath('perlu_konfirmasi_kualitas', true)
            ->assertJsonPath('kualitas.temuan.0.kode', 'POLA_SENSITIF');

        $this->postJson("/api/dataset/{$dataset->id}/terbitkan")->assertConflict()->assertJsonPath('code', 'KUALITAS_PERLU_KONFIRMASI');
        $this->postJson("/api/dataset/{$dataset->id}/konfirmasi-kualitas", ['alasan' => 'singkat'])->assertJsonValidationErrors('alasan');
        $this->postJson("/api/dataset/{$dataset->id}/konfirmasi-kualitas", ['alasan' => 'Kolom unit sudah diganti klasifikasinya menjadi sensitif'])
            ->assertOk()->assertJsonPath('perlu_konfirmasi_kualitas', false)->assertJsonPath('kualitas_dikonfirmasi_oleh.id', $admin->id);
        $this->postJson("/api/dataset/{$dataset->id}/terbitkan")->assertOk()->assertJsonPath('status', 'terbit');

        expect(AuditLog::where('action', 'kualitas_dikonfirmasi')->sole()->metadata['temuan_kritis'])->toBe(['POLA_SENSITIF']);
    });

    test('pemisahan tugas: pengunggah tidak boleh menerbitkan datasetnya sendiri bila aktif', function () {
        config(['prism.pemisahan_tugas' => true]);
        $pengunggah = User::factory()->adminHr()->create();
        $dataset = Dataset::factory()->siap()->create(['diunggah_oleh' => $pengunggah->id]);

        $this->actingAs($pengunggah)->postJson("/api/dataset/{$dataset->id}/terbitkan")->assertForbidden()->assertJsonPath('code', 'PEMISAHAN_TUGAS');
        $this->actingAs(User::factory()->adminHr()->create())->postJson("/api/dataset/{$dataset->id}/terbitkan")->assertOk();
    });

    test('saran klasifikasi kolom baru dari nama header', function (string $header, string $saran) {
        expect(PemeriksaKualitas::saranKlasifikasi($header))->toBe($saran);
    })->with([
        ['No. KTP', 'sensitif'], ['Nomor Rekening Bank', 'sensitif'], ['Tanggal Lahir', 'pribadi'],
        ['Email Kantor', 'pribadi'], ['Nama Unit Kerja', 'pribadi'], ['Org.unit', 'umum'], ['Kolom Misterius', 'sensitif'],
    ]);
});

describe('rantai hash audit (FR-160)', function () {
    test('setiap baris disegel berurutan dan verifikasi utuh', function () {
        AuditLog::record('uji_satu', null, ['a' => 1]);
        AuditLog::record('uji_dua');
        RantaiAudit::segel();

        $baris = AuditLog::orderBy('urutan_rantai')->get();
        expect($baris->pluck('urutan_rantai')->all())->toBe([1, 2])
            ->and($baris[1]->hash_sebelumnya)->toBe($baris[0]->hash)
            ->and(RantaiAudit::verifikasi())->toMatchArray(['baris_disegel' => 2, 'belum_disegel' => 0, 'rusak' => []]);
    });

    test('isi yang diubah langsung di database terdeteksi', function () {
        AuditLog::record('data_diunduh', null, ['jumlah_baris' => 100]);
        AuditLog::record('uji_dua');
        RantaiAudit::segel();

        DB::statement('ALTER TABLE audit_logs DISABLE TRIGGER audit_logs_tolak_ubah');
        DB::table('audit_logs')->where('action', 'data_diunduh')->update(['metadata' => json_encode(['jumlah_baris' => 1])]);
        DB::statement('ALTER TABLE audit_logs ENABLE TRIGGER audit_logs_tolak_ubah');

        expect(RantaiAudit::verifikasi()['rusak'])->toBe([['urutan' => 1, 'id' => AuditLog::where('action', 'data_diunduh')->value('id'), 'alasan' => 'isi_berubah']]);
        $this->artisan('prism:verifikasi-audit')->assertExitCode(1);
    });

    test('trigger hanya mengizinkan penyegelan sekali; isi tetap tidak bisa diubah', function () {
        AuditLog::record('uji');
        RantaiAudit::segel();
        $id = AuditLog::value('id');

        // Savepoint per percobaan agar transaksi test tetap bisa dipakai setelah error
        $ditolak = fn (Closure $aksi) => expect(fn () => DB::transaction($aksi))->toThrow(QueryException::class);
        $ditolak(fn () => DB::table('audit_logs')->where('id', $id)->update(['hash' => str_repeat('0', 64)]));
        $ditolak(fn () => DB::table('audit_logs')->where('id', $id)->delete());

        // Baris yang belum disegel (insert langsung, tanpa event model): mengubah isi sambil menyegel tetap ditolak
        $baru = DB::table('audit_logs')->insertGetId(['action' => 'belum_disegel', 'created_at' => now()]);
        $ditolak(fn () => DB::table('audit_logs')->where('id', $baru)->update(['action' => 'diubah', 'hash' => str_repeat('1', 64), 'urutan_rantai' => 99]));
        // Penyegelan yang sah tetap berjalan
        expect(RantaiAudit::segel())->toBe(1);
    });

    test('endpoint integritas untuk Admin & Pimpinan', function () {
        AuditLog::record('uji');
        $this->actingAs(User::factory()->create(['role' => 'pimpinan']))->getJson('/api/audit-log/integritas')
            ->assertOk()->assertJsonPath('utuh', true)->assertJsonPath('belum_disegel', 0);
    });
});

describe('notifikasi in-app (FR-140, FR-141)', function () {
    test('distribusi baru memberi tahu PIC aktif divisi penerima; baca & baca semua', function () {
        DataV2::kolom();
        $divisi = Divisi::factory()->create();
        $pic = User::factory()->create(['divisi_id' => $divisi->id]);
        User::factory()->create(['divisi_id' => $divisi->id, 'is_active' => false]);
        DataV2::dataset();

        $this->actingAs(User::factory()->adminHr()->create())->postJson('/api/pemberian-akses', [
            'kolom_ids' => [DataV2::kolom()['nip']->id], 'divisi_ids' => [$divisi->id], 'mode' => 'recurring',
        ])->assertCreated();

        expect(Notifikasi::where('jenis', 'dataset_tersedia')->pluck('user_id')->all())->toBe([$pic->id]);

        $this->actingAs($pic)->getJson('/api/notifikasi')->assertOk()->assertJsonPath('jumlah_belum_dibaca', 1)->assertJsonPath('data.0.tautan', '/data-saya');
        $id = Notifikasi::value('id');
        $this->actingAs(User::factory()->create())->postJson("/api/notifikasi/{$id}/baca")->assertNotFound();
        $this->actingAs($pic)->postJson('/api/notifikasi/baca-semua')->assertOk()->assertJsonPath('ditandai', 1);
        $this->getJson('/api/notifikasi')->assertJsonPath('jumlah_belum_dibaca', 0);
    });

    test('pengingat akses segera berakhir hanya sekali per distribusi & hanya bila belum diunduh', function () {
        $s = DataV2::distribusi();
        $s['distribusi']->update(['berlaku_sampai' => now()->addHours(10)]);

        $this->artisan('prism:pengingat-akses')->assertSuccessful();
        $this->artisan('prism:pengingat-akses')->assertSuccessful();

        expect(Notifikasi::where('jenis', 'akses_segera_berakhir')->where('user_id', $s['pic']->id)->count())->toBe(1);
    });
});

describe('retensi data (FR-113)', function () {
    test('nonaktif secara default', function () {
        $dataset = DataV2::dataset(['periode' => '2020-01-01']);
        $this->artisan('prism:retensi-data')->assertSuccessful();

        expect(DatasetBaris::where('dataset_id', $dataset->id)->count())->toBe(10);
    });

    test('isi baris lama dimusnahkan, metadata & bukti tetap; dataset dengan distribusi berlaku dilewati', function () {
        config(['prism.retensi_bulan' => 12]);
        $lama = DataV2::dataset(['periode' => '2020-01-01']);
        $masihDipakai = DataV2::distribusi(dataset: DataV2::dataset(['periode' => '2020-02-01']));
        $baru = DataV2::dataset(['periode' => now()->startOfMonth()]);

        $this->artisan('prism:retensi-data')->assertSuccessful();

        expect(DatasetBaris::where('dataset_id', $lama->id)->count())->toBe(0)
            ->and($lama->fresh()->data_dimusnahkan_pada)->not->toBeNull()
            ->and($lama->fresh()->jumlah_baris)->toBe(10)
            ->and(DatasetBaris::where('dataset_id', $masihDipakai['dataset']->id)->count())->toBe(10)
            ->and(DatasetBaris::where('dataset_id', $baru->id)->count())->toBe(10)
            ->and(AuditLog::where('action', 'data_dataset_dimusnahkan')->where('object_id', $lama->id)->exists())->toBeTrue();
    });

    test('distribusi atas dataset yang sudah dimusnahkan tidak bisa diunduh', function () {
        $s = DataV2::distribusi();
        $s['dataset']->forceFill(['data_dimusnahkan_pada' => now()])->save();
        $this->actingAs($s['pic']);

        $this->postJson("/api/data-saya/{$s['distribusi']->id}/pratinjau")->assertStatus(410);
        expect(Distribusi::count())->toBe(1);
    });
});
