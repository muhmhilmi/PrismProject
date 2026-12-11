<?php

use App\Models\Dataset;
use App\Models\DatasetBaris;
use App\Models\DatasetKolom;
use App\Models\MasterKolom;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function headerDataset(Dataset $dataset, int $posisi, string $status, ?MasterKolom $kolom = null): DatasetKolom
{
    return DatasetKolom::create([
        'dataset_id' => $dataset->id,
        'posisi' => $posisi,
        'header_asli' => $kolom?->nama ?? "Header {$posisi}",
        'status_pemetaan' => $status,
        'master_kolom_id' => $kolom?->id,
    ]);
}

test('dataset tersimpan dengan cast tanggal & JSON, serta relasi header, baris, dan pengguna', function () {
    $admin = User::factory()->adminHr()->create();
    $dataset = Dataset::factory()->terbit(2)->create([
        'periode' => '2026-10-01',
        'diunggah_oleh' => $admin->id,
        'kolom_hilang' => [['master_kolom_id' => 7, 'kode' => 'agama', 'nama' => 'Agama']],
    ]);
    $nip = MasterKolom::factory()->create(['kode' => 'nip', 'nama' => 'NIP']);
    headerDataset($dataset, 2, 'dikenal', $nip);
    headerDataset($dataset, 1, 'abaikan');
    DatasetBaris::create(['dataset_id' => $dataset->id, 'nomor_baris' => 2, 'data' => ['nip' => '9X00001ZZ']]);

    $dataset = Dataset::with(['kolom', 'baris', 'pengunggah', 'penerbit'])->find($dataset->id);

    expect(Str::isUuid($dataset->id))->toBeTrue()
        ->and($dataset->periode)->toBeInstanceOf(CarbonInterface::class)
        ->and($dataset->periode->toDateString())->toBe('2026-10-01')
        ->and($dataset->status)->toBe('terbit')
        ->and($dataset->path_file_sementara)->toBeNull()
        ->and($dataset->kolom_hilang[0]['kode'])->toBe('agama')
        ->and($dataset->ringkasan_validasi)->toBeArray()
        ->and($dataset->kolom->pluck('posisi')->all())->toBe([1, 2])
        ->and($dataset->kolom[1]->masterKolom->kode)->toBe('nip')
        ->and($dataset->baris)->toHaveCount(1)
        ->and($dataset->pengunggah->is($admin))->toBeTrue()
        ->and($dataset->penerbit->is($admin))->toBeTrue()
        ->and(User::count())->toBe(1);
});

test('status, hasil impor, dan data terbit tidak dapat diisi massal dari input', function () {
    $dataset = new Dataset([
        'judul' => 'Data Pegawai Oktober 2026',
        'status' => 'terbit',
        'jumlah_baris' => 99,
        'diterbitkan_oleh' => 1,
    ]);

    expect($dataset->judul)->toBe('Data Pegawai Oktober 2026')
        ->and($dataset->status)->toBeNull()
        ->and($dataset->jumlah_baris)->toBeNull()
        ->and($dataset->diterbitkan_oleh)->toBeNull();
});

test('dataset baru berstatus draft', function () {
    $dataset = Dataset::factory()->create();

    expect($dataset->fresh()->status)->toBe('draft');
});

test('isi baris JSONB tersimpan apa adanya: teks berawalan nol, Unicode, dan null', function () {
    $dataset = Dataset::factory()->create();
    $data = ['nip' => '00123', 'nama_lengkap' => 'Siti Nurhaliza Ä', 'jumlah_tanggungan' => 2, 'keterangan' => null];

    DatasetBaris::create(['dataset_id' => $dataset->id, 'nomor_baris' => 2, 'data' => $data]);

    // JSONB tidak menyimpan urutan key; urutan kolom selalu diambil dari Master Kolom
    $tersimpan = DatasetBaris::sole()->data;
    ksort($tersimpan);
    ksort($data);
    expect($tersimpan)->toBe($data)
        ->and(DB::table('dataset_baris')->selectRaw("data->>'nip' as nip")->value('nip'))->toBe('00123');
});

