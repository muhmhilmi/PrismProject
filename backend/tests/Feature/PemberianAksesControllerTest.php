<?php

use App\Models\AuditLog;
use App\Models\Dataset;
use App\Models\Distribusi;
use App\Models\Divisi;
use App\Models\MasterKolom;
use App\Models\PaketKolom;
use App\Models\PemberianAkses;
use App\Models\User;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->admin = User::factory()->adminHr()->create();
    $this->actingAs($this->admin);
    $this->paket = PaketKolom::factory()->create();
    $this->kolom = MasterKolom::factory()->create();
});

function kirimAkses(array $data)
{
    return test()->postJson('/api/pemberian-akses', ['kolom_ids' => [test()->kolom->id], 'mode' => 'recurring', ...$data]);
}

describe('beri akses (API-051)', function () {
    test('recurring ke 3 divisi tanpa dataset terbit: 3 pemberian, 0 distribusi (TEST-075, AC-050-1)', function () {
        $divisi = Divisi::factory()->count(3)->create();

        kirimAkses(['divisi_ids' => $divisi->pluck('id')->all(), 'catatan' => '  Sesuai nota dinas 12/2026  '])
            ->assertCreated()
            ->assertJsonCount(3, 'dibuat')
            ->assertJsonPath('dibuat.0.distribusi', null);

        expect(PemberianAkses::pluck('catatan')->unique()->all())->toBe(['Sesuai nota dinas 12/2026'])
            ->and(Distribusi::count())->toBe(0);
    });

    test('recurring dengan dataset terbit: distribusi berlaku 7 hari (TEST-076, AC-050-2)', function () {
        Carbon::setTestNow('2026-11-04 08:00:00');
        Dataset::factory()->terbit()->create();
        $divisi = Divisi::factory()->create();

        kirimAkses(['divisi_ids' => [$divisi->id]])
            ->assertCreated()
            ->assertJsonPath('dibuat.0.divisi_id', $divisi->id)
            ->assertJsonPath('dibuat.0.distribusi.berlaku_sampai', '2026-11-11T08:00:00.000000Z');
    });

    test('duplikat recurring di permintaan massal ditolak seluruhnya (TEST-077, AC-050-3)', function () {
        $x = Divisi::factory()->create(['nama' => 'DIVISI X']);
        $y = Divisi::factory()->create();
        PemberianAkses::factory()->create(['divisi_id' => $x->id, 'paket_kolom_id' => $this->paket->id]);

        kirimAkses(['divisi_ids' => [$x->id, $y->id]])
            ->assertConflict()
            ->assertJsonPath('code', 'AKSES_SUDAH_ADA')
            ->assertJsonPath('divisi_bermasalah', [['id' => $x->id, 'nama' => 'DIVISI X', 'alasan' => 'recurring_aktif']]);

        expect(PemberianAkses::where('divisi_id', $y->id)->exists())->toBeFalse();
    });

    test('isian tidak sah ditolak (TEST-078…080, AC-050-4…6)', function (Closure $data, string $field) {
        kirimAkses($data($this))->assertUnprocessable()->assertJsonValidationErrors($field);

        expect(PemberianAkses::count())->toBe(0);
    })->with([
        'sekali tanpa dataset (TEST-078)' => [fn () => ['divisi_ids' => [Divisi::factory()->create()->id], 'mode' => 'sekali'], 'dataset_id'],
        'sekali untuk dataset belum terbit (TEST-079)' => [fn () => [
            'divisi_ids' => [Divisi::factory()->create()->id], 'mode' => 'sekali', 'dataset_id' => Dataset::factory()->siap()->create()->id,
        ], 'dataset_id'],
        'divisi nonaktif (TEST-080)' => [fn () => ['divisi_ids' => [Divisi::factory()->create(['is_active' => false])->id]], 'divisi_ids.0'],
        'recurring dengan dataset' => [fn () => [
            'divisi_ids' => [Divisi::factory()->create()->id], 'dataset_id' => Dataset::factory()->terbit()->create()->id,
        ], 'dataset_id'],
        'kolom nonaktif' => [fn () => [
            'divisi_ids' => [Divisi::factory()->create()->id], 'kolom_ids' => [MasterKolom::factory()->create(['is_active' => false])->id],
        ], 'kolom_ids.0'],
        'tanpa kolom' => [fn () => ['divisi_ids' => [Divisi::factory()->create()->id], 'kolom_ids' => []], 'kolom_ids'],
        'tanpa divisi' => [fn () => ['divisi_ids' => []], 'divisi_ids'],
        'divisi ganda' => [fn () => ['divisi_ids' => array_fill(0, 2, Divisi::factory()->create()->id)], 'divisi_ids.0'],
        'catatan terlalu panjang' => [fn () => ['divisi_ids' => [Divisi::factory()->create()->id], 'catatan' => str_repeat('a', 501)], 'catatan'],
    ]);
});

