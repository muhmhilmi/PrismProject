<?php

use App\Models\AuditLog;
use App\Models\Divisi;
use App\Models\Notifikasi;
use App\Models\PernyataanTemplate;
use App\Models\PernyataanUnduhan;
use App\Models\User;
use Database\Seeders\PernyataanTemplateSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Support\DataV2;

beforeEach(function () {
    Storage::fake('local');
    $this->seed(PernyataanTemplateSeeder::class);
    // Rabu 10.00 WIB: dalam jam kerja, agar penanda luar_jam_kerja tidak muncul kecuali diuji
    Carbon::setTestNow('2026-11-04 03:00:00');
});

function unduhV2(string $distribusiId, array $data = [])
{
    return test()->postJson("/api/data-saya/{$distribusiId}/unduh", [
        'pernyataan_template_id' => PernyataanTemplate::aktif()->id,
        'setuju' => true,
        'tujuan_penggunaan' => 'Penyusunan daftar wajib lapor LHKPN tahun 2026',
        'bahasa' => 'id',
        ...$data,
    ]);
}

function lembarData($response): array
{
    return IOFactory::load($response->baseResponse->getFile()->getPathname())->getSheetByName('Data')->toArray(null, false, false, false);
}

describe('filter akses divisi & penyamaran (FR-131)', function () {
    test('file hanya memuat baris yang lolos filter akses; kolom samarkan tersamar', function () {
        $s = DataV2::distribusi(samarkan: ['nik'], filter: DataV2::filter(
            [DataV2::syarat('jenjang', 'manajemen atas')],
            [DataV2::syarat('jenjang', 'FUNGSIONAL'), DataV2::syarat('unit', 'pengadaan', 'mengandung')],
        ));
        $this->actingAs($s['pic']);

        $isi = lembarData(unduhV2($s['distribusi']->id)->assertOk());

        // 2 manajemen atas + 3 fungsional di unit yang mengandung PENGADAAN
        expect($isi)->toHaveCount(6)
            ->and($isi[0])->toBe(['NIP', 'Nama Lengkap', 'Jenjang - Main Grp Text', 'Organizational Unit', 'Nomor KTP'])
            ->and(collect($isi)->skip(1)->pluck(4)->all())->each->toMatch('/^32\*{12}\d{2}$/')
            ->and(collect($isi)->skip(1)->pluck(2)->unique()->sort()->values()->all())->toBe(['FUNGSIONAL', 'MANAJEMEN ATAS']);

        $bukti = PernyataanUnduhan::sole();
        expect($bukti->jumlah_baris)->toBe(5)
            ->and($bukti->kolom_disamarkan)->toBe(['nik'])
            ->and($bukti->filter_baris)->toHaveCount(1);
    });

    test('detail Data Saya menyebut jumlah baris setelah filter & uraian cakupan', function () {
        $s = DataV2::distribusi(filter: DataV2::filter([DataV2::syarat('jenjang', 'MANAJEMEN MENENGAH')]));
        $this->actingAs($s['pic']);

        $this->getJson("/api/data-saya/{$s['distribusi']->id}")
            ->assertOk()
            ->assertJsonPath('jumlah_baris', 3)
            ->assertJsonPath('filter_akses', '(Jenjang - Main Grp Text = MANAJEMEN MENENGAH)');
    });

    test('filter yang memakai kolom tidak dapat difilter ditolak saat memberi akses', function () {
        $kolom = DataV2::kolom();
        DataV2::dataset();
        $this->actingAs(User::factory()->adminHr()->create());

        $this->postJson('/api/pemberian-akses', [
            'kolom_ids' => [$kolom['nip']->id], 'divisi_ids' => [Divisi::factory()->create()->id], 'mode' => 'recurring',
            'filter_baris' => DataV2::filter([DataV2::syarat('nama_lengkap', 'Budi')]),
        ])->assertUnprocessable()->assertJsonValidationErrors('filter_baris');
    });

    test('kolom samarkan harus bagian dari kolom paket', function () {
        $kolom = DataV2::kolom();
        $this->actingAs(User::factory()->adminHr()->create());

        $this->postJson('/api/pemberian-akses', [
            'kolom_ids' => [$kolom['nip']->id], 'samarkan_ids' => [$kolom['nik']->id],
            'divisi_ids' => [Divisi::factory()->create()->id], 'mode' => 'recurring',
        ])->assertUnprocessable()->assertJsonValidationErrors('samarkan_ids.0');
    });
});

