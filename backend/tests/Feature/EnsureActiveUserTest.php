<?php

use App\Models\User;

beforeEach(fn () => $this->withHeader('Referer', 'http://localhost'));

test('akun atau divisi yang dinonaktifkan saat sesi berjalan langsung ditolak 401 dan sesinya diakhiri (TEST-007)', function (Closure $nonaktifkan) {
    $user = User::factory()->create();
    $login = $this->postJson('/api/login', ['email' => $user->email, 'password' => 'password'])->assertOk();
    lanjutkanSesi($login);
    $this->getJson('/api/user')->assertOk();

    $nonaktifkan($user);
    auth()->forgetGuards();

    $this->getJson('/api/user')
        ->assertUnauthorized()
        ->assertJsonPath('message', 'Sesi Anda berakhir karena akun atau divisi tidak aktif.');

    // Sesi sudah diakhiri: walau diaktifkan kembali, user harus login ulang
    $user->update(['is_active' => true]);
    $user->divisi->update(['is_active' => true]);
    auth()->forgetGuards();

    $this->getJson('/api/user')->assertUnauthorized();
})->with([
    'akun dinonaktifkan' => fn (User $user) => $user->update(['is_active' => false]),
    'divisi PIC dinonaktifkan' => fn (User $user) => $user->divisi->update(['is_active' => false]),
]);
