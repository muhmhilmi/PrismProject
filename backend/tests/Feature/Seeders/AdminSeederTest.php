<?php

use App\Models\User;
use Database\Seeders\AdminSeeder;
use Illuminate\Support\Facades\Hash;

// AdminSeeder membaca akun awal dari env; set sementara selama test
function setEnvAdmin(?string $email, ?string $password): void
{
    foreach (['PRISM_ADMIN_EMAIL' => $email, 'PRISM_ADMIN_PASSWORD' => $password] as $kunci => $nilai) {
        if ($nilai === null) {
            unset($_SERVER[$kunci], $_ENV[$kunci]);
        } else {
            $_SERVER[$kunci] = $_ENV[$kunci] = $nilai;
        }
    }
}

afterEach(fn () => setEnvAdmin(null, null));

test('admin pertama dari seeder wajib ganti password dan emailnya huruf kecil (A-17, BR-010)', function () {
    setEnvAdmin('Admin.Baru@Contoh.Test', 'PasswordDariEnv2026');

    $this->seed(AdminSeeder::class);

    $admin = User::sole();
    expect($admin->email)->toBe('admin.baru@contoh.test')
        ->and($admin->role)->toBe('admin_hr')
        ->and($admin->must_change_password)->toBeTrue()
        ->and(Hash::check('PasswordDariEnv2026', $admin->password))->toBeTrue();
});

test('seeder tidak mengubah admin yang sudah ada', function () {
    $admin = User::factory()->adminHr()->create(['email' => 'admin@contoh.test']);
    setEnvAdmin('admin@contoh.test', 'PasswordLainDariEnv');

    $this->seed(AdminSeeder::class);

    $admin->refresh();
    expect(User::count())->toBe(1)
        ->and($admin->must_change_password)->toBeFalse()
        ->and(Hash::check('password', $admin->password))->toBeTrue();
});

test('seeder tidak membuat akun bila env admin belum diisi', function () {
    setEnvAdmin(null, null);

    $this->seed(AdminSeeder::class);

    expect(User::count())->toBe(0);
});
