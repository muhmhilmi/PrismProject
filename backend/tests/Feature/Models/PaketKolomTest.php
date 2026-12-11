<?php

use App\Models\MasterKolom;
use App\Models\PaketKolom;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

test('satu kolom hanya bisa masuk sekali ke paket yang sama', function () {
    $paket = PaketKolom::factory()->create();
    $kolom = MasterKolom::factory()->create();
    $paket->kolom()->attach($kolom);

    expect(fn () => DB::transaction(fn () => $paket->kolom()->attach($kolom)))->toThrow(QueryException::class);
    expect($paket->kolom()->count())->toBe(1);
});

test('kolom paket tercatat waktu dimasukkan oleh database', function () {
    $paket = PaketKolom::factory()->create();
    $paket->kolom()->attach(MasterKolom::factory()->create());

    expect(DB::table('paket_kolom_isi')->value('created_at'))->not->toBeNull();
});

test('buatPaket membuat paket baru berisi kolom yang diberikan', function () {
    $kolom = MasterKolom::factory()->count(2)->create();

    $a = PaketKolom::buatPaket($kolom->pluck('id'), null);
    $b = PaketKolom::buatPaket($kolom->pluck('id'), null);

    expect($a->id)->not->toBe($b->id)
        ->and($a->kolom()->count())->toBe(2);
});
