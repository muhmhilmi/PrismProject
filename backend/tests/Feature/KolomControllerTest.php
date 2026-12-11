<?php

use App\Models\AuditLog;
use App\Models\MasterKolom;
use App\Models\MasterKolomAlias;
use App\Models\User;

// Kolom beserta alias nama resminya, seperti hasil seeder/API
function buatKolom(string $nama, array $atribut = []): MasterKolom
{
    $kolom = MasterKolom::factory()->create(['nama' => $nama, 'kode' => MasterKolom::kodeUnikDari($nama), ...$atribut]);
    MasterKolomAlias::create(['master_kolom_id' => $kolom->id, 'nama' => $nama, 'sumber' => 'seed']);

    return $kolom;
}

function sebagaiAdmin(): User
{
    $admin = User::factory()->adminHr()->create();
    test()->actingAs($admin);

    return $admin;
}

test('selain Admin HR ditolak 403', function (Closure $buatUser) {
    $this->actingAs($buatUser())->getJson('/api/kolom')->assertForbidden();
})->with([
    'pimpinan' => fn () => User::factory()->pimpinan()->create(),
    'PIC divisi' => fn () => User::factory()->create(),
]);

describe('daftar kolom', function () {
    test('urut sesuai posisi di file dan memuat alias', function () {
        sebagaiAdmin();
        buatKolom('Nama Lengkap', ['urutan' => 3]);
        $nip = buatKolom('NIP', ['urutan' => 2]);
        MasterKolomAlias::create(['master_kolom_id' => $nip->id, 'nama' => 'Nomor Induk', 'sumber' => 'manual']);

        $this->getJson('/api/kolom')
            ->assertOk()
            ->assertJsonPath('0.nama', 'NIP')
            ->assertJsonPath('0.alias.1.nama', 'Nomor Induk')
            ->assertJsonPath('1.nama', 'Nama Lengkap');
    });

    test('pencarian juga menemukan kolom lewat nama aliasnya, dan bisa difilter', function () {
        sebagaiAdmin();
        $lahir = buatKolom('Birth date', ['klasifikasi' => 'pribadi']);
        MasterKolomAlias::create(['master_kolom_id' => $lahir->id, 'nama' => 'Tgl Lahir', 'sumber' => 'manual']);
        buatKolom('No KTP', ['klasifikasi' => 'sensitif', 'klasifikasi_ditinjau' => false]);

        $this->getJson('/api/kolom?q=tgl lahir')->assertJsonCount(1)->assertJsonPath('0.nama', 'Birth date');
        $this->getJson('/api/kolom?klasifikasi=sensitif')->assertJsonCount(1)->assertJsonPath('0.nama', 'No KTP');
        $this->getJson('/api/kolom?perlu_ditinjau=1')->assertJsonCount(1)->assertJsonPath('0.nama', 'No KTP');
    });
});

describe('tambah kolom', function () {
    test('kode dibuat otomatis, nama resmi menjadi alias, dan tercatat', function () {
        $admin = sebagaiAdmin();
        buatKolom('NIP', ['urutan' => 7]);

        $this->postJson('/api/kolom', ['nama' => 'Nomor BPJS', 'klasifikasi' => 'sensitif', 'tipe_data' => 'teks'])
            ->assertCreated()
            ->assertJsonPath('kode', 'nomor_bpjs')
            ->assertJsonPath('urutan', 8)
            ->assertJsonPath('alias.0.nama', 'Nomor BPJS');

        $log = AuditLog::where('action', 'kolom_dibuat')->sole();
        expect($log->user_id)->toBe($admin->id)
            ->and($log->metadata['kode'])->toBe('nomor_bpjs');
    });

    test('tanpa klasifikasi tersimpan sebagai sensitif (TEST-038, BR-023)', function () {
        sebagaiAdmin();

        $this->postJson('/api/kolom', ['nama' => 'Kolom Misterius'])
            ->assertCreated()
            ->assertJsonPath('klasifikasi', 'sensitif')
            ->assertJsonPath('tipe_data', 'teks');
    });

    test('nama yang sama dengan nama/alias kolom lain setelah dinormalisasi ditolak 422 (TEST-036)', function () {
        sebagaiAdmin();
        buatKolom('E-mail');

        $this->postJson('/api/kolom', ['nama' => '  e-MAIL '])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nama' => 'Nama sudah digunakan.']);
    });
});

