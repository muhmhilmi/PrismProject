<?php

use App\Models\AuditLog;
use App\Models\Dataset;
use App\Models\DatasetBaris;
use App\Models\DatasetKolom;
use App\Models\Distribusi;
use App\Models\MasterKolom;
use App\Models\PemberianAkses;
use App\Models\User;
use App\Services\DistribusiService;
use Illuminate\Support\Facades\Storage;
use Tests\Support\KoneksiKedua;

beforeEach(function () {
    Storage::fake('local');
    $this->admin = User::factory()->adminHr()->create();
    $this->actingAs($this->admin);
});

/**
 * Dataset dengan header & baris seperti hasil impor. $kolom = daftar kode;
 * kolom bernama "abaikan" disimpan sebagai header yang diabaikan.
 */
function datasetBerisi(string $status, array $kolom = ['nip', 'nama_lengkap'], int $jumlahBaris = 3, array $atribut = []): Dataset
{
    $state = match ($status) {
        'siap' => Dataset::factory()->siap($jumlahBaris),
        'terbit' => Dataset::factory()->terbit($jumlahBaris),
        'ditarik' => Dataset::factory()->ditarik(),
        'dibatalkan' => Dataset::factory()->dibatalkan(),
        default => Dataset::factory(),
    };
    $dataset = $state->create(['diunggah_oleh' => test()->admin->id, ...$atribut]);

    foreach (array_values($kolom) as $i => $kode) {
        $master = $kode === 'abaikan' ? null : (MasterKolom::firstWhere('kode', $kode)
            ?? MasterKolom::factory()->create(['kode' => $kode, 'nama' => ucwords(str_replace('_', ' ', $kode))]));
        DatasetKolom::create([
            'dataset_id' => $dataset->id, 'posisi' => $i + 1, 'header_asli' => $master?->nama ?? 'Catatan',
            'status_pemetaan' => $master ? 'dikenal' : 'abaikan', 'master_kolom_id' => $master?->id,
        ]);
    }

    $kodeData = array_values(array_diff($kolom, ['abaikan']));
    foreach (range(1, $status === 'draft' ? 0 : $jumlahBaris) as $n) {
        if ($n === 0) {
            break;
        }
        DatasetBaris::create([
            'dataset_id' => $dataset->id,
            'nomor_baris' => $n + 1,
            'data' => array_combine($kodeData, array_map(fn ($kode) => "{$kode}-{$n}", $kodeData)),
        ]);
    }

    if ($dataset->path_file_sementara) {
        Storage::disk('local')->put($dataset->path_file_sementara, 'isi file');
    }

    return $dataset;
}

describe('daftar dataset (API-041)', function () {
    test('terbaru dulu, bisa difilter status & periode, berpaginasi', function () {
        datasetBerisi('terbit', atribut: ['periode' => '2026-08-01', 'judul' => 'Agustus']);
        datasetBerisi('siap', atribut: ['periode' => '2026-10-01', 'judul' => 'Oktober']);
        datasetBerisi('draft', atribut: ['periode' => '2026-09-01', 'judul' => 'September']);

        $this->getJson('/api/dataset')
            ->assertOk()
            ->assertJsonPath('data.*.judul', ['Oktober', 'September', 'Agustus'])
            ->assertJsonPath('data.0.diunggah_oleh', ['id' => $this->admin->id, 'name' => $this->admin->name])
            ->assertJsonPath('total', 3)
            ->assertJsonMissingPath('data.0.pemetaan')
            ->assertJsonMissingPath('data.0.ringkasan_validasi');

        $this->getJson('/api/dataset?status=terbit')->assertJsonPath('data.*.judul', ['Agustus']);
        $this->getJson('/api/dataset?periode_dari=2026-09&periode_sampai=2026-09')->assertJsonPath('data.*.judul', ['September']);
        $this->getJson('/api/dataset?periode_dari=2026-9')->assertUnprocessable();
    });

    test('Pimpinan boleh melihat daftar tanpa isi baris; PIC ditolak (TEST-067, AC-043-3)', function () {
        datasetBerisi('terbit');
        $this->actingAs(User::factory()->pimpinan()->create());

        $response = $this->getJson('/api/dataset')->assertOk()->assertJsonCount(1, 'data');
        expect(json_encode($response->json()))->not->toContain('nip-1');

        $this->actingAs(User::factory()->create())->getJson('/api/dataset')->assertForbidden();
    });
});

