<?php

use App\Exceptions\BusinessRuleException;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Route;

test('pelanggaran aturan bisnis dikirim sebagai JSON berkode dan tidak dicatat sebagai error', function () {
    Exceptions::fake();
    Route::get('/api/_uji/aturan', fn () => throw new BusinessRuleException(
        'PERIODE_SUDAH_TERBIT',
        'Dataset periode ini sudah terbit.',
        extra: ['dataset_id' => 'abc'],
    ));

    $this->getJson('/api/_uji/aturan')
        ->assertConflict()
        ->assertExactJson([
            'message' => 'Dataset periode ini sudah terbit.',
            'code' => 'PERIODE_SUDAH_TERBIT',
            'dataset_id' => 'abc',
        ]);

    Exceptions::assertNotReported(BusinessRuleException::class);
});

test('tanpa pesan eksplisit, pesan diambil dari lang/pesan sesuai kode dan status bisa diatur', function () {
    app('translator')->addLines(['pesan.UJI_KODE' => 'Pesan uji dari file bahasa.'], app()->getLocale());
    Route::get('/api/_uji/aturan', fn () => throw new BusinessRuleException('UJI_KODE', status: 410));

    $this->getJson('/api/_uji/aturan')
        ->assertGone()
        ->assertExactJson(['message' => 'Pesan uji dari file bahasa.', 'code' => 'UJI_KODE']);
});

test('error server di production hanya menampilkan pesan umum tanpa detail teknis (TEST-130)', function () {
    Exceptions::fake();
    config(['app.debug' => false]);
    Route::get('/api/_uji/rusak', fn () => throw new RuntimeException('SQLSTATE rahasia tabel users'));

    $this->getJson('/api/_uji/rusak')
        ->assertServerError()
        ->assertExactJson(['message' => __('pesan.SERVER_ERROR')]);

    // Detail tetap tercatat di log untuk developer
    Exceptions::assertReported(RuntimeException::class);
});

test('saat debug aktif (development), detail error tetap ditampilkan', function () {
    config(['app.debug' => true]);
    Route::get('/api/_uji/rusak', fn () => throw new RuntimeException('detail untuk developer'));

    $this->getJson('/api/_uji/rusak')
        ->assertServerError()
        ->assertJsonPath('message', 'detail untuk developer');
});
