<?php

namespace Tests\Support;

use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// Meniru proses lain yang sedang memegang lock baris dataset (impor berjalan,
// klik ganda). Data dibuat lewat koneksi kedua di luar transaksi test agar
// terlihat oleh request, lalu dihapus lagi.
class KoneksiKedua
{
    /**
     * @param  Closure(string): void  $aksi  dijalankan dengan id dataset selama baris terkunci
     */
    public static function datasetTerkunci(string $status, Closure $aksi): void
    {
        config(['database.connections.kedua' => config('database.connections.'.config('database.default'))]);
        $kedua = DB::connection('kedua');

        $userId = $kedua->table('users')->insertGetId([
            'name' => 'Admin Lain', 'email' => 'admin-lain-'.Str::random(6).'@contoh.test', 'password' => 'x',
            'role' => 'admin_hr', 'is_active' => true, 'must_change_password' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $id = (string) Str::uuid();
        $kedua->table('dataset')->insert([
            'id' => $id, 'judul' => 'Data Pegawai', 'periode' => '2026-10-01', 'status' => $status, 'nama_file_asli' => 'a.xlsx',
            'ukuran_file' => 1, 'hash_file' => str_repeat('a', 64), 'path_file_sementara' => "unggahan/{$id}.xlsx",
            'diunggah_oleh' => $userId, 'created_at' => now(), 'updated_at' => now(),
        ]);

        try {
            $kedua->beginTransaction();
            $kedua->table('dataset')->where('id', $id)->lockForUpdate()->first();

            // Pengaman: tanpa NOWAIT request akan menunggu lock; batasi agar test gagal, bukan menggantung
            DB::statement("SET LOCAL lock_timeout = '3s'");

            $aksi($id);
        } finally {
            $kedua->rollBack();
            $kedua->table('dataset')->where('id', $id)->delete();
            $kedua->table('users')->where('id', $userId)->delete();
            DB::purge('kedua');
        }
    }
}
