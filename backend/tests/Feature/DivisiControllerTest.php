<?php

use App\Models\AuditLog;
use App\Models\Divisi;
use App\Models\Entitas;
use App\Models\User;

const PESAN_TIDAK_BERWENANG = 'Anda tidak berwenang mengakses fitur ini.';

describe('daftar divisi', function () {
    test('Admin HR dan Pimpinan melihat semua divisi termasuk yang nonaktif', function (string $peran) {
        Divisi::factory()->create(['nama' => 'DIVISI B']);
        Divisi::factory()->nonaktif()->create(['nama' => 'DIVISI A']);

        $this->actingAs(User::factory()->{$peran}()->create())
            ->getJson('/api/divisi')
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonPath('0.nama', 'DIVISI A')
            ->assertJsonPath('0.is_active', false);
    })->with(['admin HR' => 'adminHr', 'pimpinan' => 'pimpinan']);

    test('PIC divisi ditolak 403 (TEST-014)', function () {
        $this->actingAs(User::factory()->create())
            ->getJson('/api/divisi')
            ->assertForbidden()
            ->assertJsonPath('message', PESAN_TIDAK_BERWENANG);
    });

    test('tamu ditolak 401', function () {
        $this->getJson('/api/divisi')->assertUnauthorized();
    });
});

describe('tambah divisi', function () {
    test('nama disimpan huruf besar dengan spasi berlebih dirapikan (TEST-010)', function () {
        $plnPusat = Entitas::factory()->plnPusat()->create();
        $admin = User::factory()->adminHr()->create();

        $this->actingAs($admin)
            ->postJson('/api/divisi', ['kode' => 'KOM', 'nama' => "  divisi   komunikasi\tbaru  "])
            ->assertCreated()
            ->assertJsonPath('nama', 'DIVISI KOMUNIKASI BARU')
            ->assertJsonPath('entitas_id', $plnPusat->id)
            ->assertJsonPath('is_active', true);

        $log = AuditLog::where('action', 'divisi_dibuat')->sole();
        expect($log->user_id)->toBe($admin->id)
            ->and($log->metadata)->toBe(['nama' => 'DIVISI KOMUNIKASI BARU']);
    });

    test('nama yang sudah ada dengan huruf berbeda ditolak 422 (TEST-011)', function () {
        $plnPusat = Entitas::factory()->plnPusat()->create();
        Divisi::factory()->for($plnPusat)->create(['nama' => 'DIVISI KEUANGAN']);

        $this->actingAs(User::factory()->adminHr()->create())
            ->postJson('/api/divisi', ['nama' => 'Divisi  Keuangan'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nama' => __('validation.unique', ['attribute' => 'nama'])]);

        expect(Divisi::count())->toBe(1);
    });

    test('kode yang sudah dipakai ditolak 422', function () {
        Entitas::factory()->plnPusat()->create();
        Divisi::factory()->create(['kode' => 'KEU']);

        $this->actingAs(User::factory()->adminHr()->create())
            ->postJson('/api/divisi', ['kode' => 'KEU', 'nama' => 'DIVISI LAIN'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['kode' => __('validation.unique', ['attribute' => 'kode'])]);
    });

    test('nama kosong ditolak 422', function () {
        Entitas::factory()->plnPusat()->create();

        $this->actingAs(User::factory()->adminHr()->create())
            ->postJson('/api/divisi', ['nama' => '   '])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nama' => __('validation.required', ['attribute' => 'nama'])]);
    });

    test('Pimpinan ditolak 403 dan tidak ada divisi dibuat (TEST-013)', function () {
        Entitas::factory()->plnPusat()->create();

        $this->actingAs(User::factory()->pimpinan()->create())
            ->postJson('/api/divisi', ['nama' => 'DIVISI BARU'])
            ->assertForbidden();

        expect(Divisi::count())->toBe(0);
    });
});

describe('ubah divisi', function () {
    test('perubahan nama tercatat di riwayat dan audit (TEST-012)', function () {
        $divisi = Divisi::factory()->create(['kode' => 'LAMA', 'nama' => 'DIVISI LAMA']);
        $admin = User::factory()->adminHr()->create();

        $this->actingAs($admin)
            ->putJson("/api/divisi/{$divisi->id}", ['kode' => 'LAMA', 'nama' => 'divisi baru'])
            ->assertOk()
            ->assertJsonPath('nama', 'DIVISI BARU');

        $this->assertDatabaseHas('divisi_riwayat', [
            'divisi_id' => $divisi->id,
            'nama_lama' => 'DIVISI LAMA',
            'nama_baru' => 'DIVISI BARU',
            'diubah_oleh' => $admin->id,
        ]);

        $log = AuditLog::where('action', 'divisi_diubah')->sole();
        expect($log->metadata)->toBe([
            'sebelum' => ['kode' => 'LAMA', 'nama' => 'DIVISI LAMA'],
            'sesudah' => ['kode' => 'LAMA', 'nama' => 'DIVISI BARU'],
        ]);
    });

    test('perubahan kode saja tidak menambah riwayat nama', function () {
        $divisi = Divisi::factory()->create(['kode' => 'LAMA', 'nama' => 'DIVISI TETAP']);

        $this->actingAs(User::factory()->adminHr()->create())
            ->putJson("/api/divisi/{$divisi->id}", ['kode' => 'BARU', 'nama' => 'DIVISI TETAP'])
            ->assertOk()
            ->assertJsonPath('kode', 'BARU');

        $this->assertDatabaseCount('divisi_riwayat', 0);
    });
});

describe('status divisi', function () {
    test('Admin HR menonaktifkan divisi dan aksinya tercatat', function () {
        $divisi = Divisi::factory()->create();

        $this->actingAs(User::factory()->adminHr()->create())
            ->patchJson("/api/divisi/{$divisi->id}/status", ['is_active' => false])
            ->assertOk()
            ->assertJsonPath('is_active', false);

        expect($divisi->fresh()->is_active)->toBeFalse();
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'divisi_dinonaktifkan',
            'object_type' => 'Divisi',
            'object_id' => $divisi->id,
        ]);
    });
});

describe('hapus divisi', function () {
    test('tidak ada endpoint hapus sehingga DELETE ditolak 405 dan data tetap ada (TEST-015)', function () {
        $divisi = Divisi::factory()->create();

        $this->actingAs(User::factory()->adminHr()->create())
            ->deleteJson("/api/divisi/{$divisi->id}")
            ->assertMethodNotAllowed();

        expect(Divisi::find($divisi->id))->not->toBeNull();
    });
});

describe('riwayat divisi', function () {
    test('riwayat menampilkan perubahan nama terbaru lebih dulu beserta pengubahnya (TEST-016)', function () {
        $divisi = Divisi::factory()->create(['nama' => 'DIVISI SATU']);
        $admin = User::factory()->adminHr()->create(['name' => 'Admin Uji']);
        $this->actingAs($admin);

        $this->putJson("/api/divisi/{$divisi->id}", ['nama' => 'DIVISI DUA'])->assertOk();
        $this->travel(1)->minutes();
        $this->putJson("/api/divisi/{$divisi->id}", ['nama' => 'DIVISI TIGA'])->assertOk();

        $this->actingAs(User::factory()->pimpinan()->create())
            ->getJson("/api/divisi/{$divisi->id}/riwayat")
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonPath('0.nama_lama', 'DIVISI DUA')
            ->assertJsonPath('0.nama_baru', 'DIVISI TIGA')
            ->assertJsonPath('1.nama_lama', 'DIVISI SATU')
            ->assertJsonPath('0.pengubah.name', 'Admin Uji');
    });
});