describe('daftar pemberian akses & distribusi (API-050, API-053)', function () {
    test('pemberian akses: filter & distribusi aktifnya', function () {
        $recurring = PemberianAkses::factory()->create(['paket_kolom_id' => $this->paket->id]);
        $distribusi = Distribusi::factory()->for($recurring)->create();
        PemberianAkses::factory()->sekali()->create();
        PemberianAkses::factory()->dicabut()->create();

        $this->getJson('/api/pemberian-akses?mode=recurring&status=aktif')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $recurring->id)
            ->assertJsonPath('data.0.diberikan_oleh.id', $recurring->diberikan_oleh)
            ->assertJsonPath('data.0.distribusi_aktif.id', $distribusi->id);

        $this->getJson('/api/pemberian-akses')->assertJsonPath('total', 3);
    });

    test('distribusi yang sudah lewat masa berlaku tidak disebut sebagai distribusi aktif', function () {
        $pemberian = PemberianAkses::factory()->create();
        Distribusi::factory()->for($pemberian)->lewatWaktu()->create();

        $this->getJson('/api/pemberian-akses')->assertJsonPath('data.0.distribusi_aktif', null);
    });

    test('distribusi: status efektif & filternya (TEST-081, AC-051-1)', function () {
        $aktif = Distribusi::factory()->create();
        $lewat = Distribusi::factory()->create(['tersedia_pada' => now()->subDays(7)->subMinutes(2), 'berlaku_sampai' => now()->subMinute()]);
        Distribusi::factory()->dicabut()->create();

        $this->getJson('/api/distribusi?status_efektif=kedaluwarsa')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $lewat->id)
            ->assertJsonPath('data.0.status_efektif', 'kedaluwarsa')
            ->assertJsonPath('data.0.mode', 'recurring');

        $this->getJson("/api/distribusi?dataset_id={$aktif->dataset_id}")
            ->assertJsonPath('data.*.id', [$aktif->id])
            ->assertJsonPath('data.0.dataset.periode', $aktif->dataset->periode->format('Y-m'));
    });

    test('Pimpinan boleh melihat; PIC ditolak (TEST-082, AC-051-2)', function () {
        PemberianAkses::factory()->create();

        $this->actingAs(User::factory()->pimpinan()->create());
        $this->getJson('/api/pemberian-akses')->assertOk();
        $this->getJson('/api/distribusi')->assertOk();
        kirimAkses(['divisi_ids' => [Divisi::factory()->create()->id]])->assertForbidden();

        $this->actingAs(User::factory()->create());
        $this->getJson('/api/pemberian-akses')->assertForbidden();
        $this->getJson('/api/distribusi')->assertForbidden();
    });
});

describe('cabut (API-052)', function () {
    test('distribusi dicabut, alasan tercatat (TEST-083)', function () {
        $pemberian = PemberianAkses::factory()->create();
        Distribusi::factory()->for($pemberian)->create();

        $this->postJson("/api/pemberian-akses/{$pemberian->id}/cabut", ['alasan' => '  Divisi sudah dilebur ke divisi lain.  '])
            ->assertOk()
            ->assertJsonPath('status', 'dicabut')
            ->assertJsonPath('alasan_cabut', 'Divisi sudah dilebur ke divisi lain.')
            ->assertJsonPath('dicabut_oleh.id', $this->admin->id)
            ->assertJsonPath('distribusi_dicabut', 1)
            ->assertJsonPath('distribusi_aktif', null);
    });

    test('cabut ulang → 409 (TEST-084, AC-052-2); alasan wajib 10–500 karakter', function () {
        $dicabut = PemberianAkses::factory()->dicabut()->create();
        $aktif = PemberianAkses::factory()->create();

        $this->postJson("/api/pemberian-akses/{$dicabut->id}/cabut", ['alasan' => 'Alasan yang cukup panjang.'])
            ->assertConflict()->assertJsonPath('code', 'STATUS_TIDAK_SESUAI');
        $this->postJson("/api/pemberian-akses/{$aktif->id}/cabut", ['alasan' => 'pendek'])
            ->assertUnprocessable()->assertJsonValidationErrors('alasan');
        expect($aktif->fresh()->status)->toBe('aktif');
    });
});

