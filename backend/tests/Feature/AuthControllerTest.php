<?php

use App\Models\AuditLog;
use App\Models\Divisi;
use App\Models\User;
use Database\Seeders\AdminSeeder;

// Login & logout memakai sesi; Sanctum hanya memulai sesi untuk request
// yang datang dari domain frontend, jadi tiru header SPA.
beforeEach(fn () => $this->withHeader('Referer', 'http://localhost'));

const PESAN_LOGIN_GAGAL = 'Email atau password salah, atau akun tidak aktif.';

test('login dengan password benar mengembalikan user dan sesi aktif (TEST-001)', function () {
    $user = User::factory()->create();

    $login = $this->postJson('/api/login', ['email' => $user->email, 'password' => 'password'])
        ->assertOk()
        ->assertJsonPath('id', $user->id)
        ->assertJsonPath('role', 'pic_divisi')
        ->assertJsonPath('divisi.id', $user->divisi_id)
        ->assertJsonMissingPath('password');

    lanjutkanSesi($login);
    $this->getJson('/api/user')->assertOk()->assertJsonPath('id', $user->id);

    $this->assertDatabaseHas('audit_logs', ['action' => 'login', 'user_id' => $user->id]);
    expect($user->fresh()->last_login_at)->not->toBeNull();
});

test('login pertama Admin HR hasil seeder wajib ganti password sebelum memakai fitur lain (TEST-138)', function () {
    $_SERVER['PRISM_ADMIN_EMAIL'] = $_ENV['PRISM_ADMIN_EMAIL'] = 'admin.awal@contoh.test';
    $_SERVER['PRISM_ADMIN_PASSWORD'] = $_ENV['PRISM_ADMIN_PASSWORD'] = 'PasswordDariEnv2026';
    $this->seed(AdminSeeder::class);
    unset($_SERVER['PRISM_ADMIN_EMAIL'], $_ENV['PRISM_ADMIN_EMAIL'], $_SERVER['PRISM_ADMIN_PASSWORD'], $_ENV['PRISM_ADMIN_PASSWORD']);

    $login = $this->postJson('/api/login', ['email' => 'admin.awal@contoh.test', 'password' => 'PasswordDariEnv2026'])
        ->assertOk()
        ->assertJsonPath('must_change_password', true);

    lanjutkanSesi($login);
    $this->getJson('/api/divisi')
        ->assertForbidden()
        ->assertJsonPath('code', 'PASSWORD_HARUS_DIGANTI');
});

test('login dengan password salah ditolak 422 dan dicatat tanpa password (TEST-002)', function () {
    $user = User::factory()->create();

    $this->postJson('/api/login', ['email' => $user->email, 'password' => 'salah-sekali'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email' => PESAN_LOGIN_GAGAL]);

    $this->assertGuest();

    $log = AuditLog::where('action', 'login_gagal')->sole();
    expect($log->user_id)->toBeNull()
        ->and($log->metadata)->toBe(['email' => $user->email]);
});

test('login akun nonaktif ditolak 422 dengan pesan yang sama seperti password salah (TEST-003)', function () {
    $user = User::factory()->nonaktif()->create();

    $this->postJson('/api/login', ['email' => $user->email, 'password' => 'password'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email' => PESAN_LOGIN_GAGAL]);

    $this->assertGuest();
});

test('login PIC yang divisinya nonaktif ditolak 422 dengan pesan generik (TEST-004)', function () {
    $user = User::factory()->pic(Divisi::factory()->nonaktif()->create())->create();

    $this->postJson('/api/login', ['email' => $user->email, 'password' => 'password'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email' => PESAN_LOGIN_GAGAL]);

    $this->assertGuest();
    $this->assertDatabaseHas('audit_logs', ['action' => 'login_gagal', 'user_id' => null]);
});

test('login Admin HR dan Pimpinan tidak bergantung pada divisi', function (string $peran) {
    $user = User::factory()->{$peran}()->create();

    $this->postJson('/api/login', ['email' => $user->email, 'password' => 'password'])->assertOk();
})->with(['admin HR' => 'adminHr', 'pimpinan' => 'pimpinan']);

test('email login tidak membedakan huruf besar dan kecil (BR-010)', function () {
    $user = User::factory()->create(['email' => 'budi@contoh.test']);

    $this->postJson('/api/login', ['email' => 'Budi@Contoh.TEST', 'password' => 'password'])
        ->assertOk()
        ->assertJsonPath('id', $user->id);
});

test('percobaan ke-6 dalam semenit untuk email yang sama ditolak 429, email lain tetap bisa dicoba (TEST-005)', function () {
    $user = User::factory()->create();
    $lain = User::factory()->create();

    foreach (range(1, 5) as $percobaan) {
        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'salah'])->assertUnprocessable();
    }

    // Password benar pun ditolak selama masih dibatasi
    $this->postJson('/api/login', ['email' => $user->email, 'password' => 'password'])->assertTooManyRequests();

    $this->postJson('/api/login', ['email' => $lain->email, 'password' => 'salah'])->assertUnprocessable();
});

test('lebih dari 20 percobaan semenit dari satu IP ditolak 429 walau emailnya berbeda (BR-017)', function () {
    foreach (range(1, 20) as $percobaan) {
        $this->postJson('/api/login', ['email' => "akun{$percobaan}@contoh.test", 'password' => 'salah'])
            ->assertUnprocessable();
    }

    $this->postJson('/api/login', ['email' => 'akun21@contoh.test', 'password' => 'salah'])->assertTooManyRequests();
});

test('login tanpa email dan password ditolak 422', function () {
    $this->postJson('/api/login', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email', 'password']);
});

test('setelah logout sesi berakhir dan /api/user mengembalikan 401 (TEST-006)', function () {
    $user = User::factory()->create();
    $login = $this->postJson('/api/login', ['email' => $user->email, 'password' => 'password'])->assertOk();
    lanjutkanSesi($login);

    $this->postJson('/api/logout')->assertNoContent();

    // Cookie sesi lama masih dikirim, tetapi sesinya sudah dihapus saat logout
    auth()->forgetGuards();
    $this->getJson('/api/user')->assertUnauthorized();
    $this->assertDatabaseHas('audit_logs', ['action' => 'logout', 'user_id' => $user->id]);
});

test('/api/user mengembalikan 401 untuk tamu', function () {
    $this->getJson('/api/user')->assertUnauthorized();
});
