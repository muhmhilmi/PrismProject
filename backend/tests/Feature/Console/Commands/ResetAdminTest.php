<?php

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

const PROMPT_PASSWORD = 'Password sementara baru (min. 12 karakter, huruf & angka)';
const PROMPT_ULANGI = 'Ulangi password sementara';

test('mereset password Admin HR, mewajibkan ganti, mengakhiri sesi, dan tercatat sebagai aksi system (TEST-139)', function () {
    $admin = User::factory()->adminHr()->create(['email' => 'admin@contoh.test']);
    DB::table('sessions')->insert(['id' => 'sesi-uji', 'user_id' => $admin->id, 'payload' => '', 'last_activity' => time()]);

    $this->artisan('prism:reset-admin', ['email' => 'Admin@Contoh.TEST'])
        ->expectsQuestion(PROMPT_PASSWORD, 'Darurat2026Baru')
        ->expectsQuestion(PROMPT_ULANGI, 'Darurat2026Baru')
        ->expectsOutputToContain('berhasil di-reset')
        ->assertSuccessful();

    $admin->refresh();
    expect(Hash::check('Darurat2026Baru', $admin->password))->toBeTrue()
        ->and($admin->must_change_password)->toBeTrue();
    $this->assertDatabaseMissing('sessions', ['user_id' => $admin->id]);

    $log = AuditLog::where('action', 'password_direset')->sole();
    expect($log->user_id)->toBeNull()
        ->and($log->ip_address)->toBeNull()
        ->and($log->object_id)->toBe((string) $admin->id)
        ->and($log->metadata)->toBe(['aktor' => 'system', 'melalui' => 'prism:reset-admin']);
});

test('menolak akun yang bukan Admin HR, tidak ada, atau nonaktif', function (Closure $siapkanAkun, string $pesan) {
    $siapkanAkun();

    $this->artisan('prism:reset-admin', ['email' => 'target@contoh.test'])
        ->expectsOutputToContain($pesan)
        ->assertFailed();

    $this->assertDatabaseMissing('audit_logs', ['action' => 'password_direset']);
})->with([
    'bukan Admin HR' => [fn () => User::factory()->pimpinan()->create(['email' => 'target@contoh.test']), 'Tidak ada akun Admin HR'],
    'email tidak terdaftar' => [fn () => null, 'Tidak ada akun Admin HR'],
    'Admin HR nonaktif' => [fn () => User::factory()->adminHr()->nonaktif()->create(['email' => 'target@contoh.test']), 'tidak aktif'],
]);

test('menolak password lemah atau konfirmasi yang berbeda tanpa mengubah apa pun', function (string $password, string $ulangi) {
    $admin = User::factory()->adminHr()->create(['email' => 'admin@contoh.test']);

    $this->artisan('prism:reset-admin', ['email' => 'admin@contoh.test'])
        ->expectsQuestion(PROMPT_PASSWORD, $password)
        ->expectsQuestion(PROMPT_ULANGI, $ulangi)
        ->assertFailed();

    expect(Hash::check('password', $admin->fresh()->password))->toBeTrue()
        ->and($admin->fresh()->must_change_password)->toBeFalse();
})->with([
    'terlalu pendek' => ['Pendek2026', 'Pendek2026'],
    'tanpa angka' => ['HanyaHurufSajaYa', 'HanyaHurufSajaYa'],
    'konfirmasi berbeda' => ['Darurat2026Baru', 'Darurat2026Lain'],
]);