describe('dataset terbit per periode', function () {
    test('v5: satu periode boleh punya beberapa dataset terbit (jenis data berbeda diperiksa saat terbit)', function () {
        Dataset::factory()->terbit()->create(['periode' => '2026-10-01']);
        Dataset::factory()->terbit()->create(['periode' => '2026-10-01']);

        expect(Dataset::where('periode', '2026-10-01')->where('status', 'terbit')->count())->toBe(2);
    });

    test('draft, siap, dibatalkan, dan ditarik boleh berbagi periode dengan dataset terbit', function () {
        Dataset::factory()->terbit()->create(['periode' => '2026-10-01']);
        Dataset::factory()->ditarik()->create(['periode' => '2026-10-01']);
        Dataset::factory()->dibatalkan()->create(['periode' => '2026-10-01']);
        Dataset::factory()->siap()->create(['periode' => '2026-10-01']);
        Dataset::factory()->create(['periode' => '2026-10-01']);

        expect(Dataset::where('periode', '2026-10-01')->count())->toBe(5);
    });
});

test('database menolak data dataset yang tidak sah', function (Closure $simpan, string $constraint) {
    expect(fn () => DB::transaction($simpan))->toThrow(QueryException::class, $constraint);
})->with([
    'status tidak dikenal' => [fn () => Dataset::factory()->create(['status' => 'arsip']), 'dataset_status_check'],
    'periode bukan tanggal 1' => [fn () => Dataset::factory()->create(['periode' => '2026-10-15']), 'dataset_periode_awal_bulan'],
    'status pemetaan tidak dikenal' => [
        fn () => headerDataset(Dataset::factory()->create(), 1, 'tebakan', MasterKolom::factory()->create()),
        'dataset_kolom_status_check',
    ],
    'header dikenal tanpa Master Kolom' => [fn () => headerDataset(Dataset::factory()->create(), 1, 'dikenal'), 'dataset_kolom_master_check'],
    'header baru tetapi terhubung Master Kolom' => [
        fn () => headerDataset(Dataset::factory()->create(), 1, 'baru', MasterKolom::factory()->create()),
        'dataset_kolom_master_check',
    ],
    'posisi nol' => [fn () => headerDataset(Dataset::factory()->create(), 0, 'abaikan'), 'dataset_kolom_posisi_check'],
    'posisi ganda' => [function () {
        $dataset = Dataset::factory()->create();
        headerDataset($dataset, 1, 'abaikan');
        headerDataset($dataset, 1, 'baru');
    }, 'dataset_kolom_dataset_lembar_id_posisi_unique'],
    'satu Master Kolom dari dua header' => [function () {
        $dataset = Dataset::factory()->create();
        $kolom = MasterKolom::factory()->create();
        headerDataset($dataset, 1, 'dikenal', $kolom);
        headerDataset($dataset, 2, 'alias', $kolom);
    }, 'dataset_kolom_master_unik'],
    'nomor baris header' => [
        fn () => DatasetBaris::create(['dataset_id' => Dataset::factory()->create()->id, 'nomor_baris' => 1, 'data' => []]),
        'dataset_baris_nomor_check',
    ],
    'nomor baris ganda' => [function () {
        $dataset = Dataset::factory()->create();
        DatasetBaris::create(['dataset_id' => $dataset->id, 'nomor_baris' => 2, 'data' => []]);
        DatasetBaris::create(['dataset_id' => $dataset->id, 'nomor_baris' => 2, 'data' => []]);
    }, 'dataset_baris_dataset_id_lembar_id_nomor_baris_unique'],
]);

test('header baru & diabaikan boleh lebih dari satu per dataset, dan Master Kolom yang sama boleh dipakai dataset lain', function () {
    $kolom = MasterKolom::factory()->create();
    $oktober = Dataset::factory()->create();
    $november = Dataset::factory()->create();

    headerDataset($oktober, 1, 'baru');
    headerDataset($oktober, 2, 'abaikan');
    headerDataset($oktober, 3, 'dikenal', $kolom);
    headerDataset($november, 1, 'dikenal', $kolom);

    expect(DatasetKolom::count())->toBe(4);
});

test('Master Kolom mencatat dataset asal kolom yang dibuat dari unggahan', function () {
    $dataset = Dataset::factory()->create();
    $kolom = MasterKolom::factory()->create();
    $kolom->dibuat_dari_dataset_id = $dataset->id;
    $kolom->save();

    expect($kolom->fresh()->datasetAsal->is($dataset))->toBeTrue()
        ->and(MasterKolom::factory()->create()->datasetAsal)->toBeNull();

    $kolom->dibuat_dari_dataset_id = (string) Str::uuid();
    expect(fn () => DB::transaction(fn () => $kolom->save()))
        ->toThrow(QueryException::class, 'master_kolom_dibuat_dari_dataset_id_foreign');
});
