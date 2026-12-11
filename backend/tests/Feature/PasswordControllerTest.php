<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;

// Ganti password memperbarui ID sesi, jadi request harus datang dari frontend (bersesi)
beforeEach(fn () => $this->withHeader('Referer', 'http://localhost'));

function dataGantiPassword(array $timpa = []): array
{
    return [
        'password_lama' => 'password',
        'password' => 'PasswordBaru2026',
        'password_confirmation' => 'PasswordBaru2026',
        ...$timpa,
    ];
}

test('ganti password mencabut kewajiban ganti dan membuka fitur lain (TEST-033)', function () {
    $user = User::factory()->adminHr()->wajibGantiPassword()->create();
    $this->actingAs($user);

    $this->putJson('/api/user/password', dataGantiPassword())
        ->assertOk()
        ->assertJsonPath('must_change_password', false)
        ->assertJsonMissingPath('password');

    $user->refresh();
    expect($user->must_change_password)->toBeFalse()
        ->and($user->password_changed_at)->not->toBeNull()
        ->and(Hash::check('PasswordBaru2026', $user->password))->toBeTrue();

    $this->getJson('/api/divisi')->assertOk();
    $this->assertDatabaseHas('audit_logs', ['action' => 'password_diganti', 'user_id' => $user->id]);
});

test('password lama yang salah ditolak 422 dan password tidak berubah (TEST-032)', function () {
    $user = User::factory()->wajibGantiPassword()->create();

    $this->actingAs($user)
        ->putJson('/api/user/password', dataGantiPassword(['password_lama' => 'bukan-password-lama']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['password_lama' => 'Password salah.']);

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue()
        ->and($user->fresh()->must_change_password)->toBeTrue();
});

test('password baru yang sama dengan password lama ditolak 422', function () {
    $this->actingAs(User::factory()->create())
        ->putJson('/api/user/password', dataGantiPassword([
            'password_lama' => 'password',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['password']);
});

test('password baru yang lemah ditolak 422 (BR-014)', function () {
    $this->actingAs(User::factory()->create())
        ->putJson('/api/user/password', dataGantiPassword(['password' => 'pendek1', 'password_confirmation' => 'pendek1']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['password']);
});

test('tamu ditolak 401', function () {
    $this->putJson('/api/user/password', dataGantiPassword())->assertUnauthorized();
});
