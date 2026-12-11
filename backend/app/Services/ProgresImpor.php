<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Progres impor latar (v3). Ditulis lewat koneksi "progres" agar langsung terlihat oleh request
 * lain, walau transaksi impor yang menulisnya belum selesai. Hanya berisi nama sheet & angka,
 * tidak pernah isi data (NFR-PR04).
 */
class ProgresImpor
{
    private const KONEKSI = 'progres';

    /** @param  array{sheet?: string, sheet_ke?: int, total_sheet?: int, baris?: int}  $progres */
    public function catat(string $datasetId, array $progres): void
    {
        DB::connection(self::KONEKSI)->table('impor_progres')->upsert(
            [['dataset_id' => $datasetId, 'progres' => json_encode($progres, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]],
            ['dataset_id'],
            ['progres', 'updated_at'],
        );
    }

    /** @return ?array{sheet?: string, sheet_ke?: int, total_sheet?: int, baris?: int, diperbarui_pada: string} */
    public function baca(string $datasetId): ?array
    {
        $baris = DB::table('impor_progres')->where('dataset_id', $datasetId)->first();

        return $baris === null ? null : [...json_decode($baris->progres, true), 'diperbarui_pada' => Carbon::parse($baris->updated_at, 'UTC')->toIso8601String()];
    }

    public function hapus(string $datasetId): void
    {
        DB::connection(self::KONEKSI)->table('impor_progres')->where('dataset_id', $datasetId)->delete();
    }
}
