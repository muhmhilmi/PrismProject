<?php

use App\Exceptions\BusinessRuleException;
use App\Models\AuditLog;
use App\Models\Dataset;
use App\Models\Distribusi;
use App\Models\Divisi;
use App\Models\MasterKolom;
use App\Models\PaketKolom;
use App\Models\PemberianAkses;
use App\Models\User;
use App\Services\DistribusiService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

beforeEach(function () {
    $this->admin = User::factory()->adminHr()->create();
    $this->actingAs($this->admin);
    $this->service = app(DistribusiService::class);
    $this->paket = PaketKolom::factory()->create();
    $this->kolom = MasterKolom::factory()->create();
});

function beri(array $data): Collection
{
    return test()->service->beriAkses([
        'kolom_ids' => [test()->kolom->id], 'mode' => 'recurring', 'dataset_id' => null, 'catatan' => null, ...$data,
    ], test()->admin);
}

function galatLayanan(Closure $aksi): ?BusinessRuleException
{
    try {
        $aksi();
    } catch (BusinessRuleException $e) {
        return $e;
    }

    return null;
}

describe('beri akses (FR-050)', function () {
    test('recurring tanpa dataset terbit: pemberian dibuat, belum ada distribusi (TEST-075, AC-050-1)', function () {
        $divisi = Divisi::factory()->count(3)->create();

        $dibuat = beri(['divisi_ids' => $divisi->pluck('id')->all()]);

        expect($dibuat)->toHaveCount(3)
            ->and(PemberianAkses::where('status', 'aktif')->count())->toBe(3)
            ->and(Distribusi::count())->toBe(0)
            ->and(AuditLog::where('action', 'akses_diberikan')->count())->toBe(3)
            ->and(AuditLog::where('action', 'akses_diberikan')->first()->metadata)->toHaveKeys(['divisi_id', 'divisi', 'paket_kolom_id', 'mode', 'dataset_id']);
    });

    test('recurring langsung menerima dataset terbit terbaru, berlaku 7 hari (TEST-076, AC-050-2, BR-046)', function () {
        Carbon::setTestNow('2026-11-04 08:00:00');
        Dataset::factory()->terbit()->create(['periode' => '2026-09-01', 'diterbitkan_pada' => now()->subMonth()]);
        $terbaru = Dataset::factory()->terbit()->create(['periode' => '2026-10-01', 'diterbitkan_pada' => now()->subDay()]);
        $divisi = Divisi::factory()->create();

        $pemberian = beri(['divisi_ids' => [$divisi->id]])->sole();

        $distribusi = Distribusi::sole();
        expect($pemberian->distribusi->sole()->id)->toBe($distribusi->id)
            ->and($distribusi->dataset_id)->toBe($terbaru->id)
            ->and($distribusi->divisi_id)->toBe($divisi->id)
            ->and($distribusi->paket_kolom_id)->toBe($pemberian->paket_kolom_id)
            ->and($distribusi->tersedia_pada->toDateTimeString())->toBe('2026-11-04 08:00:00')
            ->and($distribusi->berlaku_sampai->toDateTimeString())->toBe('2026-11-11 08:00:00')
            ->and($distribusi->status_efektif)->toBe('aktif')
            ->and(AuditLog::where('action', 'distribusi_dibuat')->sole()->metadata['divisi'])->toBe($divisi->nama);
    });

    test('beberapa divisi sekaligus: masing-masing memegang salinan paket kolomnya sendiri', function () {
        $kolom = MasterKolom::factory()->count(2)->create();
        $divisi = Divisi::factory()->count(2)->create();

        [$a, $b] = beri(['divisi_ids' => $divisi->pluck('id')->all(), 'kolom_ids' => $kolom->pluck('id')->all()])->all();

        expect($a->paket_kolom_id)->not->toBe($b->paket_kolom_id)
            ->and($a->paketKolom->kolom()->pluck('master_kolom.id')->sort()->values()->all())->toBe($kolom->pluck('id')->sort()->values()->all());

        $a->paketKolom->kolom()->detach($kolom->first()->id);

        expect($b->paketKolom->kolom()->count())->toBe(2);
    });

    test('sekali: distribusi untuk dataset terpilih saja', function () {
        $lama = Dataset::factory()->terbit()->create(['diterbitkan_pada' => now()->subMonth()]);
        Dataset::factory()->terbit()->create(['diterbitkan_pada' => now()]);
        $divisi = Divisi::factory()->create();

        $pemberian = beri(['divisi_ids' => [$divisi->id], 'mode' => 'sekali', 'dataset_id' => $lama->id])->sole();

        expect($pemberian->dataset_id)->toBe($lama->id)
            ->and(Distribusi::sole()->dataset_id)->toBe($lama->id);
    });

    test('satu divisi sudah punya recurring aktif → seluruh permintaan ditolak (TEST-077, AC-050-3, BR-043)', function () {
        $x = Divisi::factory()->create(['nama' => 'DIVISI X']);
        $y = Divisi::factory()->create(['nama' => 'DIVISI Y']);
        PemberianAkses::factory()->create(['divisi_id' => $x->id, 'paket_kolom_id' => $this->paket->id]);

        $galat = galatLayanan(fn () => beri(['divisi_ids' => [$y->id, $x->id]]));

        expect($galat->kode)->toBe('AKSES_SUDAH_ADA')
            ->and($galat->status)->toBe(409)
            ->and($galat->extra['divisi_bermasalah']->all())->toBe([['id' => $x->id, 'nama' => 'DIVISI X', 'alasan' => 'recurring_aktif']])
            ->and(PemberianAkses::where('divisi_id', $y->id)->exists())->toBeFalse()
            ->and(AuditLog::where('action', 'akses_diberikan')->count())->toBe(0);
    });

    test('sekali yang menduplikasi distribusi aktif ditolak; yang sudah lewat waktu tidak menghalangi (BR-049)', function () {
        $dataset = Dataset::factory()->terbit()->create();
        $aktif = Divisi::factory()->create();
        $lewat = Divisi::factory()->create();
        foreach ([[$aktif, false], [$lewat, true]] as [$divisi, $lewatWaktu]) {
            $p = PemberianAkses::factory()->sekali($dataset)->create(['divisi_id' => $divisi->id]);
            $factory = Distribusi::factory()->for($p);
            ($lewatWaktu ? $factory->lewatWaktu() : $factory)->create(['dataset_id' => $dataset->id]);
        }

        $galat = galatLayanan(fn () => beri(['divisi_ids' => [$aktif->id], 'mode' => 'sekali', 'dataset_id' => $dataset->id]));
        expect($galat->extra['divisi_bermasalah'][0]['alasan'])->toBe('distribusi_aktif');

        beri(['divisi_ids' => [$lewat->id], 'mode' => 'sekali', 'dataset_id' => $dataset->id]);

        expect(Distribusi::where('divisi_id', $lewat->id)->pluck('status')->sort()->values()->all())->toBe(['aktif', 'kedaluwarsa']);
    });
});

