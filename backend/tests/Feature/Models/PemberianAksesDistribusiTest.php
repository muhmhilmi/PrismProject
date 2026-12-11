<?php

use App\Models\Dataset;
use App\Models\Distribusi;
use App\Models\Divisi;
use App\Models\PemberianAkses;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

describe('status efektif distribusi (BR-052)', function () {
    test('aktif yang lewat masa berlaku dianggap kedaluwarsa walau scheduler belum jalan (TEST-081, AC-051-1)', function (Closure $buat, string $efektif) {
        expect($buat()->status_efektif)->toBe($efektif);
    })->with([
        'aktif, masih berlaku' => [fn () => Distribusi::factory()->create(), 'aktif'],
        'aktif, lewat 1 menit' => [fn () => Distribusi::factory()->create(['tersedia_pada' => now()->subDays(7)->subMinutes(2), 'berlaku_sampai' => now()->subMinute()]), 'kedaluwarsa'],
        'sudah ditandai kedaluwarsa' => [fn () => Distribusi::factory()->kedaluwarsa()->create(), 'kedaluwarsa'],
        'dicabut tetap dicabut' => [fn () => Distribusi::factory()->dicabut()->create(), 'dicabut'],
        'dicabut & lewat waktu tetap dicabut' => [fn () => Distribusi::factory()->lewatWaktu()->dicabut()->create(), 'dicabut'],
    ]);

    test('scope aktifEfektif & berstatusEfektif mengikuti status efektif', function () {
        $aktif = Distribusi::factory()->create();
        $lewat = Distribusi::factory()->lewatWaktu()->create();
        $kedaluwarsa = Distribusi::factory()->kedaluwarsa()->create();
        $dicabut = Distribusi::factory()->dicabut()->create();

        expect(Distribusi::aktifEfektif()->pluck('id')->all())->toBe([$aktif->id])
            ->and(Distribusi::berstatusEfektif('aktif')->pluck('id')->all())->toBe([$aktif->id])
            ->and(Distribusi::berstatusEfektif('kedaluwarsa')->pluck('id')->sort()->values()->all())
            ->toBe(collect([$lewat->id, $kedaluwarsa->id])->sort()->values()->all())
            ->and(Distribusi::berstatusEfektif('dicabut')->pluck('id')->all())->toBe([$dicabut->id]);
    });

    test('masa berlaku default 7 hari dari tersedia (BR-050)', function () {
        $distribusi = Distribusi::factory()->create();

        expect((int) $distribusi->tersedia_pada->diffInDays($distribusi->berlaku_sampai))->toBe(7);
    });
});

test('distribusi mengikuti divisi & paket pemberian aksesnya, dengan relasi lengkap', function () {
    $pemberian = PemberianAkses::factory()->create();
    $distribusi = Distribusi::factory()->for($pemberian)->create()->fresh(['pemberianAkses', 'dataset', 'divisi', 'paketKolom']);

    expect($distribusi->divisi_id)->toBe($pemberian->divisi_id)
        ->and($distribusi->paket_kolom_id)->toBe($pemberian->paket_kolom_id)
        ->and($distribusi->divisi->is($pemberian->divisi))->toBeTrue()
        ->and($distribusi->dataset->status)->toBe('terbit')
        ->and($pemberian->distribusi()->count())->toBe(1)
        ->and($distribusi->dataset->distribusi()->count())->toBe(1)
        ->and($pemberian->pemberi->role)->toBe('admin_hr');
});

test('status & data pencabutan tidak dapat diisi massal', function () {
    $pemberian = new PemberianAkses(['mode' => 'recurring', 'status' => 'dicabut', 'dicabut_oleh' => 1]);
    $distribusi = new Distribusi(['status' => 'dicabut']);

    expect($pemberian->mode)->toBe('recurring')
        ->and($pemberian->status)->toBeNull()
        ->and($pemberian->dicabut_oleh)->toBeNull()
        ->and($distribusi->status)->toBeNull();
});