describe('ubah kolom', function () {
    test('ganti nama menyimpan nama lama sebagai alias sehingga header lama tetap dikenali (TEST-035, BR-022)', function () {
        sebagaiAdmin();
        $kolom = buatKolom('Birth date', ['klasifikasi' => 'pribadi']);

        $this->putJson("/api/kolom/{$kolom->id}", ['nama' => 'Tanggal Lahir'])
            ->assertOk()
            ->assertJsonPath('nama', 'Tanggal Lahir')
            ->assertJsonPath('klasifikasi', 'pribadi');

        expect(MasterKolomAlias::where('nama_normal', 'birth date')->value('master_kolom_id'))->toBe($kolom->id)
            ->and(MasterKolomAlias::where('nama_normal', 'tanggal lahir')->value('master_kolom_id'))->toBe($kolom->id)
            ->and(MasterKolomAlias::where('nama', 'Birth date')->value('sumber'))->toBe('seed');

        $log = AuditLog::where('action', 'kolom_diubah')->sole();
        expect($log->metadata['sebelum']['nama'])->toBe('Birth date')
            ->and($log->metadata['sesudah']['nama'])->toBe('Tanggal Lahir');
    });

    test('nama lama yang kini menjadi alias tercatat bersumber rename', function () {
        sebagaiAdmin();
        $kolom = MasterKolom::factory()->create(['nama' => 'Nama Tanpa Alias']);

        $this->putJson("/api/kolom/{$kolom->id}", ['nama' => 'Nama Baru'])->assertOk();

        expect(MasterKolomAlias::where('nama', 'Nama Tanpa Alias')->value('sumber'))->toBe('rename');
    });

    test('boleh kembali memakai nama lama yang sudah menjadi aliasnya sendiri', function () {
        sebagaiAdmin();
        $kolom = buatKolom('Birth date');
        $this->putJson("/api/kolom/{$kolom->id}", ['nama' => 'Tanggal Lahir'])->assertOk();

        $this->putJson("/api/kolom/{$kolom->id}", ['nama' => 'Birth date'])->assertOk();

        expect(MasterKolomAlias::where('master_kolom_id', $kolom->id)->count())->toBe(2);
    });

    test('kode tidak pernah berubah walau dikirim (TEST-037, BR-020)', function () {
        sebagaiAdmin();
        $kolom = buatKolom('Birth date');

        $this->putJson("/api/kolom/{$kolom->id}", ['nama' => 'Tanggal Lahir', 'kode' => 'kode_baru', 'is_kunci' => true])
            ->assertOk()
            ->assertJsonPath('kode', 'birth_date')
            ->assertJsonPath('is_kunci', false);
    });

    test('menetapkan klasifikasi menandai kolom sudah ditinjau', function () {
        sebagaiAdmin();
        $kolom = buatKolom('Kolom Dari Unggahan', ['klasifikasi' => 'sensitif', 'klasifikasi_ditinjau' => false]);

        $this->putJson("/api/kolom/{$kolom->id}", ['nama' => 'Kolom Dari Unggahan', 'klasifikasi' => 'umum'])
            ->assertOk()
            ->assertJsonPath('klasifikasi', 'umum')
            ->assertJsonPath('klasifikasi_ditinjau', true);
    });
});

