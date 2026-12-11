<?php

use App\Models\AuditLog;
use App\Models\User;
use Tests\Support\DataV2;

beforeEach(function () {
    $this->kolom = DataV2::kolom();
    $this->actingAs(User::factory()->adminHr()->create());
});

test('pratinjau dampak ubah paket: kolom ditambah/dihapus, samaran dibuka, jumlah baris sebelum/sesudah (FR-162)', function () {
    $s = DataV2::distribusi(['nip', 'nik'], ['nik']);

    $this->postJson("/api/pemberian-akses/{$s['pemberian']->id}/kolom/pratinjau", [
        'kolom_ids' => [$this->kolom['nip']->id, $this->kolom['nik']->id, $this->kolom['nama_lengkap']->id],
        'samarkan_ids' => [],
        'filter_baris' => DataV2::filter([DataV2::syarat('jenjang', 'FUNGSIONAL')]),
    ])->assertOk()
        ->assertJsonPath('kolom_ditambah', [['kode' => 'nama_lengkap', 'nama' => 'Nama Lengkap', 'klasifikasi' => 'pribadi']])
        ->assertJsonPath('kolom_dihapus', [])
        ->assertJsonPath('samaran_dibuka.0.kode', 'nik')
        ->assertJsonPath('filter_berubah', true)
        ->assertJsonPath('jumlah_baris', ['sebelum' => 10, 'sesudah' => 5])
        ->assertJsonPath('distribusi_aktif', 1)
        ->assertJsonPath('jumlah_pic', 1);

    // Pratinjau tidak mengubah apa pun
    expect($s['pemberian']->fresh()->filter_baris)->toBeNull();
});

test('ubah paket menyimpan samaran & filter, dan tercatat di audit', function () {
    $s = DataV2::distribusi(['nip', 'nik']);
    $filter = DataV2::filter([DataV2::syarat('jenjang', 'FUNGSIONAL')]);

    $this->putJson("/api/pemberian-akses/{$s['pemberian']->id}/kolom", [
        'kolom_ids' => [$this->kolom['nip']->id, $this->kolom['nik']->id],
        'samarkan_ids' => [$this->kolom['nik']->id],
        'filter_baris' => $filter,
    ])->assertOk()->assertJsonPath('filter_baris.atau.0.dan.0.nilai', ['FUNGSIONAL']);

    $this->getJson("/api/pemberian-akses/{$s['pemberian']->id}/kolom")->assertJsonPath('1.samarkan', true);
    $log = AuditLog::where('action', 'paket_kolom_diubah')->sole();
    expect($log->metadata['kolom_disamarkan'])->toBe(['nik'])->and($log->metadata['filter_baris'])->not->toBeNull();

    // Tanpa field filter_baris = filter tidak berubah
    $this->putJson("/api/pemberian-akses/{$s['pemberian']->id}/kolom", ['kolom_ids' => [$this->kolom['nip']->id]])->assertOk();
    expect($s['pemberian']->fresh()->filter_baris)->not->toBeNull();
});

test('editor filter: nilai unik kolom & pratinjau jumlah baris; kolom tidak dapat difilter ditolak', function () {
    DataV2::dataset();

    $this->getJson("/api/kolom/{$this->kolom['jenjang']->id}/nilai")->assertOk()
        ->assertJsonPath('nilai', ['FUNGSIONAL', 'MANAJEMEN ATAS', 'MANAJEMEN MENENGAH']);
    $this->getJson("/api/kolom/{$this->kolom['nik']->id}/nilai")->assertUnprocessable();
    $this->postJson('/api/pemberian-akses/pratinjau-filter', ['filter_baris' => DataV2::filter([DataV2::syarat('unit', 'pengadaan', 'mengandung')])])
        ->assertOk()->assertJsonPath('jumlah_baris', 5)->assertJsonPath('total_baris', 10);
});

test('Admin menandai kolom dapat difilter lewat Master Kolom', function () {
    $this->putJson("/api/kolom/{$this->kolom['nama_lengkap']->id}", ['nama' => 'Nama Lengkap', 'dapat_difilter' => true])
        ->assertOk()->assertJsonPath('dapat_difilter', true);
});

test('ringkasan rekap memuat anomali 30 hari & permintaan menunggu', function () {
    $this->getJson('/api/rekap/ringkasan')->assertOk()->assertJsonPath('anomali_30_hari', 0)->assertJsonPath('permintaan_menunggu', 0);
});
