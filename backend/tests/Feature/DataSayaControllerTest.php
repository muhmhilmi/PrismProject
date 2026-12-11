<?php

use App\Models\Dataset;
use App\Models\DatasetKolom;
use App\Models\Distribusi;
use App\Models\Divisi;
use App\Models\MasterKolom;
use App\Models\PaketKolom;
use App\Models\PemberianAkses;
use App\Models\PernyataanTemplate;
use App\Models\PernyataanUnduhan;
use App\Models\User;
use Database\Seeders\PernyataanTemplateSeeder;

beforeEach(function () {
    $this->divisi = Divisi::factory()->create(['nama' => 'DIVISI KOMUNIKASI KORPORAT']);
    $this->pic = User::factory()->create(['divisi_id' => $this->divisi->id]);
    $this->actingAs($this->pic);

    // Master Kolom: NIP & Nama ada di dataset; Agama di paket tapi tidak ada di file; Kota nonaktif
    $kolom = fn (string $kode, int $urutan, array $atribut = []) => MasterKolom::factory()->create([
        'kode' => $kode, 'nama' => ucwords(str_replace('_', ' ', $kode)), 'urutan' => $urutan, ...$atribut,
    ]);
    $this->nama = $kolom('nama_lengkap', 2, ['klasifikasi' => 'pribadi']);
    $this->nip = $kolom('nip', 1, ['nama' => 'NIP', 'klasifikasi' => 'pribadi']);
    $this->agama = $kolom('agama', 3, ['klasifikasi' => 'sensitif']);
    $this->kota = $kolom('kota', 4, ['is_active' => false]);
    $this->paket = PaketKolom::factory()->create();
    $this->paket->kolom()->attach([$this->nip->id, $this->nama->id, $this->agama->id, $this->kota->id]);
});

// Dataset terbit yang memuat NIP, Nama Lengkap, Kota (bukan Agama), lalu distribusinya ke divisi
function distribusiUntuk(Divisi $divisi, array $atribut = [], array $datasetAtribut = []): Distribusi
{
    $dataset = Dataset::factory()->terbit(120)->create($datasetAtribut);
    foreach ([test()->nip, test()->nama, test()->kota] as $i => $kolom) {
        DatasetKolom::create([
            'dataset_id' => $dataset->id, 'posisi' => $i + 1, 'header_asli' => $kolom->nama,
            'status_pemetaan' => $kolom->is_active ? 'dikenal' : 'nonaktif', 'master_kolom_id' => $kolom->id,
        ]);
    }
    // Satu recurring aktif per divisi (BR-042): dipakai ulang untuk tiap dataset.
    // Paket kolom tidak dibagikan, jadi divisi berikutnya memegang salinan sendiri.
    $pemberian = PemberianAkses::where('divisi_id', $divisi->id)->first()
        ?? PemberianAkses::factory()->create([
            'divisi_id' => $divisi->id,
            'paket_kolom_id' => PemberianAkses::where('paket_kolom_id', test()->paket->id)->exists()
                ? PaketKolom::buatPaket(test()->paket->kolom()->pluck('master_kolom.id'), null)->id
                : test()->paket->id,
        ]);

    return Distribusi::factory()->for($pemberian)->create(['dataset_id' => $dataset->id, ...$atribut]);
}

test('hanya distribusi divisi sendiri yang masih berlaku, dengan jumlah kolom yang akan diunduh (TEST-087, AC-060-1)', function () {
    $milik = distribusiUntuk($this->divisi, datasetAtribut: ['judul' => 'Data Pegawai Oktober 2026', 'periode' => '2026-10-01']);
    distribusiUntuk($this->divisi, ['tersedia_pada' => now()->subDays(8), 'berlaku_sampai' => now()->subDay()]);
    distribusiUntuk(Divisi::factory()->create());

    $this->getJson('/api/data-saya')
        ->assertOk()
        ->assertJsonCount(1)
        ->assertJsonPath('0.id', $milik->id)
        ->assertJsonPath('0.dataset', ['id' => $milik->dataset_id, 'judul' => 'Data Pegawai Oktober 2026', 'periode' => '2026-10'])
        // NIP + Nama Lengkap: Agama tidak ada di file, Kota nonaktif
        ->assertJsonPath('0.jumlah_kolom', 2)
        ->assertJsonPath('0.status_efektif', 'aktif')
        ->assertJsonPath('0.jumlah_unduhan_divisi', 0);
});

