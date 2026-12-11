<?php

use App\Models\AuditLog;
use App\Models\Distribusi;
use App\Models\PernyataanTemplate;
use App\Models\PernyataanUnduhan;
use App\Models\User;
use Database\Seeders\PernyataanTemplateSeeder;
use Illuminate\Support\Facades\Route;

beforeEach(fn () => $this->seed(PernyataanTemplateSeeder::class));

function teksPanjang(string $awal): string
{
    return $awal.' '.str_repeat('Data hanya dipakai sesuai tujuan yang disebutkan. ', 3);
}

test('pernyataan aktif bisa dibaca semua peran (API-061)', function (Closure $buatUser) {
    $this->actingAs($buatUser())
        ->getJson('/api/pernyataan/aktif')
        ->assertOk()
        ->assertJsonPath('versi', 1)
        ->assertJsonPath('isi_id', PernyataanTemplateSeeder::ISI_ID)
        ->assertJsonPath('isi_en', PernyataanTemplateSeeder::ISI_EN)
        ->assertJsonStructure(['id', 'created_at']);
})->with([
    'Admin HR' => fn () => User::factory()->adminHr()->create(),
    'Pimpinan' => fn () => User::factory()->pimpinan()->create(),
    'PIC divisi' => fn () => User::factory()->create(),
]);

test('membuat versi baru: v2 aktif, v1 nonaktif, bukti lama tetap menunjuk v1 (TEST-100, AC-062-2)', function () {
    $admin = User::factory()->adminHr()->create();
    $v1 = PernyataanTemplate::sole();
    $distribusi = Distribusi::factory()->create();
    PernyataanUnduhan::create([
        'distribusi_id' => $distribusi->id, 'user_id' => $admin->id, 'peran_pengunduh' => 'pic_divisi',
        'divisi_id' => $distribusi->divisi_id, 'divisi_nama' => 'DIVISI X', 'dataset_id' => $distribusi->dataset_id,
        'paket_kolom_id' => $distribusi->paket_kolom_id, 'pernyataan_template_id' => $v1->id, 'pernyataan_versi' => 1,
        'bahasa' => 'id', 'setuju' => true, 'tujuan_penggunaan' => 'Rekap jumlah pegawai per unit kerja', 'kolom_diunduh' => [],
        'jumlah_baris' => 1, 'nama_file' => 'a.xlsx', 'hash_file' => str_repeat('a', 64), 'ip_address' => '127.0.0.1',
    ]);
    $this->actingAs($admin);

    $this->postJson('/api/pernyataan-template', ['isi_id' => '  '.teksPanjang('Saya menyatakan versi dua.').'  ', 'isi_en' => teksPanjang('I declare version two.')])
        ->assertCreated()
        ->assertJsonPath('versi', 2)
        ->assertJsonPath('is_active', true)
        ->assertJsonPath('isi_id', trim(teksPanjang('Saya menyatakan versi dua.')))
        ->assertJsonPath('dibuat_oleh.id', $admin->id);

    expect($v1->fresh()->is_active)->toBeFalse()
        ->and(PernyataanTemplate::aktif()->versi)->toBe(2)
        ->and(PernyataanUnduhan::sole()->template->is($v1))->toBeTrue()
        ->and(AuditLog::where('action', 'pernyataan_template_dibuat')->sole()->metadata)->toBe(['versi' => 2]);

    $this->getJson('/api/pernyataan-template')
        ->assertOk()
        ->assertJsonPath('*.versi', [2, 1])
        ->assertJsonPath('*.jumlah_dipakai', [0, 1])
        ->assertJsonPath('1.dibuat_oleh', null);
    $this->getJson('/api/pernyataan/aktif')->assertJsonPath('versi', 2);
});

test('teks versi baru wajib 100–5000 karakter untuk kedua bahasa', function (array $data, string $field) {
    $this->actingAs(User::factory()->adminHr()->create());

    $this->postJson('/api/pernyataan-template', [
        'isi_id' => teksPanjang('Versi baru.'), 'isi_en' => teksPanjang('New version.'), ...$data,
    ])->assertUnprocessable()->assertJsonValidationErrors($field);

    expect(PernyataanTemplate::count())->toBe(1)->and(PernyataanTemplate::aktif()->versi)->toBe(1);
})->with([
    'isi_id terlalu pendek' => [['isi_id' => 'Pendek sekali.'], 'isi_id'],
    'isi_en kosong' => [['isi_en' => '   '], 'isi_en'],
    'isi_id terlalu panjang' => [['isi_id' => str_repeat('a', 5001)], 'isi_id'],
]);

test('hak akses: Pimpinan melihat daftar tetapi tidak membuat; PIC hanya membaca versi aktif', function () {
    $this->actingAs(User::factory()->pimpinan()->create());
    $this->getJson('/api/pernyataan-template')->assertOk();
    $this->postJson('/api/pernyataan-template', ['isi_id' => teksPanjang('a'), 'isi_en' => teksPanjang('b')])->assertForbidden();

    $this->actingAs(User::factory()->create());
    $this->getJson('/api/pernyataan-template')->assertForbidden();
    expect(PernyataanTemplate::count())->toBe(1);
});

test('tidak ada route ubah atau hapus template (TEST-101, AC-062-3)', function () {
    $route = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($r) => str_starts_with($r->uri(), 'api/pernyataan'))
        ->flatMap(fn ($r) => array_map(fn ($m) => "{$m} {$r->uri()}", array_diff($r->methods(), ['HEAD'])))
        ->sort()->values()->all();

    expect($route)->toBe(['GET api/pernyataan-template', 'GET api/pernyataan/aktif', 'POST api/pernyataan-template']);
});

test('tanpa template aktif → 404 berkode', function () {
    PernyataanTemplate::sole()->update(['is_active' => false]);

    $this->actingAs(User::factory()->create())
        ->getJson('/api/pernyataan/aktif')
        ->assertNotFound()
        ->assertJsonPath('code', 'PERNYATAAN_BELUM_ADA');
});
