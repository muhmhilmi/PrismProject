<?php

namespace App\Services;

use Normalizer;

// Normalisasi teks bebas (v2 berasal dari layanan ML yang sudah dihapus di v4):
// huruf kecil, tanpa aksen & tanda baca, spasi tunggal. Dipakai kamus, saran klasifikasi & Kemiripan.
class KamusNormal
{
    public static function teks(string $teks): string
    {
        $teks = Normalizer::normalize($teks, Normalizer::FORM_KD) ?: $teks;
        $teks = mb_strtolower(preg_replace('/\p{Mn}+/u', '', $teks));
        $teks = preg_replace('/[^0-9a-z]+/', ' ', $teks);

        return trim(preg_replace('/\s+/', ' ', $teks));
    }
}
