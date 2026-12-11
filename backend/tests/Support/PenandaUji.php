<?php

namespace Tests\Support;

use App\Exports\PenandaUnduhan;
use Illuminate\Support\Str;

// Penanda unduhan (FR-064) untuk test yang memanggil EksporDistribusiService langsung
class PenandaUji
{
    public static function buat(array $ganti = []): PenandaUnduhan
    {
        return new PenandaUnduhan(...[
            'id' => (string) Str::uuid(),
            'nama' => 'PIC Uji',
            'email' => 'pic@pln.co.id',
            'divisi' => 'DIVISI KOMUNIKASI KORPORAT DAN TJSL',
            'waktu' => now(),
            'tujuan' => 'Analisis kebutuhan pelatihan pegawai divisi',
            'versi' => 1,
            'bahasa' => 'id',
            ...$ganti,
        ]);
    }
}
