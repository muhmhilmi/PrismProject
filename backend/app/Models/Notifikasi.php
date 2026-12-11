<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

// Notifikasi in-app (FR-140). Tidak ada email (constraint tanpa SMTP). Isi tidak pernah memuat
// data pegawai: hanya judul dataset, nama divisi, nomor permintaan, dan sejenisnya. Teks tampilan
// disusun frontend dari "jenis" + "data" agar mengikuti bahasa UI.
class Notifikasi extends Model
{
    const UPDATED_AT = null;

    protected $table = 'notifikasi';

    protected $fillable = ['user_id', 'jenis', 'data', 'tautan', 'kunci'];

    protected function casts(): array
    {
        return ['data' => 'array', 'dibaca_pada' => 'datetime'];
    }

    public function scopeBelumDibaca(Builder $query): void
    {
        $query->whereNull('dibaca_pada');
    }

    /**
     * Kirim ke banyak user sekaligus (satu INSERT). Dengan $kunci, notifikasi yang sama untuk
     * user yang sama tidak dikirim dua kali (mis. pengingat akses segera berakhir).
     *
     * @param  iterable<int, int>|Collection<int, int>  $userIds
     */
    public static function kirim(iterable $userIds, string $jenis, array $data = [], ?string $tautan = null, ?string $kunci = null): int
    {
        $sekarang = now();
        $baris = collect($userIds)->unique()->map(fn ($id) => [
            'user_id' => $id,
            'jenis' => $jenis,
            'data' => json_encode($data, JSON_UNESCAPED_UNICODE),
            'tautan' => $tautan,
            'kunci' => $kunci,
            'created_at' => $sekarang,
        ])->values();

        return $baris->isEmpty() ? 0 : DB::table('notifikasi')->insertOrIgnore($baris->all());
    }

    /** @return Collection<int, int> PIC aktif suatu divisi */
    public static function picDivisi(string $divisiId): Collection
    {
        return User::where('role', 'pic_divisi')->where('divisi_id', $divisiId)->where('is_active', true)->pluck('id');
    }

    /** @return Collection<int, int> pengguna aktif dengan peran tertentu */
    public static function peran(array $peran): Collection
    {
        return User::whereIn('role', $peran)->where('is_active', true)->pluck('id');
    }
}
