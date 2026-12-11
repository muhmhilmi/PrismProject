<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

// Menggantikan ExampleTest bawaan (dulu menguji halaman Blade welcome).
test('health check aplikasi merespons', function () {
    $this->get('/up')->assertOk();
});

test('backend tidak menyajikan halaman di root karena hanya API', function () {
    $this->getJson('/')->assertNotFound();
});

test('file privat (unggahan & ekspor pegawai) tidak punya jalur web', function () {
    Storage::fake('local');
    Storage::disk('local')->put('unggahan/contoh.xlsx', 'isi');

    expect(Route::has('storage.local'))->toBeFalse();
    $this->get('/storage/unggahan/contoh.xlsx')->assertNotFound();
});
