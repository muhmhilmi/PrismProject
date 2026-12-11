<?php

use App\Models\AuditLog;
use App\Models\Divisi;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

// Data akun baru yang valid; tiap test menimpa field yang diuji
function dataAkunBaru(array $timpa = []): array
{
    return [
        'name' => 'Budi Santoso',
        'email' => 'budi@contoh.test',
        'role' => 'pimpinan',
        'divisi_id' => null,
        'password' => 'Sementara2026',
        'password_confirmation' => 'Sementara2026',
        ...$timpa,
    ];
}

test('selain Admin HR ditolak 403 saat membuka daftar pengguna (TEST-026)', function (User $user) {
    $this->actingAs($user)
        ->getJson('/api/users')
        ->assertForbidden();
})->with([
    'PIC divisi' => fn () => User::factory()->create(),
    'pimpinan' => fn () => User::factory()->pimpinan()->create(),
]);

describe('daftar pengguna', function () {
    test('menampilkan data aman tanpa password atau token (TEST-027)', function () {
        $admin = User::factory()->adminHr()->create(['name' => 'Admin Uji']);

        $this->actingAs($admin)
            ->getJson('/api/users')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('per_page', 25)
            ->assertExactJsonStructure([
                'data' => [['id', 'name', 'email', 'role', 'is_active', 'must_change_password', 'last_login_at', 'divisi', 'created_at']],
                'current_page', 'first_page_url', 'from', 'last_page', 'last_page_url', 'links',
                'next_page_url', 'path', 'per_page', 'prev_page_url', 'to', 'total',
            ])
            ->assertJsonMissingPath('data.0.password')
            ->assertJsonMissingPath('data.0.remember_token');
    });

    test('bisa dicari nama atau email dan difilter peran serta status', function () {
        $admin = User::factory()->adminHr()->create(['name' => 'Admin Uji']);
        User::factory()->create(['name' => 'Siti Aminah', 'email' => 'siti@contoh.test']);
        User::factory()->pimpinan()->create(['name' => 'Budi Pimpinan']);
        User::factory()->nonaktif()->create(['name' => 'Joko Nonaktif']);
        $this->actingAs($admin);

        $this->getJson('/api/users?q=SITI')->assertJsonPath('total', 1)->assertJsonPath('data.0.name', 'Siti Aminah');
        $this->getJson('/api/users?q=contoh.test')->assertJsonPath('data.0.email', 'siti@contoh.test');
        $this->getJson('/api/users?role=pimpinan')->assertJsonPath('total', 1)->assertJsonPath('data.0.name', 'Budi Pimpinan');
        $this->getJson('/api/users?status=nonaktif')->assertJsonPath('total', 1)->assertJsonPath('data.0.name', 'Joko Nonaktif');
    });
});

