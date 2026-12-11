<?php

use App\Models\AuditLog;
use App\Models\Lembar;
use App\Models\LembarAlias;
use App\Models\MasterKolom;
use App\Models\User;

beforeEach(function () {
    $this->actingAs(User::factory()->adminHr()->create());
    $this->diklat = tap(new Lembar(['nama' => 'Riwayat Diklat', 'urutan' => 2]), function (Lembar $l) {
        $l->kode = 'riwayat_diklat';
        $l->save();
        LembarAlias::create(['lembar_id' => $l->id, 'nama' => 'Riwayat Diklat', 'sumber' => 'unggahan']);
    });
});

test('daftar jenis data: data pokok dulu, dengan alias & jumlah kolom', function () {
    MasterKolom::factory()->create(['kode' => 'riwayat_diklat__nip', 'nama' => 'NIP']);
    MasterKolom::whereKey(MasterKolom::max('id'))->update(['lembar_id' => $this->diklat->id, 'klasifikasi_ditinjau' => false]);

    $this->getJson('/api/lembar')
        ->assertOk()
        ->assertJsonPath('data.*.kode', ['data_pegawai', 'riwayat_diklat'])
        ->assertJsonPath('data.0.is_utama', true)
        ->assertJsonPath('data.1.jumlah_kolom', 1)
        ->assertJsonPath('data.1.kolom_perlu_ditinjau', 1)
        ->assertJsonPath('data.1.alias.0.nama', 'Riwayat Diklat');
});

test('ganti nama menyimpan nama lama sebagai alias; nama milik jenis data lain ditolak', function () {
    $this->putJson("/api/lembar/{$this->diklat->id}", ['nama' => 'Diklat Pegawai'])
        ->assertOk()
        ->assertJsonPath('alias.*.nama', ['Riwayat Diklat', 'Diklat Pegawai']);

    expect(Lembar::dariNamaSheet('riwayat diklat')?->id)->toBe($this->diklat->id)
        ->and(AuditLog::where('action', 'lembar_diubah')->exists())->toBeTrue();

    $this->putJson("/api/lembar/{$this->diklat->id}", ['nama' => 'Sheet1'])
        ->assertUnprocessable()->assertJsonPath('code', 'NAMA_LEMBAR_DIPAKAI');
});

test('data pokok tidak dapat dinonaktifkan; jenis data lain bisa', function () {
    $this->patchJson('/api/lembar/'.Lembar::utamaId().'/status', ['is_active' => false])
        ->assertUnprocessable()->assertJsonPath('code', 'LEMBAR_UTAMA_WAJIB_AKTIF');

    $this->patchJson("/api/lembar/{$this->diklat->id}/status", ['is_active' => false])
        ->assertOk()->assertJsonPath('is_active', false);
});

test('kolom NIP jenis data harus kolom aktif milik jenis data itu', function () {
    $nipDiklat = MasterKolom::factory()->create(['kode' => 'riwayat_diklat__nip', 'nama' => 'NIP']);
    $nipDiklat->forceFill(['lembar_id' => $this->diklat->id])->save();
    $kolomPokok = MasterKolom::factory()->create(['kode' => 'nama_lengkap', 'nama' => 'Nama Lengkap']);

    $this->patchJson("/api/lembar/{$this->diklat->id}/kunci", ['master_kolom_id' => $kolomPokok->id])
        ->assertUnprocessable()->assertJsonValidationErrors('master_kolom_id');

    $this->patchJson("/api/lembar/{$this->diklat->id}/kunci", ['master_kolom_id' => $nipDiklat->id])
        ->assertOk()->assertJsonPath('kolom_kunci.kode', 'riwayat_diklat__nip');
});

test('alias: tambah, tolak nama yang sudah dikenal, dan nama resmi tidak bisa dihapus', function () {
    $id = $this->postJson("/api/lembar/{$this->diklat->id}/alias", ['nama' => 'Diklat'])->assertCreated()->json('id');
    $this->postJson("/api/lembar/{$this->diklat->id}/alias", ['nama' => ' DIKLAT '])->assertUnprocessable();

    $this->deleteJson("/api/lembar/{$this->diklat->id}/alias/{$id}")->assertNoContent();
    $resmi = LembarAlias::where('lembar_id', $this->diklat->id)->sole();
    $this->deleteJson("/api/lembar/{$this->diklat->id}/alias/{$resmi->id}")
        ->assertUnprocessable()->assertJsonPath('code', 'ALIAS_NAMA_RESMI');
});

test('hanya Admin HR', function () {
    $this->actingAs(User::factory()->pimpinan()->create());
    $this->getJson('/api/lembar')->assertForbidden();
});
