<?php

use App\Models\AuditLog;
use App\Models\Distribusi;
use App\Models\Divisi;
use App\Models\KamusSinonim;
use App\Models\Notifikasi;
use App\Models\PemberianAkses;
use App\Models\PermintaanData;
use App\Models\User;
use Database\Seeders\KamusSinonimSeeder;
use Tests\Support\DataV2;

beforeEach(function () {
    $this->kolom = DataV2::kolom();
    // Kamus awal (mis. "manager" → "manajer"), seperti hasil db:seed
    $this->seed(KamusSinonimSeeder::class);
    $this->dataset = DataV2::dataset();
    $this->admin = User::factory()->adminHr()->create();
    $this->divisi = Divisi::factory()->create(['nama' => 'DIVISI KEPATUHAN']);
    $this->pic = User::factory()->create(['divisi_id' => $this->divisi->id]);
});

function ajukanLhkpn(array $data = [])
{
    return test()->actingAs(test()->pic)->postJson('/api/permintaan', [
        'jenis' => 'akses_baru',
        'kebutuhan' => 'Data LHKPN',
        // v4: PIC menulis dengan kata-kata sendiri, tanpa melihat daftar kolom
        'kriteria' => ['manager atas', 'fungsional pengadaan'],
        'data_diminta' => ['nama lengkap', 'no ktp'],
        'mode' => 'sekali',
        'tujuan' => 'Pelaporan wajib LHKPN tahunan ke KPK oleh Divisi Kepatuhan',
        ...$data,
    ]);
}

test('PIC mengajukan dengan kata-kata sendiri; Admin diberi tahu; isi tercatat di audit (FR-120, v4)', function () {
    $id = ajukanLhkpn()->assertCreated()
        ->assertJsonPath('status', 'menunggu')
        ->assertJsonPath('data_diminta', ['nama lengkap', 'no ktp'])
        ->assertJsonMissingPath('saran')
        ->json('id');

    $permintaan = PermintaanData::find($id);
    $audit = AuditLog::where('action', 'permintaan_diajukan')->where('object_id', $id)->sole()->metadata;
    expect($permintaan->nomor)->toBeInt()
        ->and(Notifikasi::where('jenis', 'permintaan_baru')->where('user_id', $this->admin->id)->exists())->toBeTrue()
        ->and($audit['kriteria'])->toBe(['manager atas', 'fungsional pengadaan'])
        ->and($audit['data_diminta'])->toBe(['nama lengkap', 'no ktp']);
});

test('PIC tidak melihat saran, rancangan, maupun nama kolom (struktur data rahasia, v4)', function () {
    $id = ajukanLhkpn()->json('id');

    $this->actingAs($this->pic)->getJson("/api/permintaan/{$id}")
        ->assertOk()
        ->assertJsonMissingPath('saran')
        ->assertJsonMissingPath('rancangan')
        ->assertJsonMissingPath('kolom_nama');
    // Kode kolom dari PIC tidak diterima, agar daftar kolom tidak bisa ditebak lewat pesan validasi
    ajukanLhkpn(['kolom_diminta' => ['kolom_yang_tidak_ada']])->assertCreated();
    expect(PermintaanData::latest('nomor')->first()->kolom_diminta)->toBeNull();
});

test('Admin melihat saran pencocokan: kolom dari tulisan PIC, syarat dari nilai data, rancangan terisi', function () {
    $id = ajukanLhkpn()->json('id');

    $json = $this->actingAs($this->admin)->getJson("/api/permintaan/{$id}")
        ->assertOk()
        ->assertJsonPath('saran.kolom.0.teks', 'nama lengkap')
        ->assertJsonPath('saran.kolom.0.kandidat.0.kode', 'nama_lengkap')
        ->assertJsonPath('saran.kolom.1.kandidat.0.kode', 'nik')
        // "manager atas" ~ "MANAJEMEN ATAS"
        ->assertJsonPath('saran.syarat.0.syarat', [['kolom' => 'jenjang', 'operator' => 'sama', 'nilai' => ['MANAJEMEN ATAS'], 'skor' => 90]])
        // Per kata: jenjang FUNGSIONAL DAN unit mengandung PENGADAAN
        ->assertJsonPath('saran.syarat.1.syarat.0', ['kolom' => 'jenjang', 'operator' => 'sama', 'nilai' => ['FUNGSIONAL'], 'skor' => 100])
        ->assertJsonPath('saran.syarat.1.syarat.1', ['kolom' => 'unit', 'operator' => 'mengandung', 'nilai' => ['PENGADAAN'], 'skor' => 100])
        ->assertJsonPath('rancangan.kolom', ['nip', 'nama_lengkap', 'nik'])
        ->assertJsonPath('rancangan.filter_baris.atau.0.label', 'manager atas')
        // 2 manajemen atas + 3 fungsional di unit PENGADAAN
        ->assertJsonPath('jumlah_baris_rancangan', 5)
        ->json();

    expect($json['kolom_nama']['nik'])->toBe('Nomor KTP');
});

