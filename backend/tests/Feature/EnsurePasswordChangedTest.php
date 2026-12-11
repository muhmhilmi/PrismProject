<?php

use App\Models\User;

beforeEach(fn () => $this->withHeader('Referer', 'http://localhost'));

test('akun yang wajib ganti password ditolak 403 berkode di fitur lain (TEST-031)', function (string $method, string $url) {
    $this->actingAs(User::factory()->adminHr()->wajibGantiPassword()->create())
        ->json($method, $url)
        ->assertForbidden()
        ->assertJsonPath('code', 'PASSWORD_HARUS_DIGANTI')
        ->assertJsonPath('message', 'Anda wajib mengganti password sebelum melanjutkan.');
})->with([
    'daftar divisi' => ['GET', '/api/divisi'],
    'daftar pengguna' => ['GET', '/api/users'],
    'tambah divisi' => ['POST', '/api/divisi'],
]);

test('akun yang wajib ganti password tetap bisa melihat profil sendiri dan logout', function () {
    $user = User::factory()->wajibGantiPassword()->create();
    $login = $this->postJson('/api/login', ['email' => $user->email, 'password' => 'password'])->assertOk();
    lanjutkanSesi($login);

    $this->getJson('/api/user')
        ->assertOk()
        ->assertJsonPath('must_change_password', true);

    $this->postJson('/api/logout')->assertNoContent();
});

test('akun yang sudah mengganti password tidak terhalang', function () {
    $this->actingAs(User::factory()->adminHr()->create())
        ->getJson('/api/divisi')
        ->assertOk();
});