test('riwayat menambah distribusi tidak aktif 90 hari terakhir, yang berlaku tetap di atas', function () {
    $aktif = distribusiUntuk($this->divisi, ['tersedia_pada' => now()->subDays(2), 'berlaku_sampai' => now()->addDays(5)]);
    $kedaluwarsa = distribusiUntuk($this->divisi, ['tersedia_pada' => now()->subDays(20), 'berlaku_sampai' => now()->subDays(13)]);
    $dicabut = distribusiUntuk($this->divisi, ['tersedia_pada' => now()->subDay()]);
    $dicabut->forceFill(['status' => 'dicabut'])->save();
    distribusiUntuk($this->divisi, ['tersedia_pada' => now()->subDays(100), 'berlaku_sampai' => now()->subDays(93)]);

    $this->getJson('/api/data-saya?riwayat=1')
        ->assertOk()
        ->assertJsonPath('*.id', [$aktif->id, $dicabut->id, $kedaluwarsa->id])
        ->assertJsonPath('*.status_efektif', ['aktif', 'dicabut', 'kedaluwarsa']);
});

test('tidak ada distribusi → daftar kosong (TEST-089, AC-060-3)', function () {
    $this->getJson('/api/data-saya')->assertOk()->assertExactJson([]);
});

test('detail: kolom yang akan diunduh urut Master Kolom, kolom paket yang tidak ada di file, dan jumlah unduhan', function () {
    $distribusi = distribusiUntuk($this->divisi);
    $this->seed(PernyataanTemplateSeeder::class);
    PernyataanUnduhan::create([
        'distribusi_id' => $distribusi->id, 'user_id' => $this->pic->id, 'peran_pengunduh' => 'pic_divisi',
        'divisi_id' => $this->divisi->id, 'divisi_nama' => $this->divisi->nama, 'dataset_id' => $distribusi->dataset_id,
        'paket_kolom_id' => $this->paket->id, 'pernyataan_template_id' => PernyataanTemplate::aktif()->id, 'pernyataan_versi' => 1,
        'bahasa' => 'id', 'setuju' => true, 'tujuan_penggunaan' => 'Rekap jumlah pegawai per unit kerja', 'kolom_diunduh' => [],
        'jumlah_baris' => 120, 'nama_file' => 'a.xlsx', 'hash_file' => str_repeat('a', 64), 'ip_address' => '127.0.0.1',
    ]);

    $this->getJson("/api/data-saya/{$distribusi->id}")
        ->assertOk()
        ->assertJsonPath('kolom', [
            // v2: arti kolom, penyamaran, dan boleh-tidaknya dipakai menyaring (FR-150, FR-151)
            // v3: jenis data (sheet) tempat kolom berada
            ['kode' => 'nip', 'nama' => 'NIP', 'klasifikasi' => 'pribadi', 'kategori' => 'lainnya', 'keterangan' => null, 'lembar' => 'Data Pegawai', 'samarkan' => false, 'dapat_disaring' => false],
            ['kode' => 'nama_lengkap', 'nama' => 'Nama Lengkap', 'klasifikasi' => 'pribadi', 'kategori' => 'lainnya', 'keterangan' => null, 'lembar' => 'Data Pegawai', 'samarkan' => false, 'dapat_disaring' => false],
        ])
        ->assertJsonPath('kolom_tidak_tersedia', [['kode' => 'agama', 'nama' => 'Agama']])
        ->assertJsonPath('jumlah_baris', 120)
        ->assertJsonPath('jumlah_kolom', 2)
        ->assertJsonPath('jumlah_unduhan_divisi', 1);

    // Jumlah unduhan juga tampil di daftar distribusi untuk Admin HR (API-053)
    $this->actingAs(User::factory()->adminHr()->create())
        ->getJson("/api/distribusi?dataset_id={$distribusi->dataset_id}")
        ->assertJsonPath('data.0.jumlah_unduhan', 1)
        ->assertJsonPath('data.0.unduhan_terakhir_pada', fn ($waktu) => $waktu !== null);
});

test('perubahan paket langsung berlaku pada kolom yang akan diunduh (BR-033)', function () {
    $distribusi = distribusiUntuk($this->divisi);
    $this->paket->kolom()->detach($this->nama->id);

    $this->getJson("/api/data-saya/{$distribusi->id}")->assertJsonPath('kolom.*.kode', ['nip']);
});

test('distribusi divisi lain → 403 BUKAN_DIVISI_ANDA', function () {
    $lain = distribusiUntuk(Divisi::factory()->create());

    $this->getJson("/api/data-saya/{$lain->id}")
        ->assertForbidden()
        ->assertJsonPath('code', 'BUKAN_DIVISI_ANDA');
});

test('khusus PIC divisi: Admin HR & Pimpinan ditolak (TEST-088, AC-060-2)', function (Closure $buatUser) {
    $distribusi = distribusiUntuk($this->divisi);
    $this->actingAs($buatUser());

    $this->getJson('/api/data-saya')->assertForbidden();
    $this->getJson("/api/data-saya/{$distribusi->id}")->assertForbidden();
})->with([
    'Admin HR' => fn () => User::factory()->adminHr()->create(),
    'Pimpinan (menunggu OQ-11)' => fn () => User::factory()->pimpinan()->create(),
]);