test('recurring yang dicabut boleh diberikan lagi untuk divisi yang sama', function () {
    $divisi = Divisi::factory()->create();
    PemberianAkses::factory()->dicabut()->create(['divisi_id' => $divisi->id]);
    PemberianAkses::factory()->create(['divisi_id' => $divisi->id]);
    // Sekali juga boleh berdampingan dengan recurring
    PemberianAkses::factory()->sekali()->create(['divisi_id' => $divisi->id]);

    expect(PemberianAkses::count())->toBe(3);
});

test('distribusi yang sudah dicabut tidak menghalangi distribusi aktif baru untuk dataset & divisi sama', function () {
    $lama = Distribusi::factory()->dicabut()->create();
    $pemberianBaru = PemberianAkses::factory()->sekali($lama->dataset)->create(['divisi_id' => $lama->divisi_id]);

    Distribusi::factory()->for($pemberianBaru)->create(['dataset_id' => $lama->dataset_id]);

    expect(Distribusi::where('dataset_id', $lama->dataset_id)->count())->toBe(2);
});

test('database menolak data pemberian akses & distribusi yang tidak sah', function (Closure $simpan, string $constraint) {
    expect(fn () => DB::transaction($simpan))->toThrow(QueryException::class, $constraint);
})->with([
    'mode tidak dikenal' => [fn () => PemberianAkses::factory()->create(['mode' => 'selamanya']), 'pemberian_akses_mode_check'],
    'status tidak dikenal' => [fn () => PemberianAkses::factory()->create(['status' => 'ditunda']), 'pemberian_akses_status_check'],
    'recurring menunjuk dataset (BR-041)' => [
        fn () => PemberianAkses::factory()->create(['dataset_id' => Dataset::factory()->terbit()->create()->id]),
        'pemberian_akses_dataset_check',
    ],
    'sekali tanpa dataset (BR-041)' => [fn () => PemberianAkses::factory()->create(['mode' => 'sekali']), 'pemberian_akses_dataset_check'],
    'dicabut tanpa alasan (BR-047)' => [
        fn () => PemberianAkses::factory()->dicabut()->create(['alasan_cabut' => null]),
        'pemberian_akses_cabut_check',
    ],
    'aktif tetapi punya data pencabutan' => [
        fn () => PemberianAkses::factory()->create(['dicabut_oleh' => User::factory()->adminHr()->create()->id, 'dicabut_pada' => now(), 'alasan_cabut' => 'Alasan cukup panjang']),
        'pemberian_akses_cabut_check',
    ],
    'dua recurring aktif untuk divisi sama (BR-042)' => [function () {
        $pertama = PemberianAkses::factory()->create();
        PemberianAkses::factory()->create(['divisi_id' => $pertama->divisi_id]);
    }, 'pemberian_akses_recurring_aktif_unik'],
    'satu paket kolom dipakai dua akses' => [function () {
        $pertama = PemberianAkses::factory()->create();
        PemberianAkses::factory()->dicabut()->create(['paket_kolom_id' => $pertama->paket_kolom_id]);
    }, 'pemberian_akses_paket_kolom_unik'],
    'status distribusi tidak dikenal' => [fn () => Distribusi::factory()->create(['status' => 'ditahan']), 'distribusi_status_check'],
    'berlaku sampai sebelum tersedia' => [
        fn () => Distribusi::factory()->create(['tersedia_pada' => now(), 'berlaku_sampai' => now()->subHour()]),
        'distribusi_masa_berlaku_check',
    ],
    'dua distribusi dari pemberian yang sama untuk dataset sama (BR-045)' => [function () {
        $pertama = Distribusi::factory()->create();
        Distribusi::factory()->dicabut()->create(['pemberian_akses_id' => $pertama->pemberian_akses_id, 'dataset_id' => $pertama->dataset_id]);
    }, 'distribusi_pemberian_akses_id_dataset_id_unique'],
    'dua distribusi aktif untuk dataset & divisi sama (BR-049)' => [function () {
        $pertama = Distribusi::factory()->create();
        $sekali = PemberianAkses::factory()->sekali()->create(['divisi_id' => $pertama->divisi_id]);
        Distribusi::factory()->for($sekali)->create(['dataset_id' => $pertama->dataset_id]);
    }, 'distribusi_aktif_unik'],
]);