describe('tarik dataset (API-047)', function () {
    test('distribusi aktif dicabut dan periode bisa diterbitkan ulang (TEST-073, TEST-074, AC-046-2)', function () {
        $dataset = Dataset::factory()->terbit()->create(['periode' => '2026-10-01']);
        Distribusi::factory()->count(2)->create(['dataset_id' => $dataset->id]);
        $pengganti = Dataset::factory()->siap()->create(['periode' => '2026-10-01']);

        $this->postJson("/api/dataset/{$dataset->id}/tarik", ['alasan' => 'File salah periode, diganti versi koreksi.'])
            ->assertOk()
            ->assertJsonPath('status', 'ditarik')
            ->assertJsonPath('alasan_tutup', 'File salah periode, diganti versi koreksi.')
            ->assertJsonPath('distribusi_dicabut', 2)
            ->assertJsonPath('distribusi_ringkas', ['aktif' => 0, 'kedaluwarsa' => 0, 'dicabut' => 2]);

        $this->postJson("/api/dataset/{$pengganti->id}/terbitkan")->assertOk();
    });

    test('alasan wajib, hanya dataset terbit, khusus Admin HR', function () {
        $terbit = Dataset::factory()->terbit()->create();

        $this->postJson("/api/dataset/{$terbit->id}/tarik", ['alasan' => 'pendek'])->assertUnprocessable();
        $this->postJson('/api/dataset/'.Dataset::factory()->siap()->create()->id.'/tarik', ['alasan' => 'Alasan yang cukup panjang.'])
            ->assertConflict();
        $this->actingAs(User::factory()->pimpinan()->create())
            ->postJson("/api/dataset/{$terbit->id}/tarik", ['alasan' => 'Alasan yang cukup panjang.'])->assertForbidden();
        expect($terbit->fresh()->status)->toBe('terbit');
    });
});

test('detail dataset siap menyebut jumlah divisi penerima saat terbit', function () {
    $dataset = Dataset::factory()->siap()->create();
    $kolom = MasterKolom::factory()->create();
    PemberianAkses::factory()->count(2)->create()->each(fn ($p) => $p->paketKolom->kolom()->attach($kolom->id));
    PemberianAkses::factory()->create(['divisi_id' => Divisi::factory()->create(['is_active' => false])->id]);
    PemberianAkses::factory()->sekali()->create();
    // v5: paket tanpa kolom dari jenis data file ini tidak ikut dihitung
    PemberianAkses::factory()->create();

    $this->getJson("/api/dataset/{$dataset->id}")->assertJsonPath('jumlah_penerima_recurring', 2);
    $this->getJson('/api/dataset')->assertJsonMissingPath('data.0.jumlah_penerima_recurring');
});

test('daftar & detail dataset menyebut jumlah distribusi aktif', function () {
    $dataset = Dataset::factory()->terbit()->create();
    Distribusi::factory()->count(2)->create(['dataset_id' => $dataset->id]);
    Distribusi::factory()->lewatWaktu()->create(['dataset_id' => $dataset->id]);

    $this->getJson('/api/dataset')->assertJsonPath('data.0.jumlah_distribusi_aktif', 2);
    $this->getJson("/api/dataset/{$dataset->id}")
        ->assertJsonPath('distribusi_ringkas', ['aktif' => 2, 'kedaluwarsa' => 1, 'dicabut' => 0]);
});