describe('detail dataset (API-042)', function () {
    test('Admin HR melihat pemetaan, ringkasan validasi lengkap, dan pelaku tiap transisi', function () {
        $dataset = datasetBerisi('terbit', ['nip', 'abaikan']);
        $dataset->forceFill(['ringkasan_validasi' => ['nip_duplikat' => ['jumlah' => 2, 'contoh' => [['nip' => '9X1', 'baris' => [2, 3]]]]]])->save();

        $this->getJson("/api/dataset/{$dataset->id}")
            ->assertOk()
            ->assertJsonPath('status', 'terbit')
            ->assertJsonPath('jumlah_kolom_file', 2)
            ->assertJsonPath('pemetaan.1.status_pemetaan', 'abaikan')
            ->assertJsonPath('ringkasan_validasi.nip_duplikat.contoh.0.nip', '9X1')
            ->assertJsonPath('diterbitkan_oleh.id', $this->admin->id)
            ->assertJsonPath('ditutup_oleh', null);
    });

    test('Pimpinan melihat jumlah temuan tanpa contoh NIP', function () {
        $dataset = datasetBerisi('siap');
        $dataset->forceFill(['ringkasan_validasi' => ['nip_duplikat' => ['jumlah' => 2, 'contoh' => [['nip' => '9X1', 'baris' => [2, 3]]]]]])->save();
        $this->actingAs(User::factory()->pimpinan()->create());

        $response = $this->getJson("/api/dataset/{$dataset->id}")
            ->assertOk()
            ->assertJsonPath('ringkasan_validasi.nip_duplikat', ['jumlah' => 2]);
        expect(json_encode($response->json()))->not->toContain('9X1');
    });
});

test('pratinjau isi baris sudah dihapus: tidak ada endpoint untuk peran apa pun', function () {
    $dataset = datasetBerisi('terbit');

    $this->getJson("/api/dataset/{$dataset->id}/baris")->assertNotFound();
    expect(AuditLog::where('action', 'dataset_dilihat')->count())->toBe(0);
});

describe('terbitkan (API-045)', function () {
    test('siap → terbit, pelaku & waktu tercatat, file sementara dihapus (TEST-068, AC-044-1)', function () {
        $dataset = datasetBerisi('siap', jumlahBaris: 3);
        $path = $dataset->path_file_sementara;

        $this->postJson("/api/dataset/{$dataset->id}/terbitkan")
            ->assertOk()
            ->assertJsonPath('status', 'terbit')
            ->assertJsonPath('diterbitkan_oleh.id', $this->admin->id)
            ->assertJsonPath('distribusi_dibuat', 0);

        $dataset->refresh();
        expect($dataset->diterbitkan_pada)->not->toBeNull()
            ->and($dataset->path_file_sementara)->toBeNull()
            ->and(Storage::disk('local')->exists($path))->toBeFalse()
            ->and($dataset->baris()->count())->toBe(3)
            ->and(AuditLog::where('action', 'dataset_diterbitkan')->sole()->metadata)->toBe(['jumlah_baris' => 3, 'distribusi_dibuat' => 0]);
    });

    test('periode yang sudah punya dataset terbit ditolak; dataset yang ditarik tidak menghalangi (TEST-069, AC-044-2, AC-046-2)', function () {
        $terbit = datasetBerisi('terbit', atribut: ['periode' => '2026-10-01']);
        datasetBerisi('ditarik', atribut: ['periode' => '2026-09-01']);
        $oktober = datasetBerisi('siap', atribut: ['periode' => '2026-10-01']);
        $september = datasetBerisi('siap', atribut: ['periode' => '2026-09-01']);

        $this->postJson("/api/dataset/{$oktober->id}/terbitkan")
            ->assertConflict()
            ->assertJsonPath('code', 'PERIODE_SUDAH_TERBIT')
            ->assertJsonPath('dataset_id', $terbit->id);
        expect($oktober->fresh()->status)->toBe('siap')
            ->and(Storage::disk('local')->exists($oktober->path_file_sementara))->toBeTrue();

        $this->postJson("/api/dataset/{$september->id}/terbitkan")->assertOk();
    });

    test('klik ganda: hanya satu yang berhasil (TEST-070, AC-044-3)', function () {
        $dataset = datasetBerisi('siap');

        $this->postJson("/api/dataset/{$dataset->id}/terbitkan")->assertOk();
        $this->postJson("/api/dataset/{$dataset->id}/terbitkan")->assertConflict()->assertJsonPath('code', 'STATUS_TIDAK_SESUAI');

        expect(AuditLog::where('action', 'dataset_diterbitkan')->count())->toBe(1);
    });

    test('terbit membagikan ke divisi recurring; klik ganda tidak menggandakan distribusi (TEST-070, FR-053)', function () {
        $dataset = datasetBerisi('siap');
        $pemberian = PemberianAkses::factory()->count(2)->create();
        $nip = MasterKolom::firstWhere('kode', 'nip');
        $pemberian->each(fn (PemberianAkses $p) => $p->paketKolom->kolom()->attach($nip->id));
        // v5: divisi yang paketnya tidak memuat satu pun kolom file ini tidak menerimanya
        PemberianAkses::factory()->create();

        $this->postJson("/api/dataset/{$dataset->id}/terbitkan")->assertOk()->assertJsonPath('distribusi_dibuat', 2);
        $this->postJson("/api/dataset/{$dataset->id}/terbitkan")->assertConflict();

        expect(Distribusi::where('dataset_id', $dataset->id)->pluck('pemberian_akses_id')->sort()->values()->all())
            ->toBe($pemberian->pluck('id')->sort()->values()->all())
            ->and(AuditLog::where('action', 'dataset_diterbitkan')->sole()->metadata['distribusi_dibuat'])->toBe(2);
    });

    test('gagal membuat distribusi membatalkan terbit (EC-15)', function () {
        $dataset = datasetBerisi('siap');
        $this->mock(DistribusiService::class)->shouldReceive('turunkanRecurring')->andThrow(new RuntimeException('gagal buatan'));

        $this->postJson("/api/dataset/{$dataset->id}/terbitkan")->assertServerError();

        expect($dataset->fresh()->status)->toBe('siap')
            ->and(Storage::disk('local')->exists($dataset->path_file_sementara))->toBeTrue()
            ->and(AuditLog::where('action', 'dataset_diterbitkan')->count())->toBe(0);
    });

    test('request yang datang saat request lain masih memproses langsung ditolak (TEST-070)', function () {
        KoneksiKedua::datasetTerkunci('siap', function (string $id) {
            $this->postJson("/api/dataset/{$id}/terbitkan")->assertConflict()->assertJsonPath('code', 'SEDANG_DIPROSES');
        });
    });

    test('hanya dataset siap yang bisa diterbitkan', function (string $status) {
        $this->postJson('/api/dataset/'.datasetBerisi($status)->id.'/terbitkan')
            ->assertConflict()->assertJsonPath('code', 'STATUS_TIDAK_SESUAI');
    })->with(['draft', 'terbit', 'dibatalkan', 'ditarik']);
});