describe('persempit sebelum unduh (FR-151)', function () {
    test('kolom & filter pilihan PIC mempersempit file dan tercatat di bukti', function () {
        $s = DataV2::distribusi();
        $this->actingAs($s['pic']);

        $isi = lembarData(unduhV2($s['distribusi']->id, [
            'kolom' => ['nip', 'jenjang'],
            'filter' => DataV2::filter([DataV2::syarat('unit', 'DIVISI AKUNTANSI')]),
        ])->assertOk());

        expect($isi)->toBe([['NIP', 'Jenjang - Main Grp Text'], ['9000ZY', 'MANAJEMEN ATAS'], ['9002ZY', 'MANAJEMEN MENENGAH'], ['9008ZY', 'FUNGSIONAL']]);
        expect(PernyataanUnduhan::sole()->kolom_diunduh)->toBe([['kode' => 'nip', 'nama' => 'NIP'], ['kode' => 'jenjang', 'nama' => 'Jenjang - Main Grp Text']]);
    });

    test('kolom di luar paket ditolak tanpa bukti', function () {
        $s = DataV2::distribusi(['nip', 'jenjang']);
        $this->actingAs($s['pic']);

        unduhV2($s['distribusi']->id, ['kolom' => ['nip', 'nik']])->assertUnprocessable()->assertJsonPath('code', 'KOLOM_DI_LUAR_PAKET');
        expect(PernyataanUnduhan::count())->toBe(0);
    });

    test('filter PIC tidak boleh memakai kolom tersamar atau kolom di luar paket', function (array $paket, array $samar) {
        $s = DataV2::distribusi($paket, $samar);
        $this->actingAs($s['pic']);

        unduhV2($s['distribusi']->id, ['filter' => DataV2::filter([DataV2::syarat('unit', 'DIVISI AKUNTANSI')])])
            ->assertUnprocessable()->assertJsonValidationErrors('filter');
    })->with([
        'unit tidak ada di paket' => [['nip', 'jenjang'], []],
        'unit disamarkan' => [['nip', 'unit'], ['unit']],
    ]);

    test('pratinjau jumlah baris & nilai unik kolom', function () {
        $s = DataV2::distribusi(filter: DataV2::filter([DataV2::syarat('jenjang', 'FUNGSIONAL')]));
        $this->actingAs($s['pic']);

        $this->postJson("/api/data-saya/{$s['distribusi']->id}/pratinjau", ['filter' => DataV2::filter([DataV2::syarat('unit', 'PENGADAAN', 'mengandung')])])
            ->assertOk()->assertExactJson(['jumlah_baris' => 3]);
        // Nilai unik hanya dari baris yang boleh dilihat divisi
        $this->getJson("/api/data-saya/{$s['distribusi']->id}/nilai/unit")
            ->assertOk()->assertExactJson(['nilai' => ['DIVISI AKUNTANSI', 'DIVISI ANGGARAN', 'DIVISI PENGADAAN', 'DIVISI PENGADAAN PEMBANGKIT']]);
        $this->getJson("/api/data-saya/{$s['distribusi']->id}/nilai/nama_lengkap")->assertUnprocessable();
    });

    test('PIC divisi lain tidak bisa pratinjau', function () {
        $s = DataV2::distribusi();
        $this->actingAs(User::factory()->create(['divisi_id' => Divisi::factory()->create()->id]));

        $this->postJson("/api/data-saya/{$s['distribusi']->id}/pratinjau")->assertForbidden();
    });
});

describe('ringkasan agregat (FR-153)', function () {
    test('kelompok di bawah ambang disembunyikan & tercatat di audit tanpa nilai data', function () {
        config(['prism.ambang_sel_kecil' => 3]);
        $s = DataV2::distribusi();
        $this->actingAs($s['pic']);

        $hasil = $this->postJson("/api/data-saya/{$s['distribusi']->id}/agregasi", ['dimensi' => ['jenjang']])
            ->assertOk()->assertJsonPath('total', 10)->json('kelompok');

        expect(collect($hasil)->mapWithKeys(fn ($k) => [$k['nilai'][0] => $k['jumlah']])->all())
            ->toBe(['FUNGSIONAL' => 5, 'MANAJEMEN MENENGAH' => 3, 'MANAJEMEN ATAS' => null]);

        $log = AuditLog::where('action', 'agregasi_dilihat')->sole();
        expect($log->metadata['dimensi'])->toBe(['jenjang'])
            ->and(json_encode($log->metadata))->not->toContain('FUNGSIONAL');
    });

    test('dimensi harus kolom yang boleh disaring', function () {
        $s = DataV2::distribusi();
        $this->actingAs($s['pic']);

        $this->postJson("/api/data-saya/{$s['distribusi']->id}/agregasi", ['dimensi' => ['nik']])->assertUnprocessable();
    });
});

