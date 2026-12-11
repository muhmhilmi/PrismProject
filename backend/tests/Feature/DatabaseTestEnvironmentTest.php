<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;

// Pengaman: LazilyRefreshDatabase mengosongkan tabel, jadi test tidak boleh
// pernah berjalan di database dev "prism".
test('test berjalan di database PostgreSQL prism_test', function () {
    expect(DB::connection()->getDriverName())->toBe('pgsql')
        ->and(DB::connection()->getDatabaseName())->toBe('prism_test');
});

test('factory user default menghasilkan PIC aktif dengan divisi tersimpan', function () {
    $user = User::factory()->create();

    expect($user->role)->toBe('pic_divisi')
        ->and($user->is_active)->toBeTrue()
        ->and($user->divisi->entitas)->not->toBeNull();
});