describe('tambah pengguna', function () {
    test('membuat PIC dengan divisinya, wajib ganti password, dan tercatat tanpa password', function () {
        $admin = User::factory()->adminHr()->create();
        $divisi = Divisi::factory()->create(['nama' => 'DIVISI UJI']);

        $this->actingAs($admin)
            ->postJson('/api/users', dataAkunBaru(['email' => 'Budi@Contoh.TEST', 'role' => 'pic_divisi', 'divisi_id' => $divisi->id]))
            ->assertCreated()
            ->assertJsonPath('email', 'budi@contoh.test')
            ->assertJsonPath('divisi.nama', 'DIVISI UJI')
            ->assertJsonPath('must_change_password', true)
            ->assertJsonMissingPath('password');

        $user = User::where('email', 'budi@contoh.test')->sole();
        expect(Hash::check('Sementara2026', $user->password))->toBeTrue();

        $log = AuditLog::where('action', 'user_dibuat')->sole();
        expect($log->user_id)->toBe($admin->id)
            ->and($log->metadata)->toBe([
                'name' => 'Budi Santoso',
                'email' => 'budi@contoh.test',
                'role' => 'pic_divisi',
                'divisi_id' => $divisi->id,
            ]);
    });

    test('PIC tanpa divisi ditolak 422 (TEST-021)', function () {
        $this->actingAs(User::factory()->adminHr()->create())
            ->postJson('/api/users', dataAkunBaru(['role' => 'pic_divisi', 'divisi_id' => null]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['divisi_id' => 'Kolom divisi wajib diisi bila peran bernilai PIC Divisi.']);
    });

    test('Pimpinan atau Admin HR yang diberi divisi ditolak 422 (TEST-022)', function (string $peran) {
        $this->actingAs(User::factory()->adminHr()->create())
            ->postJson('/api/users', dataAkunBaru(['role' => $peran, 'divisi_id' => Divisi::factory()->create()->id]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['divisi_id']);
    })->with(['pimpinan', 'admin_hr']);

    test('PIC untuk divisi nonaktif ditolak 422', function () {
        $this->actingAs(User::factory()->adminHr()->create())
            ->postJson('/api/users', dataAkunBaru(['role' => 'pic_divisi', 'divisi_id' => Divisi::factory()->nonaktif()->create()->id]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['divisi_id']);
    });

    test('email yang sudah dipakai dengan huruf berbeda ditolak 422 (TEST-023)', function () {
        User::factory()->create(['email' => 'a@x.com']);

        $this->actingAs(User::factory()->adminHr()->create())
            ->postJson('/api/users', dataAkunBaru(['email' => 'A@X.COM']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
    });

    test('password lemah ditolak 422 (BR-014)', function (string $password) {
        $this->actingAs(User::factory()->adminHr()->create())
            ->postJson('/api/users', dataAkunBaru(['password' => $password, 'password_confirmation' => $password]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['password']);
    })->with([
        'kurang dari 12 karakter' => 'Pendek2026',
        'tanpa angka' => 'HanyaHurufSaja',
        'tanpa huruf' => '123456789012',
    ]);

    test('konfirmasi password yang berbeda ditolak 422', function () {
        $this->actingAs(User::factory()->adminHr()->create())
            ->postJson('/api/users', dataAkunBaru(['password_confirmation' => 'BedaSendiri2026']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['password']);
    });
});

describe('ubah pengguna', function () {
    test('perubahan tercatat sebelum dan sesudah, dan divisi dikosongkan saat PIC menjadi Pimpinan', function () {
        $admin = User::factory()->adminHr()->create();
        $user = User::factory()->create(['name' => 'Nama Lama', 'email' => 'lama@contoh.test']);
        $divisiLama = $user->divisi_id;

        $this->actingAs($admin)
            ->putJson("/api/users/{$user->id}", ['name' => 'Nama Baru', 'email' => 'lama@contoh.test', 'role' => 'pimpinan', 'divisi_id' => null])
            ->assertOk()
            ->assertJsonPath('role', 'pimpinan')
            ->assertJsonPath('divisi', null);

        $log = AuditLog::where('action', 'user_diubah')->sole();
        expect($log->metadata)->toBe([
            'sebelum' => ['name' => 'Nama Lama', 'email' => 'lama@contoh.test', 'role' => 'pic_divisi', 'divisi_id' => $divisiLama],
            'sesudah' => ['name' => 'Nama Baru', 'email' => 'lama@contoh.test', 'role' => 'pimpinan', 'divisi_id' => null],
        ]);
    });

    test('Admin HR boleh mengubah nama sendiri tetapi tidak boleh mengubah perannya sendiri (BR-012)', function () {
        $admin = User::factory()->adminHr()->create(['email' => 'admin@contoh.test']);
        $this->actingAs($admin);

        $this->putJson("/api/users/{$admin->id}", ['name' => 'Nama Baru', 'email' => 'admin@contoh.test', 'role' => 'admin_hr'])
            ->assertOk();

        $this->putJson("/api/users/{$admin->id}", ['name' => 'Nama Baru', 'email' => 'admin@contoh.test', 'role' => 'pimpinan'])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'TIDAK_BOLEH_UBAH_DIRI_SENDIRI');

        expect($admin->fresh()->role)->toBe('admin_hr');
    });
});

describe('status pengguna', function () {
    test('Admin HR tidak boleh menonaktifkan dirinya sendiri (TEST-024)', function () {
        $admin = User::factory()->adminHr()->create();

        $this->actingAs($admin)
            ->patchJson("/api/users/{$admin->id}/status", ['is_active' => false])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'TIDAK_BOLEH_UBAH_DIRI_SENDIRI');

        expect($admin->fresh()->is_active)->toBeTrue();
    });

    test('menonaktifkan akun menghapus semua sesinya dan tercatat', function () {
        $admin = User::factory()->adminHr()->create();
        $user = User::factory()->create();
        DB::table('sessions')->insert(['id' => 'sesi-uji', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

        $this->actingAs($admin)
            ->patchJson("/api/users/{$user->id}/status", ['is_active' => false])
            ->assertOk()
            ->assertJsonPath('is_active', false);

        $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user_dinonaktifkan', 'object_id' => (string) $user->id]);
    });

    test('mengirim status yang sama tidak mengubah apa pun dan tidak dicatat ulang', function () {
        $user = User::factory()->create();

        $this->actingAs(User::factory()->adminHr()->create())
            ->patchJson("/api/users/{$user->id}/status", ['is_active' => true])
            ->assertOk();

        $this->assertDatabaseMissing('audit_logs', ['action' => 'user_diaktifkan']);
    });
});

describe('Admin HR aktif terakhir (BR-013, TEST-025)', function () {
    // Lewat HTTP biasa kondisi ini tidak bisa terjadi: pelaku selalu Admin HR aktif lain
    // dan tidak boleh mengubah dirinya sendiri. Penjagaan ini untuk dua admin yang
    // saling menonaktifkan bersamaan, jadi diuji langsung di model.
    test('terdeteksi bila hanya tersisa satu Admin HR aktif', function () {
        $admin = User::factory()->adminHr()->create();
        User::factory()->adminHr()->nonaktif()->create();

        expect(DB::transaction(fn () => $admin->adalahAdminAktifTerakhir()))->toBeTrue();
    });

    test('tidak terdeteksi bila masih ada Admin HR aktif lain, atau bila user bukan Admin HR aktif', function () {
        $admin = User::factory()->adminHr()->create();
        User::factory()->adminHr()->create();

        expect(DB::transaction(fn () => $admin->adalahAdminAktifTerakhir()))->toBeFalse()
            ->and(User::factory()->pimpinan()->create()->adalahAdminAktifTerakhir())->toBeFalse();
    });
});

describe('reset password oleh Admin HR (FR-011)', function () {
    test('mengakhiri semua sesi user dan memaksanya login dengan password sementara (TEST-028)', function () {
        $user = User::factory()->create();
        DB::table('sessions')->insert(['id' => 'sesi-uji', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

        $this->actingAs(User::factory()->adminHr()->create())
            ->postJson("/api/users/{$user->id}/reset-password", ['password' => 'Sementara2026', 'password_confirmation' => 'Sementara2026'])
            ->assertNoContent();

        $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
        $user->refresh();
        expect($user->must_change_password)->toBeTrue()
            ->and(Hash::check('Sementara2026', $user->password))->toBeTrue()
            ->and(Hash::check('password', $user->password))->toBeFalse();
    });

    test('user yang di-reset login dengan password sementara dan diberi tahu wajib ganti', function () {
        $user = User::factory()->create();
        $this->actingAs(User::factory()->adminHr()->create())
            ->postJson("/api/users/{$user->id}/reset-password", ['password' => 'Sementara2026', 'password_confirmation' => 'Sementara2026']);
        auth()->forgetGuards();

        $this->withHeader('Referer', 'http://localhost')
            ->postJson('/api/login', ['email' => $user->email, 'password' => 'Sementara2026'])
            ->assertOk()
            ->assertJsonPath('must_change_password', true);
    });

    test('Admin HR tidak bisa me-reset password dirinya sendiri (TEST-029)', function () {
        $admin = User::factory()->adminHr()->create();

        $this->actingAs($admin)
            ->postJson("/api/users/{$admin->id}/reset-password", ['password' => 'Sementara2026', 'password_confirmation' => 'Sementara2026'])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'TIDAK_BOLEH_UBAH_DIRI_SENDIRI');

        expect(Hash::check('password', $admin->fresh()->password))->toBeTrue();
    });

    test('tercatat di audit tanpa menyimpan password (TEST-030)', function () {
        $admin = User::factory()->adminHr()->create();
        $user = User::factory()->create();

        $this->actingAs($admin)
            ->postJson("/api/users/{$user->id}/reset-password", ['password' => 'Sementara2026', 'password_confirmation' => 'Sementara2026']);

        $log = AuditLog::where('action', 'password_direset')->sole();
        expect($log->user_id)->toBe($admin->id)
            ->and($log->object_id)->toBe((string) $user->id)
            ->and($log->metadata)->toBeNull();
    });

    test('password sementara yang lemah ditolak 422', function () {
        $user = User::factory()->create();

        $this->actingAs(User::factory()->adminHr()->create())
            ->postJson("/api/users/{$user->id}/reset-password", ['password' => 'pendek', 'password_confirmation' => 'pendek'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['password']);
    });

    test('Pimpinan tidak bisa me-reset password ditolak 403', function () {
        $user = User::factory()->create();

        $this->actingAs(User::factory()->pimpinan()->create())
            ->postJson("/api/users/{$user->id}/reset-password", ['password' => 'Sementara2026', 'password_confirmation' => 'Sementara2026'])
            ->assertForbidden();
    });
});