test('pencocokan tahan salah ketik; kata yang tidak ada di data dilaporkan', function () {
    $id = ajukanLhkpn(['kriteria' => ['fungsinal pengadan', 'ahli k3'], 'data_diminta' => ['nma lengkp']])->json('id');

    $this->actingAs($this->admin)->getJson("/api/permintaan/{$id}")
        ->assertOk()
        ->assertJsonPath('saran.kolom.0.kandidat.0.kode', 'nama_lengkap')
        ->assertJsonPath('saran.syarat.0.syarat.*.nilai', [['FUNGSIONAL'], ['PENGADAAN']])
        ->assertJsonPath('saran.syarat.1.syarat', [])
        ->assertJsonPath('saran.syarat.1.tak_terpetakan', ['ahli', 'k3'])
        ->assertJsonPath('rancangan.filter_baris.atau.*.label', ['fungsinal pengadan']);
});

test('kamus Admin: istilah nilai ("pejabat") & istilah kolom ("ktp") dipakai pencocokan', function () {
    KamusSinonim::create(['frasa' => 'Pejabat', 'frasa_normal' => 'pejabat', 'master_kolom_id' => $this->kolom['jenjang']->id, 'nilai' => 'MANAJEMEN ATAS', 'sumber' => 'manual']);
    KamusSinonim::create(['frasa' => 'KTP', 'frasa_normal' => 'ktp', 'master_kolom_id' => $this->kolom['nik']->id, 'sumber' => 'manual']);
    $id = ajukanLhkpn(['kriteria' => ['pejabat'], 'data_diminta' => ['ktp']])->json('id');

    $this->actingAs($this->admin)->getJson("/api/permintaan/{$id}")
        ->assertOk()
        ->assertJsonPath('saran.kolom.0.kandidat.0.kode', 'nik')
        ->assertJsonPath('saran.syarat.0.syarat.0.nilai', ['MANAJEMEN ATAS'])
        ->assertJsonPath('jumlah_baris_rancangan', 2);
});

test('setujui: akses sekali dengan filter & samaran; distribusi dibuat (FR-123, FR-124)', function () {
    $permintaan = PermintaanData::find(ajukanLhkpn()->json('id'));

    // Admin mengoreksi: syarat 1 diganti jenjang MANAJEMEN MENENGAH; syarat 2 diterima apa adanya
    $filter = ['atau' => [
        ['label' => 'manager atas', 'dan' => [DataV2::syarat('jenjang', 'MANAJEMEN MENENGAH')]],
        ['label' => 'fungsional pengadaan', 'dan' => [DataV2::syarat('jenjang', 'FUNGSIONAL'), DataV2::syarat('unit', 'PENGADAAN', 'mengandung')]],
    ]];
    $this->actingAs($this->admin)->postJson("/api/permintaan/{$permintaan->id}/setujui", [
        'kolom_ids' => [$this->kolom['nip']->id, $this->kolom['nik']->id],
        'samarkan_ids' => [$this->kolom['nik']->id],
        'filter_baris' => $filter,
        'mode' => 'sekali',
    ])->assertOk()->assertJsonPath('status', 'disetujui');

    $akses = PemberianAkses::where('permintaan_data_id', $permintaan->id)->sole();
    expect($akses->mode)->toBe('sekali')
        ->and($akses->dataset_id)->toBe($this->dataset->id)
        ->and($akses->filter_baris['atau'][0]['dan'][0]['nilai'])->toBe(['MANAJEMEN MENENGAH'])
        ->and($akses->paketKolom->kolom()->wherePivot('samarkan', true)->pluck('kode')->all())->toBe(['nik'])
        ->and(Distribusi::where('pemberian_akses_id', $akses->id)->count())->toBe(1);

    expect(Notifikasi::where('user_id', $this->pic->id)->pluck('jenis')->sort()->values()->all())->toBe(['dataset_tersedia', 'permintaan_disetujui']);
});

