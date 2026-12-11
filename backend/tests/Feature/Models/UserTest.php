<?php

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

// Baris user minimal, tanpa menyebut must_change_password, agar default database yang dipakai
function barisUser(array $timpa = []): array
{
    return [
        'name' => 'User Uji',
        'email' => 'uji'.uniqid().'@contoh.test',
        'password' => 'hash',
        'role' => 'pimpinan',
        ...$timpa,
    ];
}

test('user baru otomatis wajib ganti password karena default kolom database (BR-015)', function () {
    $id = DB::table('users')->insertGetId(barisUser());

    expect(DB::table('users')->where('id', $id)->value('must_change_password'))->toBeTrue();
});

test('status divisi PIC dibaca benar walau relasi divisi sudah dimuat sebagian', function () {
    $pic = User::factory()->create();
    $pic->load('divisi:id,nama'); // seperti di AuthController::me(), tanpa kolom is_active

    expect($pic->bolehMasuk())->toBeTrue();

    $pic->divisi()->update(['is_active' => false]);
    expect($pic->bolehMasuk())->toBeFalse();
});

test('database menolak peran selain admin_hr, pic_divisi, dan pimpinan', function () {
    expect(fn () => DB::transaction(fn () => DB::table('users')->insert(barisUser(['role' => 'superadmin']))))
        ->toThrow(QueryException::class, 'users_role_check');
});