describe('batalkan (API-046)', function () {
    test('siap → dibatalkan: baris & file sementara dihapus, metadata tetap (TEST-071, AC-045-1)', function () {
        $dataset = datasetBerisi('siap', jumlahBaris: 3);
        $path = $dataset->path_file_sementara;

        $this->postJson("/api/dataset/{$dataset->id}/batalkan")
            ->assertOk()
            ->assertJsonPath('status', 'dibatalkan')
            ->assertJsonPath('ditutup_oleh.id', $this->admin->id)
            ->assertJsonPath('jumlah_kolom_file', 2);

        $dataset->refresh();
        expect(DatasetBaris::where('dataset_id', $dataset->id)->count())->toBe(0)
            ->and($dataset->path_file_sementara)->toBeNull()
            ->and($dataset->ditutup_pada)->not->toBeNull()
            ->and(Storage::disk('local')->exists($path))->toBeFalse()
            ->and(AuditLog::where('action', 'dataset_dibatalkan')->sole()->metadata)->toBe(['status_sebelum' => 'siap', 'baris_dihapus' => 3]);
    });

    test('draft juga bisa dibatalkan', function () {
        $dataset = datasetBerisi('draft');

        $this->postJson("/api/dataset/{$dataset->id}/batalkan")->assertOk()->assertJsonPath('status', 'dibatalkan');
    });

    test('dataset terbit/ditarik tidak bisa dibatalkan (TEST-072, AC-045-2)', function (string $status) {
        $dataset = datasetBerisi($status);

        $this->postJson("/api/dataset/{$dataset->id}/batalkan")->assertConflict()->assertJsonPath('code', 'STATUS_TIDAK_SESUAI');
        expect($dataset->fresh()->status)->toBe($status)
            ->and($dataset->baris()->count())->toBeGreaterThan(0);
    })->with(['terbit', 'ditarik']);

    test('tidak bisa membatalkan dataset yang sedang diimpor', function () {
        KoneksiKedua::datasetTerkunci('draft', function (string $id) {
            $this->postJson("/api/dataset/{$id}/batalkan")->assertConflict()->assertJsonPath('code', 'SEDANG_DIPROSES');
        });
    });
});

test('Pimpinan tidak boleh menerbitkan atau membatalkan', function () {
    $dataset = datasetBerisi('siap');
    $this->actingAs(User::factory()->pimpinan()->create());

    $this->postJson("/api/dataset/{$dataset->id}/terbitkan")->assertForbidden();
    $this->postJson("/api/dataset/{$dataset->id}/batalkan")->assertForbidden();
    expect($dataset->fresh()->status)->toBe('siap');
});