test('tolak wajib alasan; keputusan final; PIC diberi tahu', function () {
    $id = ajukanLhkpn()->json('id');

    $this->actingAs($this->admin)->postJson("/api/permintaan/{$id}/tolak", ['alasan' => 'pendek'])->assertJsonValidationErrors('alasan');
    $this->postJson("/api/permintaan/{$id}/tolak", ['alasan' => 'Data LHKPN dikelola langsung oleh Divisi Kepatuhan Pusat'])->assertOk()->assertJsonPath('status', 'ditolak');
    $this->postJson("/api/permintaan/{$id}/setujui", ['kolom_ids' => [$this->kolom['nip']->id], 'mode' => 'sekali'])->assertConflict()->assertJsonPath('code', 'STATUS_TIDAK_SESUAI');

    expect(Notifikasi::where('user_id', $this->pic->id)->where('jenis', 'permintaan_ditolak')->exists())->toBeTrue();
});

test('PIC hanya melihat & membatalkan permintaan divisinya sendiri (BR-122)', function () {
    $id = ajukanLhkpn()->json('id');
    $lain = User::factory()->create(['divisi_id' => Divisi::factory()->create()->id]);

    $this->actingAs($lain)->getJson("/api/permintaan/{$id}")->assertForbidden();
    $this->actingAs($lain)->getJson('/api/permintaan')->assertOk()->assertJsonCount(0, 'data');
    $this->actingAs($lain)->postJson("/api/permintaan/{$id}/batalkan")->assertForbidden();

    $this->actingAs($this->pic)->postJson("/api/permintaan/{$id}/batalkan")->assertOk()->assertJsonPath('status', 'dibatalkan');
});

test('validasi: akses baru tanpa kriteria & data yang dibutuhkan, atau tujuan asal-asalan, ditolak', function () {
    $this->actingAs($this->pic)->postJson('/api/permintaan', ['jenis' => 'akses_baru', 'kebutuhan' => 'Data', 'kriteria' => ['  '], 'tujuan' => 'x'])
        ->assertJsonValidationErrors(['data_diminta', 'tujuan']);
});

test('perpanjangan: akses sekali baru untuk dataset yang sama dengan paket & filter asal', function () {
    $s = DataV2::distribusi(['nip', 'nik'], ['nik'], DataV2::filter([DataV2::syarat('jenjang', 'FUNGSIONAL')]), $this->dataset);
    $s['distribusi']->update(['status' => 'kedaluwarsa', 'berlaku_sampai' => now()->subHour(), 'tersedia_pada' => now()->subDays(8)]);

    $id = $this->actingAs($s['pic'])->postJson('/api/permintaan', [
        'jenis' => 'perpanjangan', 'distribusi_id' => $s['distribusi']->id,
        'tujuan' => 'Data belum sempat diunduh karena tim sedang dinas luar kota',
    ])->assertCreated()->json('id');

    $this->actingAs($this->admin)->postJson("/api/permintaan/{$id}/setujui")->assertOk();

    $baru = PemberianAkses::where('permintaan_data_id', $id)->sole();
    expect($baru->mode)->toBe('sekali')
        ->and($baru->filter_baris)->toEqual($s['pemberian']->filter_baris)
        ->and($baru->paketKolom->kolom()->wherePivot('samarkan', true)->pluck('kode')->all())->toBe(['nik'])
        ->and(Distribusi::aktifEfektif()->where('pemberian_akses_id', $baru->id)->exists())->toBeTrue();
});

test('pencabutan atas permintaan PIC mencabut akses divisinya', function () {
    $s = DataV2::distribusi(dataset: $this->dataset);
    $id = $this->actingAs($s['pic'])->postJson('/api/permintaan', [
        'jenis' => 'pencabutan', 'pemberian_akses_id' => $s['pemberian']->id,
        'tujuan' => 'Divisi tidak lagi membutuhkan data ini setelah reorganisasi',
    ])->assertCreated()->json('id');

    $this->actingAs($this->admin)->postJson("/api/permintaan/{$id}/setujui")->assertOk();
    expect($s['pemberian']->fresh()->status)->toBe('dicabut');
});