describe('terbit menurunkan akses recurring (FR-053)', function () {
    test('hanya recurring aktif dengan divisi aktif yang menerima (TEST-085, AC-053-1)', function () {
        $layak = PemberianAkses::factory()->create();
        $layak->paketKolom->kolom()->attach(MasterKolom::factory()->create()->id);
        PemberianAkses::factory()->create(['divisi_id' => Divisi::factory()->create(['is_active' => false])->id]);
        PemberianAkses::factory()->dicabut()->create();
        PemberianAkses::factory()->sekali()->create();
        $dataset = Dataset::factory()->terbit()->create();

        expect($this->service->turunkanRecurring($dataset))->toBe(1)
            ->and(Distribusi::where('dataset_id', $dataset->id)->sole()->pemberian_akses_id)->toBe($layak->id);
    });

    test('distribusi dataset bulan lalu tetap aktif sampai masa berlakunya habis (TEST-086, AC-053-2)', function () {
        $pemberian = PemberianAkses::factory()->create();
        $pemberian->paketKolom->kolom()->attach(MasterKolom::factory()->create()->id);
        $lama = Distribusi::factory()->for($pemberian)->create(['tersedia_pada' => now()->subDays(2), 'berlaku_sampai' => now()->addDays(5)]);

        $this->service->turunkanRecurring(Dataset::factory()->terbit()->create());

        expect($lama->fresh()->status_efektif)->toBe('aktif')
            ->and(Distribusi::where('pemberian_akses_id', $pemberian->id)->count())->toBe(2);
    });
});

