<?php

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

test('model menolak mengubah dan menghapus audit log (TEST-019)', function () {
    $log = AuditLog::record('login');

    expect($log->update(['action' => 'dipalsukan']))->toBeFalse()
        ->and($log->delete())->toBeFalse();

    $tersimpan = AuditLog::find($log->id);
    expect($tersimpan)->not->toBeNull()
        ->and($tersimpan->action)->toBe('login');
});

// Operasi ini melewati model; yang menolaknya adalah trigger PostgreSQL.
// Dijalankan di DB::transaction (savepoint) agar kegagalan tidak membatalkan
// transaksi test, sehingga isi tabel masih bisa diperiksa sesudahnya.
test('database menolak operasi yang melewati model (TEST-112, TEST-113)', function (Closure $operasi) {
    $log = AuditLog::record('login');

    expect(fn () => DB::transaction($operasi))
        ->toThrow(QueryException::class, 'Tabel audit_logs bersifat append-only');

    expect(AuditLog::find($log->id)?->action)->toBe('login');
})->with([
    'update lewat query builder' => fn () => DB::table('audit_logs')->update(['action' => 'dipalsukan']),
    'delete lewat query builder' => fn () => DB::table('audit_logs')->delete(),
    'delete massal lewat Eloquent' => fn () => AuditLog::query()->delete(),
    'truncate' => fn () => DB::statement('TRUNCATE audit_logs'),
]);

test('aksi system dicatat tanpa user dan IP walau ada user login (TEST-020)', function () {
    $this->actingAs(User::factory()->adminHr()->create());

    $log = AuditLog::recordSystem('distribusi_kedaluwarsa', null, ['jumlah' => 3]);

    expect($log->fresh())
        ->user_id->toBeNull()
        ->ip_address->toBeNull()
        ->metadata->toBe(['aktor' => 'system', 'jumlah' => 3]);
});