describe('status kolom', function () {
    test('kolom bisa dinonaktifkan dan tercatat; mengirim status yang sama tidak dicatat ulang', function () {
        sebagaiAdmin();
        $kolom = buatKolom('Agama');

        $this->patchJson("/api/kolom/{$kolom->id}/status", ['is_active' => false])->assertOk()->assertJsonPath('is_active', false);
        $this->patchJson("/api/kolom/{$kolom->id}/status", ['is_active' => false])->assertOk();

        expect(AuditLog::where('action', 'kolom_dinonaktifkan')->count())->toBe(1);
    });

    test('kolom kunci NIP tidak bisa dinonaktifkan', function () {
        sebagaiAdmin();
        $nip = buatKolom('NIP', ['is_kunci' => true]);

        $this->patchJson("/api/kolom/{$nip->id}/status", ['is_active' => false])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'KOLOM_KUNCI_WAJIB_AKTIF');

        expect($nip->fresh()->is_active)->toBeTrue();
    });
});

describe('alias kolom', function () {
    test('alias baru dikenali walau beda spasi/kapital dan tercatat (FR-021)', function () {
        sebagaiAdmin();
        $kolom = buatKolom('Birth date');

        $this->postJson("/api/kolom/{$kolom->id}/alias", ['nama' => 'Tgl Lahir'])
            ->assertCreated()
            ->assertJsonPath('sumber', 'manual');

        expect(MasterKolomAlias::where('nama_normal', 'tgl lahir')->value('master_kolom_id'))->toBe($kolom->id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'kolom_alias_ditambah', 'object_id' => (string) $kolom->id]);
    });

    test('alias yang sudah dipakai kolom lain ditolak 422 (TEST-040)', function () {
        sebagaiAdmin();
        buatKolom('E-mail');
        $kolom = buatKolom('Alamat Surel');

        $this->postJson("/api/kolom/{$kolom->id}/alias", ['nama' => 'E-MAIL'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nama']);
    });

    test('alias bisa dihapus dan tercatat', function () {
        sebagaiAdmin();
        $kolom = buatKolom('Birth date');
        $alias = MasterKolomAlias::create(['master_kolom_id' => $kolom->id, 'nama' => 'Tgl Lahir']);

        $this->deleteJson("/api/kolom/{$kolom->id}/alias/{$alias->id}")->assertNoContent();

        $this->assertDatabaseMissing('master_kolom_alias', ['id' => $alias->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'kolom_alias_dihapus', 'object_id' => (string) $kolom->id]);
    });

    test('alias nama resmi tidak bisa dihapus', function () {
        sebagaiAdmin();
        $kolom = buatKolom('Birth date');
        $aliasResmi = $kolom->alias()->first();

        $this->deleteJson("/api/kolom/{$kolom->id}/alias/{$aliasResmi->id}")
            ->assertUnprocessable()
            ->assertJsonPath('code', 'ALIAS_NAMA_RESMI');
    });

    test('alias milik kolom lain tidak bisa dihapus lewat kolom ini (404)', function () {
        sebagaiAdmin();
        $kolomA = buatKolom('Birth date');
        $kolomB = buatKolom('Agama');
        $aliasB = MasterKolomAlias::create(['master_kolom_id' => $kolomB->id, 'nama' => 'Religion']);

        $this->deleteJson("/api/kolom/{$kolomA->id}/alias/{$aliasB->id}")->assertNotFound();

        $this->assertDatabaseHas('master_kolom_alias', ['id' => $aliasB->id]);
    });
});

test('kategori: default Lainnya, bisa dipilih saat tambah dan ubah, nilai asing ditolak', function () {
    $this->actingAs(User::factory()->adminHr()->create());

    $id = $this->postJson('/api/kolom', ['nama' => 'Nomor BPJS'])->assertCreated()->assertJsonPath('kategori', 'lainnya')->json('id');

    $this->putJson("/api/kolom/{$id}", ['nama' => 'Nomor BPJS', 'kategori' => 'payroll'])->assertOk()->assertJsonPath('kategori', 'payroll');
    $this->putJson("/api/kolom/{$id}", ['nama' => 'Nomor BPJS'])->assertOk()->assertJsonPath('kategori', 'payroll');
    $this->postJson('/api/kolom', ['nama' => 'Kolom Lain', 'kategori' => 'bebas'])->assertUnprocessable()->assertJsonValidationErrors('kategori');
});
