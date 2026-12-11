<?php

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Carbon::setTestNow('2026-11-05 03:00:00'); // 10:00 WIB
    $this->admin = User::factory()->adminHr()->create(['name' => 'Admin Uji']);
    $this->actingAs($this->admin);
});

function catatAudit(string $action, array $atribut = []): AuditLog
{
    $log = (new AuditLog)->forceFill([
        'action' => $action, 'user_id' => null, 'object_type' => null, 'object_id' => null,
        'metadata' => null, 'ip_address' => '10.0.0.1', 'created_at' => now(), ...$atribut,
    ]);
    $log->save();

    return $log;
}

test('50 baris terbaru per halaman beserta total (TEST-109, AC-080-1)', function () {
    $baris = collect(range(1, 120))->map(fn ($i) => [
        'action' => 'login', 'user_id' => $this->admin->id, 'ip_address' => '10.0.0.1',
        'created_at' => now()->subMinutes(121 - $i),
    ]);
    DB::table('audit_logs')->insert($baris->all());
    $terbaru = AuditLog::orderByDesc('created_at')->first();

    $this->getJson('/api/audit-log')
        ->assertOk()
        ->assertJsonPath('total', 120)
        ->assertJsonPath('per_page', 50)
        ->assertJsonCount(50, 'data')
        ->assertJsonPath('data.0.id', $terbaru->id)
        ->assertJsonPath('data.0.user', ['id' => $this->admin->id, 'name' => 'Admin Uji', 'email' => $this->admin->email]);

    $this->getJson('/api/audit-log?page=3')->assertJsonCount(20, 'data');
    $this->getJson('/api/audit-log?per_page=100')->assertJsonCount(100, 'data');
    $this->getJson('/api/audit-log?per_page=101')->assertUnprocessable()->assertJsonValidationErrors('per_page');
});

test('isi item: aktor sistem tanpa user, metadata utuh', function () {
    $log = catatAudit('distribusi_kedaluwarsa', [
        'object_type' => 'Distribusi', 'object_id' => 'd-1', 'ip_address' => null,
        'metadata' => ['aktor' => 'system', 'divisi' => 'DIVISI KEUANGAN'],
    ]);

    $this->getJson('/api/audit-log')->assertOk()->assertJsonPath('data.0', [
        'id' => $log->id,
        'created_at' => '2026-11-05T03:00:00.000000Z',
        'user' => null,
        'action' => 'distribusi_kedaluwarsa',
        'object_type' => 'Distribusi',
        'object_id' => 'd-1',
        'metadata' => ['aktor' => 'system', 'divisi' => 'DIVISI KEUANGAN'],
        'ip_address' => null,
    ]);
});

test('default 7 hari terakhir menurut WIB; dari/sampai adalah hari kalender WIB', function () {
    $hariKe7 = catatAudit('login', ['created_at' => Carbon::parse('2026-10-29 17:00:00')]); // 30 Okt 00:00 WIB
    catatAudit('login', ['created_at' => Carbon::parse('2026-10-29 16:59:59')]);           // 29 Okt 23:59 WIB

    $this->getJson('/api/audit-log')->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $hariKe7->id);
    $this->getJson('/api/audit-log?dari=2026-10-29&sampai=2026-10-29')->assertJsonPath('total', 1);
    // Hanya "dari": sampai hari ini
    $this->getJson('/api/audit-log?dari=2026-10-01')->assertJsonPath('total', 2);
});

test('rentang lebih dari 366 hari ditolak', function () {
    $this->getJson('/api/audit-log?dari=2025-11-05&sampai=2026-11-05')->assertOk(); // 366 hari
    $this->getJson('/api/audit-log?dari=2025-11-04&sampai=2026-11-05')
        ->assertUnprocessable()
        ->assertJsonPath('errors.sampai.0', 'Rentang tanggal paling lama 366 hari.');
    $this->getJson('/api/audit-log?dari=2026-11-05&sampai=2026-11-01')->assertUnprocessable()->assertJsonValidationErrors('sampai');
});

test('filter aksi (multi), user, tipe & id objek', function () {
    $lain = User::factory()->create();
    $a = catatAudit('login', ['user_id' => $lain->id]);
    $b = catatAudit('logout', ['user_id' => $lain->id]);
    $c = catatAudit('divisi_diubah', ['user_id' => $this->admin->id, 'object_type' => 'Divisi', 'object_id' => 'dv-1']);
    catatAudit('divisi_diubah', ['object_type' => 'Divisi', 'object_id' => 'dv-2']);

    $ids = fn (string $query) => collect($this->getJson("/api/audit-log?{$query}")->assertOk()->json('data'))->pluck('id')->sort()->values()->all();

    expect($ids('action[]=login&action[]=logout'))->toBe([$a->id, $b->id])
        ->and($ids("user_id={$this->admin->id}"))->toBe([$c->id])
        ->and($ids('object_type=Divisi&object_id=dv-1'))->toBe([$c->id]);
});

test('pilihan filter: aksi & tipe objek yang pernah tercatat, dan daftar pengguna', function () {
    catatAudit('logout');
    catatAudit('login');
    catatAudit('divisi_diubah', ['object_type' => 'Divisi', 'object_id' => 'dv-1']);
    catatAudit('divisi_diubah', ['object_type' => 'Divisi', 'object_id' => 'dv-2']);

    $this->getJson('/api/audit-log/pilihan')
        ->assertOk()
        ->assertJsonPath('action', ['divisi_diubah', 'login', 'logout'])
        ->assertJsonPath('object_type', ['Divisi'])
        ->assertJsonPath('user.0', ['id' => $this->admin->id, 'name' => 'Admin Uji', 'email' => $this->admin->email]);
});

test('Pimpinan boleh melihat, PIC ditolak (TEST-110, AC-080-2)', function () {
    $this->actingAs(User::factory()->pimpinan()->create());
    $this->getJson('/api/audit-log')->assertOk();
    $this->getJson('/api/audit-log/pilihan')->assertOk();

    $this->actingAs(User::factory()->create());
    $this->getJson('/api/audit-log')->assertForbidden();
    $this->getJson('/api/audit-log/pilihan')->assertForbidden();
});

test('melihat audit log tidak menambah baris audit', function () {
    $this->getJson('/api/audit-log')->assertOk();

    expect(AuditLog::count())->toBe(0);
});

test('tidak ada route ubah/hapus audit log (TEST-111, AC-080-3)', function () {
    $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_contains($r->uri(), 'audit'));

    expect($routes->flatMap->methods()->unique()->sort()->values()->all())->toBe(['GET', 'HEAD']);
});