describe('paket kolom per akses divisi', function () {
    // Akses divisi dengan paket berisi kolom yang diberikan
    function aksesBerpaket(array $kolom, array $atribut = []): PemberianAkses
    {
        $paket = PaketKolom::factory()->create();
        $paket->kolom()->attach(collect($kolom)->pluck('id'));

        return PemberianAkses::factory()->create(['paket_kolom_id' => $paket->id, ...$atribut]);
    }

    test('beberapa divisi sekaligus: masing-masing memegang salinan sendiri dan tercatat di audit', function () {
        $kolom = MasterKolom::factory()->count(2)->create();
        $divisi = Divisi::factory()->count(2)->create();

        kirimAkses(['divisi_ids' => $divisi->pluck('id')->all(), 'kolom_ids' => $kolom->pluck('id')->all()])->assertCreated();

        expect(PemberianAkses::pluck('paket_kolom_id')->unique())->toHaveCount(2)
            ->and(AuditLog::where('action', 'paket_kolom_dibuat')->count())->toBe(2)
            ->and(AuditLog::where('action', 'paket_kolom_dibuat')->first()->metadata['kolom'])->toHaveCount(2);
    });

    test('daftar menyebut jumlah kolom aktif, detail menyebut isi paket urut posisi', function () {
        $kedua = MasterKolom::factory()->create(['urutan' => 20, 'nama' => 'Kolom Kedua']);
        $pertama = MasterKolom::factory()->create(['urutan' => 10, 'nama' => 'Kolom Pertama']);
        $nonaktif = MasterKolom::factory()->create(['urutan' => 30, 'is_active' => false]);
        $akses = aksesBerpaket([$kedua, $pertama, $nonaktif]);

        $this->getJson('/api/pemberian-akses')->assertJsonPath('data.0.paket_kolom.jumlah_kolom', 2);
        $this->getJson("/api/pemberian-akses/{$akses->id}/kolom")
            ->assertOk()
            ->assertJsonCount(3)
            ->assertJsonPath('0.nama', 'Kolom Pertama')
            ->assertJsonPath('1.nama', 'Kolom Kedua')
            ->assertJsonPath('2.is_active', false);
    });

    test('mengubah paket satu divisi tidak mengubah divisi lain dan tercatat di audit', function () {
        [$a, $b, $c] = MasterKolom::factory()->count(3)->create()->all();
        $akses = aksesBerpaket([$a, $b]);
        $lain = aksesBerpaket([$a, $b]);

        $this->putJson("/api/pemberian-akses/{$akses->id}/kolom", ['kolom_ids' => [$b->id, $c->id], 'catatan' => ' Sesuai nota dinas '])
            ->assertOk()
            ->assertJsonPath('paket_kolom.jumlah_kolom', 2)
            ->assertJsonPath('catatan', 'Sesuai nota dinas');

        $audit = AuditLog::where('action', 'paket_kolom_diubah')->sole();
        expect($akses->paketKolom->kolom()->pluck('master_kolom.id')->sort()->values()->all())->toBe([$b->id, $c->id])
            ->and($lain->paketKolom->kolom()->pluck('master_kolom.id')->sort()->values()->all())->toBe([$a->id, $b->id])
            ->and($audit->object_id)->toBe($akses->id)
            ->and($audit->metadata['kolom_ditambah'])->toBe([$c->kode])
            ->and($audit->metadata['kolom_dihapus'])->toBe([$a->kode]);
    });

    test('detail satu akses', function () {
        $akses = aksesBerpaket([MasterKolom::factory()->create()], ['catatan' => 'Nota dinas']);

        $this->getJson("/api/pemberian-akses/{$akses->id}")
            ->assertOk()
            ->assertJsonPath('catatan', 'Nota dinas')
            ->assertJsonPath('divisi.id', $akses->divisi_id)
            ->assertJsonPath('paket_kolom.jumlah_kolom', 1);
    });

    test('simpan tanpa perubahan tidak menambah baris audit', function () {
        $kolom = MasterKolom::factory()->create();
        $akses = aksesBerpaket([$kolom], ['catatan' => null]);

        $this->putJson("/api/pemberian-akses/{$akses->id}/kolom", ['kolom_ids' => [$kolom->id]])->assertOk();

        expect(AuditLog::where('action', 'paket_kolom_diubah')->count())->toBe(0);
    });

    test('akses yang sudah dicabut tidak bisa diubah', function () {
        $kolom = MasterKolom::factory()->create();
        $paket = PaketKolom::factory()->create();
        $akses = PemberianAkses::factory()->dicabut()->create(['paket_kolom_id' => $paket->id]);

        $this->putJson("/api/pemberian-akses/{$akses->id}/kolom", ['kolom_ids' => [$kolom->id]])
            ->assertConflict()
            ->assertJsonPath('code', 'STATUS_TIDAK_SESUAI');

        expect($paket->kolom()->count())->toBe(0);
    });

    test('kolom nonaktif yang sudah ada boleh dipertahankan, yang baru ditolak, dan paket wajib punya kolom aktif', function () {
        $aktif = MasterKolom::factory()->create();
        $nonaktifLama = MasterKolom::factory()->create(['is_active' => false]);
        $nonaktifBaru = MasterKolom::factory()->create(['is_active' => false]);
        $akses = aksesBerpaket([$aktif, $nonaktifLama]);

        $this->putJson("/api/pemberian-akses/{$akses->id}/kolom", ['kolom_ids' => [$aktif->id, $nonaktifLama->id]])->assertOk();
        $this->putJson("/api/pemberian-akses/{$akses->id}/kolom", ['kolom_ids' => [$aktif->id, $nonaktifBaru->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('kolom_ids.1');
        $this->putJson("/api/pemberian-akses/{$akses->id}/kolom", ['kolom_ids' => [$nonaktifLama->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('kolom_ids');
    });

    test('Pimpinan hanya melihat isi paket; PIC ditolak', function () {
        $kolom = MasterKolom::factory()->create();
        $akses = aksesBerpaket([$kolom]);

        $this->actingAs(User::factory()->create(['role' => 'pimpinan']));
        $this->getJson("/api/pemberian-akses/{$akses->id}/kolom")->assertOk();
        $this->putJson("/api/pemberian-akses/{$akses->id}/kolom", ['kolom_ids' => [$kolom->id]])->assertForbidden();

        $this->actingAs(User::factory()->create());
        $this->getJson("/api/pemberian-akses/{$akses->id}/kolom")->assertForbidden();
    });

    test('masa berlaku mengikuti distribusi terbaru', function () {
        Carbon::setTestNow('2026-11-04 08:00:00');
        $belumAda = PemberianAkses::factory()->create();
        $masihBerlaku = PemberianAkses::factory()->create();
        Distribusi::factory()->for($masihBerlaku)->create(['tersedia_pada' => now()->subDays(2), 'berlaku_sampai' => now()->addDays(4)->addHours(3)]);
        $lewat = PemberianAkses::factory()->sekali()->create();
        Distribusi::factory()->for($lewat)->lewatWaktu()->create();

        $data = collect($this->getJson('/api/pemberian-akses')->json('data'))->keyBy('id');

        expect($data[$belumAda->id]['masa_berlaku'])->toBeNull()
            ->and($data[$masihBerlaku->id]['masa_berlaku']['status'])->toBe('aktif')
            ->and($data[$masihBerlaku->id]['masa_berlaku']['sisa_hari'])->toBe(5)
            ->and($data[$lewat->id]['masa_berlaku']['status'])->toBe('kedaluwarsa')
            ->and($data[$lewat->id]['masa_berlaku']['sisa_hari'])->toBe(0);
    });
});

describe('aktifkan kembali', function () {
    function aktifkanKembali(PemberianAkses $akses, string $alasan = 'Divisi kembali membutuhkan data ini.')
    {
        return test()->postJson("/api/pemberian-akses/{$akses->id}/aktifkan-kembali", ['alasan' => $alasan]);
    }

    function aksesDicabut(array $kolom, array $atribut = []): PemberianAkses
    {
        $paket = PaketKolom::factory()->create();
        $paket->kolom()->attach(collect($kolom)->pluck('id'));

        return PemberianAkses::factory()->dicabut()->create(['paket_kolom_id' => $paket->id, ...$atribut]);
    }

    test('recurring: baris baru dengan salinan paket dan dataset terbit terbaru, baris lama tetap dicabut', function () {
        Carbon::setTestNow('2026-11-04 08:00:00');
        $terbaru = Dataset::factory()->terbit()->create(['diterbitkan_pada' => now()]);
        $akses = aksesDicabut([$this->kolom]);
        $distribusiLama = Distribusi::factory()->for($akses)->create(['dataset_id' => $terbaru->id, 'status' => 'dicabut', 'status_berubah_pada' => now()]);

        $respons = aktifkanKembali($akses)
            ->assertCreated()
            ->assertJsonPath('status', 'aktif')
            ->assertJsonPath('paket_kolom.jumlah_kolom', 1);

        $baru = PemberianAkses::findOrFail($respons->json('id'));
        expect($baru->id)->not->toBe($akses->id)
            ->and($baru->paket_kolom_id)->not->toBe($akses->paket_kolom_id)
            ->and($akses->fresh()->status)->toBe('dicabut')
            ->and($akses->fresh()->alasan_cabut)->not->toBeNull()
            ->and($distribusiLama->fresh()->status)->toBe('dicabut')
            ->and($baru->distribusi()->sole()->dataset_id)->toBe($terbaru->id)
            ->and($baru->distribusi()->sole()->berlaku_sampai->toDateTimeString())->toBe('2026-11-11 08:00:00');

        $audit = AuditLog::where('action', 'akses_diaktifkan_kembali')->sole();
        expect($audit->object_id)->toBe($baru->id)
            ->and($audit->metadata['asal_pemberian_id'])->toBe($akses->id)
            ->and($audit->metadata['alasan'])->toBe('Divisi kembali membutuhkan data ini.');
    });

    test('sekali: kembali ke dataset semula dengan masa berlaku baru', function () {
        $dataset = Dataset::factory()->terbit()->create();
        $akses = aksesDicabut([$this->kolom], ['mode' => 'sekali', 'dataset_id' => $dataset->id]);

        $id = aktifkanKembali($akses)->assertCreated()->json('id');

        expect(PemberianAkses::find($id)->distribusi()->sole()->dataset_id)->toBe($dataset->id);
    });

    test('salinan hanya memuat kolom yang masih aktif', function () {
        $nonaktif = MasterKolom::factory()->create(['is_active' => false]);
        $akses = aksesDicabut([$this->kolom, $nonaktif]);

        $id = aktifkanKembali($akses)->assertCreated()->json('id');

        expect(PemberianAkses::find($id)->paketKolom->kolom()->pluck('master_kolom.id')->all())->toBe([$this->kolom->id]);
    });

    test('ditolak bila tidak memenuhi syarat', function (Closure $siapkan, int $status, string $kode) {
        aktifkanKembali($siapkan($this))->assertStatus($status)->assertJsonPath('code', $kode);
    })->with([
        'masih aktif' => [fn ($t) => PemberianAkses::factory()->create(), 409, 'STATUS_TIDAK_SESUAI'],
        'selesai' => [fn ($t) => PemberianAkses::factory()->sekali()->create(['status' => 'selesai']), 409, 'STATUS_TIDAK_SESUAI'],
        'divisi nonaktif' => [fn ($t) => aksesDicabut([$t->kolom], ['divisi_id' => Divisi::factory()->create(['is_active' => false])->id]), 409, 'DIVISI_TIDAK_AKTIF'],
        'dataset sudah ditarik' => [fn ($t) => aksesDicabut([$t->kolom], ['mode' => 'sekali', 'dataset_id' => Dataset::factory()->create(['status' => 'ditarik'])->id]), 409, 'DATASET_BELUM_TERBIT'],
        'paket tanpa kolom aktif' => [fn ($t) => aksesDicabut([MasterKolom::factory()->create(['is_active' => false])]), 409, 'PAKET_KOLOM_TANPA_KOLOM_AKTIF'],
        'divisi sudah punya recurring aktif' => [function ($t) {
            $akses = aksesDicabut([$t->kolom]);
            PemberianAkses::factory()->create(['divisi_id' => $akses->divisi_id]);

            return $akses;
        }, 409, 'AKSES_SUDAH_ADA'],
    ]);

    test('alasan wajib 10 sampai 500 karakter', function () {
        aktifkanKembali(aksesDicabut([$this->kolom]), 'pendek')->assertUnprocessable()->assertJsonValidationErrors('alasan');

        expect(PemberianAkses::where('status', 'aktif')->count())->toBe(0);
    });

    test('Pimpinan ditolak', function () {
        $akses = aksesDicabut([$this->kolom]);
        $this->actingAs(User::factory()->create(['role' => 'pimpinan']));

        aktifkanKembali($akses)->assertForbidden();
    });

    test('daftar memberi tahu baris mana yang bisa diaktifkan kembali', function () {
        $bisa = aksesDicabut([$this->kolom]);
        $bentrok = aksesDicabut([$this->kolom]);
        PemberianAkses::factory()->create(['divisi_id' => $bentrok->divisi_id]);
        $aktif = PemberianAkses::factory()->create();

        $data = collect($this->getJson('/api/pemberian-akses')->json('data'))->keyBy('id');

        expect($data[$bisa->id]['bisa_diaktifkan'])->toBeTrue()
            ->and($data[$bentrok->id]['bisa_diaktifkan'])->toBeFalse()
            ->and($data[$aktif->id]['bisa_diaktifkan'])->toBeFalse();
    });
});

test('setiap pemberian & distribusi tercatat di audit', function () {
    Dataset::factory()->terbit()->create();
    $divisi = Divisi::factory()->count(2)->create();

    kirimAkses(['divisi_ids' => $divisi->pluck('id')->all()])->assertCreated();

    expect(AuditLog::where('action', 'akses_diberikan')->count())->toBe(2)
        ->and(AuditLog::where('action', 'distribusi_dibuat')->count())->toBe(2);
});