describe('cabut (FR-052)', function () {
    test('distribusi aktif ikut dicabut, dan terbit berikutnya tidak menurunkan lagi (TEST-083, AC-052-1)', function () {
        $pemberian = PemberianAkses::factory()->create();
        $aktif = Distribusi::factory()->for($pemberian)->create();
        $lewat = Distribusi::factory()->for($pemberian)->lewatWaktu()->create();

        expect($this->service->cabut($pemberian, 'Divisi sudah tidak membutuhkan data ini.', $this->admin))->toBe(1);

        $pemberian->refresh();
        expect($pemberian->status)->toBe('dicabut')
            ->and($pemberian->dicabut_oleh)->toBe($this->admin->id)
            ->and($pemberian->alasan_cabut)->toBe('Divisi sudah tidak membutuhkan data ini.')
            ->and($aktif->fresh()->status)->toBe('dicabut')
            ->and($lewat->fresh()->status)->toBe('kedaluwarsa')
            ->and(AuditLog::where('action', 'akses_dicabut')->sole()->metadata)->toBe(['alasan' => 'Divisi sudah tidak membutuhkan data ini.', 'distribusi_dicabut' => 1]);

        expect($this->service->turunkanRecurring(Dataset::factory()->terbit()->create()))->toBe(0);
    });

    test('pemberian yang sudah dicabut tidak bisa dicabut lagi (TEST-084, AC-052-2)', function () {
        $pemberian = PemberianAkses::factory()->dicabut()->create();

        expect(galatLayanan(fn () => $this->service->cabut($pemberian, 'Alasan yang cukup panjang.', $this->admin))->kode)
            ->toBe('STATUS_TIDAK_SESUAI');
    });
});

describe('tarik dataset (FR-046)', function () {
    test('distribusi aktif dicabut, pemberian sekali selesai, recurring tetap aktif, baris data tetap ada (BR-048)', function () {
        $dataset = Dataset::factory()->terbit(5)->create();
        $recurring = PemberianAkses::factory()->create();
        $sekali = PemberianAkses::factory()->sekali($dataset)->create();
        Distribusi::factory()->for($recurring)->create(['dataset_id' => $dataset->id]);
        Distribusi::factory()->for($sekali)->create(['dataset_id' => $dataset->id]);

        expect($this->service->tarikDataset($dataset, 'File salah periode, diganti versi koreksi.', $this->admin))->toBe(2);

        $dataset->refresh();
        expect($dataset->status)->toBe('ditarik')
            ->and($dataset->ditutup_oleh)->toBe($this->admin->id)
            ->and($dataset->alasan_tutup)->toBe('File salah periode, diganti versi koreksi.')
            ->and(Distribusi::where('dataset_id', $dataset->id)->pluck('status')->unique()->all())->toBe(['dicabut'])
            ->and($sekali->fresh()->status)->toBe('selesai')
            ->and($recurring->fresh()->status)->toBe('aktif')
            ->and(AuditLog::where('action', 'dataset_ditarik')->sole()->metadata)
            ->toBe(['alasan' => 'File salah periode, diganti versi koreksi.', 'distribusi_dicabut' => 2, 'pemberian_sekali_selesai' => 1]);
    });

    test('hanya dataset terbit yang bisa ditarik', function () {
        $dataset = Dataset::factory()->siap()->create();

        expect(galatLayanan(fn () => $this->service->tarikDataset($dataset, 'Alasan yang cukup panjang.', $this->admin))->kode)
            ->toBe('STATUS_TIDAK_SESUAI');
    });
});

test('masa berlaku mengikuti konfigurasi (BR-050)', function () {
    config(['prism.masa_berlaku_hari' => 3]);

    expect($this->service->hitungBerlakuSampai(Carbon::parse('2026-11-04 23:30:00'))->toDateTimeString())->toBe('2026-11-07 23:30:00');
});