describe('anomali unduhan (FR-161)', function () {
    test('unduhan wajar tidak ditandai', function () {
        $s = DataV2::distribusi();
        $this->actingAs($s['pic']);

        unduhV2($s['distribusi']->id)->assertOk();
        expect(PernyataanUnduhan::sole()->anomali)->toBeNull()
            ->and(Notifikasi::where('jenis', 'anomali_unduhan')->count())->toBe(0);
    });

    test('tujuan disalin persis, setelah reset password, dan di luar jam kerja ditandai & admin diberi tahu', function () {
        $s = DataV2::distribusi();
        $admin = User::factory()->adminHr()->create();
        $pimpinan = User::factory()->create(['role' => 'pimpinan']);
        $this->actingAs($s['pic']);
        unduhV2($s['distribusi']->id)->assertOk();

        AuditLog::create(['user_id' => $admin->id, 'action' => 'password_direset', 'object_type' => 'User', 'object_id' => (string) $s['pic']->id]);
        Carbon::setTestNow('2026-11-04 15:30:00'); // 22.30 WIB
        unduhV2($s['distribusi']->id, ['tujuan_penggunaan' => '  penyusunan DAFTAR wajib lapor LHKPN   tahun 2026 '])->assertOk();

        expect(PernyataanUnduhan::latest('created_at')->first()->anomali)->toBe(['setelah_reset_password', 'tujuan_berulang', 'luar_jam_kerja'])
            // Semua Admin HR & Pimpinan aktif, bukan PIC
            ->and(Notifikasi::where('jenis', 'anomali_unduhan')->pluck('user_id')->all())->toContain($admin->id, $pimpinan->id)->not->toContain($s['pic']->id);

        $this->actingAs($admin)->getJson('/api/rekap/anomali?jenis=tujuan_berulang')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.user.id', $s['pic']->id);
    });

    test('lonjakan unduhan dalam satu jam', function () {
        config(['prism.anomali.lonjakan_per_jam' => 3, 'prism.rate_limit_unduh_per_menit' => 100]);
        $s = DataV2::distribusi();
        $this->actingAs($s['pic']);
        foreach (['pertama untuk rekap unit kerja', 'kedua untuk rekap unit kerja', 'ketiga untuk rekap unit kerja'] as $tujuan) {
            unduhV2($s['distribusi']->id, ['tujuan_penggunaan' => "Unduhan {$tujuan} divisi"])->assertOk();
        }

        expect(PernyataanUnduhan::orderBy('created_at')->get()->last()->anomali)->toBe(['lonjakan_unduhan']);
    });
});

describe('tanpa enkripsi (v4)', function () {
    test('password_file diabaikan: file Excel biasa, bukti tidak bertanda terenkripsi', function () {
        $s = DataV2::distribusi();
        $this->actingAs($s['pic']);

        $respons = unduhV2($s['distribusi']->id, ['password_file' => 'RahasiaSaya1'])->assertOk();

        $isi = file_get_contents($respons->baseResponse->getFile()->getPathname());
        expect(substr($isi, 0, 2))->toBe('PK')
            ->and(PernyataanUnduhan::sole()->terenkripsi)->toBeFalse();
    });
});

describe('template unduh & katalog (FR-150, FR-152)', function () {
    test('template milik sendiri: simpan, timpa nama sama, hapus; milik orang lain 404', function () {
        $s = DataV2::distribusi();
        $this->actingAs($s['pic']);

        $id = $this->postJson('/api/template-unduh', ['nama' => 'LHKPN', 'kolom' => ['nip'], 'filter' => DataV2::filter([DataV2::syarat('jenjang', 'MANAJEMEN ATAS')])])
            ->assertCreated()->json('id');
        $this->postJson('/api/template-unduh', ['nama' => 'LHKPN', 'kolom' => ['nip', 'jenjang']])->assertOk();
        $this->getJson('/api/template-unduh')->assertOk()->assertJsonCount(1)->assertJsonPath('0.kolom', ['nip', 'jenjang']);

        $this->actingAs(User::factory()->create(['divisi_id' => $s['divisi']->id]))->deleteJson("/api/template-unduh/{$id}")->assertNotFound();
        $this->actingAs($s['pic'])->deleteJson("/api/template-unduh/{$id}")->assertNoContent();
    });

    test('katalog: kolom kewenangan beserta penyamaran & cakupan; kolom di luar kewenangan tidak dibuka (v4)', function () {
        $s = DataV2::distribusi(['nip', 'jenjang'], ['nip'], DataV2::filter([DataV2::syarat('jenjang', 'FUNGSIONAL')]));
        $this->actingAs($s['pic']);

        $json = $this->getJson('/api/katalog')->assertOk()
            ->assertJsonPath('akses.0.cakupan_baris', '(Jenjang - Main Grp Text = FUNGSIONAL)')
            ->assertJsonPath('akses.0.kolom.0.samarkan', true)
            ->assertJsonMissingPath('kolom_lain')
            ->json();

        expect(json_encode($json))->not->toContain('9000ZY')
            ->and(json_encode($json))->not->toContain('Nomor KTP');
    });
});