test('perubahan cakupan untuk akses divisi lain ditolak', function () {
    $s = DataV2::distribusi(dataset: $this->dataset);

    $this->actingAs($this->pic)->postJson('/api/permintaan', [
        'jenis' => 'perubahan_cakupan', 'pemberian_akses_id' => $s['pemberian']->id,
        'tujuan' => 'Butuh kolom tambahan untuk analisis risiko kepatuhan',
    ])->assertForbidden();
});

test('kamus: istilah nilai hanya untuk kolom dapat difilter; istilah kolom untuk kolom aktif mana pun (v4)', function () {
    $this->actingAs($this->admin)->postJson('/api/kamus', ['frasa' => 'Pejabat Inti!', 'master_kolom_id' => $this->kolom['jenjang']->id, 'nilai' => 'MANAJEMEN ATAS'])
        ->assertCreated()->assertJsonPath('frasa_normal', 'pejabat inti');
    $this->postJson('/api/kamus', ['frasa' => 'nama', 'master_kolom_id' => $this->kolom['nama_lengkap']->id, 'nilai' => 'Budi'])
        ->assertJsonValidationErrors('master_kolom_id');
    $this->postJson('/api/kamus', ['frasa' => 'nama karyawan', 'master_kolom_id' => $this->kolom['nama_lengkap']->id])
        ->assertCreated()->assertJsonPath('nilai', null);
    $this->postJson('/api/kamus', ['frasa' => 'mnj', 'ganti' => 'manajer'])->assertCreated();
    $this->postJson('/api/kamus', ['frasa' => 'x', 'ganti' => 'y', 'nilai' => 'z'])->assertJsonValidationErrors('nilai');
    $this->getJson('/api/kamus?q=pejabat')->assertOk()->assertJsonCount(1, 'data');
});

test('akses hasil permintaan bersifat tambahan: tetap disetujui walau divisi sudah punya recurring aktif (BR-125)', function () {
    // Divisi sudah menerima dataset yang sama lewat akses recurring biasa
    $biasa = DataV2::distribusi(dataset: $this->dataset);
    $pic = $biasa['pic'];
    $id = $this->actingAs($pic)->postJson('/api/permintaan', [
        'jenis' => 'akses_baru', 'kebutuhan' => 'Data LHKPN', 'kriteria' => ['manager atas'], 'mode' => 'sekali',
        'tujuan' => 'Pelaporan wajib LHKPN tahunan ke KPK oleh divisi',
    ])->json('id');

    $this->actingAs($this->admin)->postJson("/api/permintaan/{$id}/setujui", [
        'kolom_ids' => [$this->kolom['nip']->id], 'mode' => 'sekali',
        'filter_baris' => DataV2::filter([DataV2::syarat('jenjang', 'MANAJEMEN ATAS')]),
    ])->assertOk();

    expect(Distribusi::aktifEfektif()->where('divisi_id', $biasa['divisi']->id)->where('dataset_id', $this->dataset->id)->count())->toBe(2);
    $nomor = collect($this->actingAs($pic)->getJson('/api/data-saya')->assertOk()->assertJsonCount(2)->json())->pluck('permintaan_nomor');
    expect($nomor->filter()->values()->all())->toBe([PermintaanData::find($id)->nomor]);

    // Akses langsung oleh Admin tetap dibatasi BR-049
    $this->actingAs($this->admin)->postJson('/api/pemberian-akses', [
        'kolom_ids' => [$this->kolom['nip']->id], 'divisi_ids' => [$biasa['divisi']->id], 'mode' => 'sekali', 'dataset_id' => $this->dataset->id,
    ])->assertConflict()->assertJsonPath('code', 'AKSES_SUDAH_ADA');
});

test('kriteria yang hanya cocok sebagian tidak dimasukkan otomatis ke syarat baris', function () {
    $id = ajukanLhkpn(['kriteria' => ['fungsional antariksa']])->json('id');

    $this->actingAs($this->admin)->getJson("/api/permintaan/{$id}")
        ->assertOk()
        ->assertJsonPath('saran.syarat.0.syarat.0.nilai', ['FUNGSIONAL'])
        ->assertJsonPath('saran.syarat.0.tak_terpetakan', ['antariksa'])
        ->assertJsonPath('rancangan.filter_baris', null);
});
