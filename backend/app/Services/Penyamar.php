<?php

namespace App\Services;

// Penyamaran nilai kolom paket yang ditandai "samarkan" (FR-131, BR-134). Panjang nilai tetap
// terlihat agar format dapat dikenali, isi tengah diganti bintang: "3201234567890001" → "32************01".
// Nilai pendek (≤ 4 karakter) disamarkan seluruhnya.
class Penyamar
{
    public static function samarkan(?string $nilai): ?string
    {
        if ($nilai === null || $nilai === '') {
            return $nilai;
        }

        $panjang = mb_strlen($nilai);
        if ($panjang <= 4) {
            return str_repeat('*', $panjang);
        }

        return mb_substr($nilai, 0, 2).str_repeat('*', $panjang - 4).mb_substr($nilai, -2);
    }
}
