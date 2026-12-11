<?php

use App\Models\Dataset;
use App\Models\Distribusi;
use App\Models\Divisi;
use App\Models\PernyataanTemplate;
use App\Models\PernyataanUnduhan;
use App\Models\User;
use Database\Seeders\PernyataanTemplateSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->seed(PernyataanTemplateSeeder::class);
    $this->divisiX = Divisi::factory()->create(['nama' => 'DIVISI X']);
    $this->divisiY = Divisi::factory()->create(['nama' => 'DIVISI Y']);
    $this->picX = User::factory()->create(['divisi_id' => $this->divisiX->id, 'name' => 'Siti PIC']);
});

function catatUnduhan(Divisi $divisi, User $user, array $atribut = []): PernyataanUnduhan
{
    $distribusi = Distribusi::factory()->create(['divisi_id' => $divisi->id]);
    $template = PernyataanTemplate::aktif();

    return PernyataanUnduhan::create([
        'distribusi_id' => $distribusi->id, 'user_id' => $user->id, 'peran_pengunduh' => 'pic_divisi',
        'divisi_id' => $divisi->id, 'divisi_nama' => $divisi->nama, 'dataset_id' => $distribusi->dataset_id,
        'paket_kolom_id' => $distribusi->paket_kolom_id, 'pernyataan_template_id' => $template->id, 'pernyataan_versi' => $template->versi,
        'bahasa' => 'id', 'setuju' => true, 'tujuan_penggunaan' => 'Rekap jumlah pegawai per unit kerja',
        'kolom_diunduh' => [['kode' => 'nip', 'nama' => 'NIP'], ['kode' => 'nama_lengkap', 'nama' => 'Nama Lengkap']],
        'jumlah_baris' => 3000, 'nama_file' => 'PRISM_2026-10_X_20261105T0930.xlsx', 'hash_file' => str_repeat('b', 64),
        'ip_address' => '10.0.0.5', 'user_agent' => 'Firefox', ...$atribut,
    ]);
}

test('PIC hanya melihat unduhan divisinya; filter divisi lain diabaikan (TEST-102, AC-063-1)', function () {
    $milik = catatUnduhan($this->divisiX, $this->picX);
    catatUnduhan($this->divisiY, User::factory()->create(['divisi_id' => $this->divisiY->id]));
    $this->actingAs($this->picX);

    $this->getJson("/api/unduhan?divisi_id={$this->divisiY->id}")
        ->assertOk()
        ->assertJsonPath('total', 1)
        ->assertJsonPath('data.0.id', $milik->id)
        ->assertJsonPath('data.0.user.name', 'Siti PIC')
        ->assertJsonPath('data.0.jumlah_kolom', 2)
        ->assertJsonPath('data.0.tujuan_penggunaan', 'Rekap jumlah pegawai per unit kerja')
        ->assertJsonMissingPath('data.0.kolom_diunduh');
});

test('Admin HR & Pimpinan melihat semua, bisa difilter', function (Closure $buatUser) {
    $x = catatUnduhan($this->divisiX, $this->picX);
    $y = catatUnduhan($this->divisiY, User::factory()->create(['divisi_id' => $this->divisiY->id]));
    $this->actingAs($buatUser());

    $this->getJson('/api/unduhan')->assertJsonPath('total', 2);
    $this->getJson("/api/unduhan?divisi_id={$this->divisiY->id}")->assertJsonPath('data.*.id', [$y->id]);
    $this->getJson("/api/unduhan?user_id={$this->picX->id}")->assertJsonPath('data.*.id', [$x->id]);
    $this->getJson("/api/unduhan?dataset_id={$x->dataset_id}")->assertJsonPath('data.*.id', [$x->id]);
})->with([
    'Admin HR' => fn () => User::factory()->adminHr()->create(),
    'Pimpinan' => fn () => User::factory()->pimpinan()->create(),
]);

test('nama divisi mengikuti saat unduh walau divisi kemudian diganti nama (TEST-103, AC-063-2)', function () {
    catatUnduhan($this->divisiX, $this->picX);
    $this->divisiX->update(['nama' => 'DIVISI X BARU']);

    $this->actingAs(User::factory()->adminHr()->create())
        ->getJson('/api/unduhan')
        ->assertJsonPath('data.0.divisi_nama', 'DIVISI X');
});

test('filter tanggal memakai hari kalender WIB', function () {
    // 5 Nov 23:30 WIB = 5 Nov 16:30 UTC; 6 Nov 00:30 WIB = 5 Nov 17:30 UTC
    Carbon::setTestNow('2026-11-05 16:30:00');
    $tanggal5 = catatUnduhan($this->divisiX, $this->picX);
    Carbon::setTestNow('2026-11-05 17:30:00');
    $tanggal6 = catatUnduhan($this->divisiX, $this->picX);
    $this->actingAs($this->picX);

    $this->getJson('/api/unduhan?dari=2026-11-05&sampai=2026-11-05')->assertJsonPath('data.*.id', [$tanggal5->id]);
    $this->getJson('/api/unduhan?dari=2026-11-06')->assertJsonPath('data.*.id', [$tanggal6->id]);
    $this->getJson('/api/unduhan?dari=2026-11-06&sampai=2026-11-05')->assertUnprocessable()->assertJsonValidationErrors('sampai');
});

test('detail: kolom, file, dan teks pernyataan persis yang disetujui (versi & bahasa)', function () {
    $bukti = catatUnduhan($this->divisiX, $this->picX, ['bahasa' => 'en']);
    PernyataanTemplate::aktif()->update(['is_active' => false]);
    PernyataanTemplate::create(['versi' => 2, 'isi_id' => str_repeat('x', 100), 'isi_en' => str_repeat('y', 100), 'is_active' => true]);
    $this->actingAs($this->picX);

    $this->getJson("/api/unduhan/{$bukti->id}")
        ->assertOk()
        ->assertJsonPath('kolom_diunduh', [['kode' => 'nip', 'nama' => 'NIP'], ['kode' => 'nama_lengkap', 'nama' => 'Nama Lengkap']])
        ->assertJsonPath('hash_file', str_repeat('b', 64))
        ->assertJsonPath('nama_file', 'PRISM_2026-10_X_20261105T0930.xlsx')
        ->assertJsonPath('user_agent', 'Firefox')
        ->assertJsonPath('pernyataan_versi', 1)
        ->assertJsonPath('pernyataan_teks', PernyataanTemplateSeeder::ISI_EN);
});

test('PIC tidak bisa membuka bukti divisi lain', function () {
    $lain = catatUnduhan($this->divisiY, User::factory()->create(['divisi_id' => $this->divisiY->id]));
    $this->actingAs($this->picX);

    $this->getJson("/api/unduhan/{$lain->id}")->assertForbidden()->assertJsonPath('code', 'BUKAN_DIVISI_ANDA');
});

test('tidak ada route ubah atau hapus bukti unduhan', function () {
    $route = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($r) => str_starts_with($r->uri(), 'api/unduhan'))
        ->flatMap(fn ($r) => array_diff($r->methods(), ['GET', 'HEAD']));

    expect($route->all())->toBe([]);
});

test('dataset ditarik tetap terlihat di riwayat', function () {
    $bukti = catatUnduhan($this->divisiX, $this->picX);
    Dataset::whereKey($bukti->dataset_id)->update(['status' => 'ditarik']);
    $this->actingAs($this->picX);

    $this->getJson('/api/unduhan')->assertJsonPath('total', 1);
});
