<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Rantai hash audit log (FR-160, BR-160). Setiap baris audit disegel SEKALI setelah transaksinya
 * commit: hash = sha256(hash segel sebelumnya + isi baris), urutan_rantai = urutan penyegelan.
 *
 * Penyegelan berjalan di transaksi tersendiri yang hanya mengambil advisory lock, sehingga tidak
 * pernah menunggu kunci baris lain (tidak ada deadlock dengan transaksi bisnis). Urutan rantai
 * mengikuti urutan penyegelan, bukan id, karena transaksi bisa commit tidak berurutan.
 *
 * Mengubah, menghapus, atau menyisipkan baris yang sudah disegel memutus rantai dan terdeteksi
 * oleh verifikasi(). Trigger database hanya mengizinkan UPDATE untuk menyegel baris yang belum
 * disegel; isi baris tidak bisa diubah.
 */
class RantaiAudit
{
    private const KUNCI_ADVISORY = 7023114;

    private const KOSONG = '0000000000000000000000000000000000000000000000000000000000000000';

    private static bool $dijadwalkan = false;

    // Dipanggil dari AuditLog::created; satu penyegelan per transaksi cukup
    public static function jadwalkan(): void
    {
        if (self::$dijadwalkan) {
            return;
        }
        self::$dijadwalkan = true;

        DB::afterCommit(function () {
            self::$dijadwalkan = false;
            self::segel();
        });
    }

    /** Segel semua baris yang belum disegel. Mengembalikan jumlah baris yang disegel. */
    public static function segel(int $batas = 5000): int
    {
        return DB::transaction(function () use ($batas) {
            DB::select('SELECT pg_advisory_xact_lock(?)', [self::KUNCI_ADVISORY]);

            $terakhir = DB::table('audit_logs')->whereNotNull('urutan_rantai')
                ->orderByDesc('urutan_rantai')->first(['urutan_rantai', 'hash']);
            $urutan = (int) ($terakhir->urutan_rantai ?? 0);
            $hash = $terakhir->hash ?? self::KOSONG;

            $baris = self::kueriIsi()->whereNull('urutan_rantai')->orderBy('id')->limit($batas)->get();
            foreach ($baris as $b) {
                $urutan++;
                $baru = self::hitung($hash, $b);
                DB::table('audit_logs')->where('id', $b->id)->update([
                    'urutan_rantai' => $urutan,
                    'hash_sebelumnya' => $hash,
                    'hash' => $baru,
                ]);
                $hash = $baru;
            }

            return $baris->count();
        });
    }

    /**
     * Periksa seluruh rantai dari awal.
     *
     * @return array{baris_disegel: int, belum_disegel: int, rusak: array<int, array{urutan: int, id: int, alasan: string}>, hash_terakhir: ?string}
     */
    public static function verifikasi(): array
    {
        $hash = self::KOSONG;
        $urutanHarapan = 1;
        $rusak = [];
        $jumlah = 0;

        self::kueriIsi()->addSelect(['urutan_rantai', 'hash_sebelumnya', 'hash'])
            ->whereNotNull('urutan_rantai')->orderBy('urutan_rantai')
            ->lazy(1000, 'urutan_rantai')
            ->each(function ($b) use (&$hash, &$urutanHarapan, &$rusak, &$jumlah) {
                $jumlah++;
                if ((int) $b->urutan_rantai !== $urutanHarapan) {
                    $rusak[] = ['urutan' => $urutanHarapan, 'id' => (int) $b->id, 'alasan' => 'baris_hilang'];
                }
                if ($b->hash_sebelumnya !== $hash) {
                    $rusak[] = ['urutan' => (int) $b->urutan_rantai, 'id' => (int) $b->id, 'alasan' => 'mata_rantai_putus'];
                }
                if (self::hitung($b->hash_sebelumnya, $b) !== $b->hash) {
                    $rusak[] = ['urutan' => (int) $b->urutan_rantai, 'id' => (int) $b->id, 'alasan' => 'isi_berubah'];
                }
                $hash = $b->hash;
                $urutanHarapan = (int) $b->urutan_rantai + 1;
            });

        return [
            'baris_disegel' => $jumlah,
            'belum_disegel' => DB::table('audit_logs')->whereNull('urutan_rantai')->count(),
            'rusak' => $rusak,
            'hash_terakhir' => $jumlah > 0 ? $hash : null,
        ];
    }

    // Isi baris dibaca persis seperti tersimpan: metadata sebagai teks JSON asli, waktu dengan mikrodetik
    private static function kueriIsi()
    {
        return DB::table('audit_logs')->select([
            'id', 'user_id', 'action', 'object_type', 'object_id', 'ip_address',
            DB::raw('metadata::text AS metadata_teks'),
            DB::raw("to_char(created_at, 'YYYY-MM-DD\"T\"HH24:MI:SS.US') AS waktu"),
        ]);
    }

    private static function hitung(string $sebelumnya, object $b): string
    {
        return hash('sha256', implode("\x1f", [
            $sebelumnya, $b->id, $b->user_id ?? '', $b->action, $b->object_type ?? '',
            $b->object_id ?? '', $b->metadata_teks ?? '', $b->ip_address ?? '', $b->waktu,
        ]));
    }
}
