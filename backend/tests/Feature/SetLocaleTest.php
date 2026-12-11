<?php

use App\Models\Entitas;
use App\Models\User;

test('pesan validasi mengikuti bahasa dari header Accept-Language (TEST-118)', function (string $header, string $pesan) {
    Entitas::factory()->plnPusat()->create();

    $this->actingAs(User::factory()->adminHr()->create())
        ->withHeader('Accept-Language', $header)
        ->postJson('/api/divisi', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['nama' => $pesan]);
})->with([
    'Indonesia' => ['id', 'Kolom nama wajib diisi.'],
    'English' => ['en', 'The name field is required.'],
    'header browser English' => ['en-US,en;q=0.9', 'The name field is required.'],
    'header browser Indonesia' => ['id-ID,id;q=0.9,en;q=0.8', 'Kolom nama wajib diisi.'],
    'bahasa tidak didukung jatuh ke Indonesia (BR-080)' => ['fr-FR,fr;q=0.9', 'Kolom nama wajib diisi.'],
]);

test('pesan login gagal tampil dalam English bila diminta', function () {
    $user = User::factory()->create();

    $this->withHeaders(['Referer' => 'http://localhost', 'Accept-Language' => 'en'])
        ->postJson('/api/login', ['email' => $user->email, 'password' => 'salah'])
        ->assertJsonValidationErrors(['email' => 'Incorrect email or password, or the account is inactive.']);
});

test('pesan tidak berwenang (403) tampil dalam English bila diminta', function () {
    $this->actingAs(User::factory()->create())
        ->withHeader('Accept-Language', 'en')
        ->getJson('/api/divisi')
        ->assertForbidden()
        ->assertJsonPath('message', 'You are not authorized to access this feature.');
});
