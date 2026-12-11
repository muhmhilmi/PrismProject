<?php

namespace App\Services;

/**
 * Kemiripan dua nama (0–1) tanpa ML, untuk saran "mirip dengan …" saat unggah (v4): judul kolom dan
 * nama sheet yang belum dikenal dibandingkan dengan nama & alias yang sudah ada.
 *
 * Gabungan dua ukuran, diambil yang terbesar:
 * - trigram huruf (seperti pg_trgm PostgreSQL): tahan salah ketik, mis. "Tanggal Lahr" ~ "Tanggal Lahir";
 * - kecocokan kata, termasuk singkatan ("tgl" = "tanggal", "jab" = "jabatan") dan mengabaikan angka
 *   tahun/bulan: "Diklat 2026" ~ "Riwayat Diklat", "Tgl Lahir" ~ "Tanggal Lahir".
 */
class Kemiripan
{
    /**
     * @param  bool  $searah  $a adalah ketikan pengguna dan $b teks di data: singkatan hanya diakui bila
     *                        kata ketikan yang lebih pendek ("tgl" ~ "tanggal"), bukan kata data yang
     *                        kebetulan hurufnya urut di dalam ketikan ("atas" di dalam "antariksa").
     */
    public static function skor(string $a, string $b, bool $searah = false): float
    {
        $a = KamusNormal::teks($a);
        $b = KamusNormal::teks($b);
        if ($a === '' || $b === '') {
            return 0.0;
        }
        if ($a === $b) {
            return 1.0;
        }

        return round(max(self::trigram($a, $b), self::kata($a, $b, $searah)), 3);
    }

    /**
     * Kandidat terbaik di atas ambang.
     *
     * @template T
     *
     * @param  iterable<T>  $kandidat
     * @param  callable(T): iterable<string>  $nama  nama-nama satu kandidat (nama resmi + alias)
     * @return array{0: T, 1: float}|null
     */
    public static function terbaik(string $teks, iterable $kandidat, callable $nama, float $ambang): ?array
    {
        $hasil = null;
        foreach ($kandidat as $k) {
            foreach ($nama($k) as $n) {
                $skor = self::skor($teks, $n);
                if ($skor >= $ambang && ($hasil === null || $skor > $hasil[1])) {
                    $hasil = [$k, $skor];
                }
            }
        }

        return $hasil;
    }

    /**
     * Setiap kata bermakna di $teks punya padanan di $nama (sama, satu kata dasar, atau singkatan).
     * Dipakai agar "fungsional pengadaan" tidak dianggap cocok dengan nilai "FUNGSIONAL" saja.
     */
    public static function mencakup(string $teks, string $nama): bool
    {
        $kataNama = self::kataBermakna(KamusNormal::teks($nama));
        foreach (self::kataBermakna(KamusNormal::teks($teks)) as $k) {
            $i = array_search(true, array_map(fn (string $n) => self::kataSama($k, $n, true), $kataNama), true);
            if ($i === false) {
                return false;
            }
            unset($kataNama[$i]);
            $kataNama = array_values($kataNama);
        }

        return true;
    }

    private static function trigram(string $a, string $b): float
    {
        $ta = self::trigramDari($a);
        $tb = self::trigramDari($b);
        $sama = count(array_intersect_key($ta, $tb));

        return $sama / (count($ta) + count($tb) - $sama);
    }

    /** @return array<string, true> */
    private static function trigramDari(string $teks): array
    {
        $hasil = [];
        foreach (explode(' ', $teks) as $kata) {
            $kata = "  {$kata} ";
            for ($i = 0, $n = mb_strlen($kata) - 2; $i < $n; $i++) {
                $hasil[mb_substr($kata, $i, 3)] = true;
            }
        }

        return $hasil;
    }

    // Bagian kata yang cocok terhadap nama yang lebih pendek: semua cocok → ≥ 0,6
    private static function kata(string $a, string $b, bool $searah = false): float
    {
        $kataA = self::kataBermakna($a);
        $kataB = self::kataBermakna($b);
        if ($kataA === [] || $kataB === []) {
            return 0.0;
        }
        $dariA = count($kataA) <= count($kataB);
        [$pendek, $panjang] = $dariA ? [$kataA, $kataB] : [$kataB, $kataA];

        $cocok = 0;
        foreach ($pendek as $k) {
            foreach ($panjang as $i => $p) {
                if ($dariA ? self::kataSama($k, $p, $searah) : self::kataSama($p, $k, $searah)) {
                    $cocok++;
                    unset($panjang[$i]);
                    break;
                }
            }
        }
        if ($cocok < count($pendek)) {
            return 0.0;
        }

        // Semua kata nama pendek ada di nama panjang; makin sedikit kata tambahan makin mirip
        return 0.6 + 0.3 * $cocok / max(count($kataA), count($kataB));
    }

    /** @return array<int, string> kata tanpa angka murni (tahun, nomor) */
    private static function kataBermakna(string $teks): array
    {
        return array_values(array_filter(explode(' ', $teks), fn (string $k) => $k !== '' && ! ctype_digit($k)));
    }

    // Sama persis; satu kata dasar ("manajer" ~ "manajemen": awalan sama ≥ 5 huruf & ≥ 80% kata
    // terpendek); atau singkatan: huruf pertama sama dan huruf-hurufnya urut di kata lain
    private static function kataSama(string $a, string $b, bool $searah = false): bool
    {
        if ($a === $b) {
            return true;
        }
        [$pendek, $panjang] = mb_strlen($a) <= mb_strlen($b) ? [$a, $b] : [$b, $a];
        if (mb_strlen($pendek) < 2 || $pendek[0] !== $panjang[0]) {
            return false;
        }
        $awalan = strspn($pendek ^ substr($panjang, 0, strlen($pendek)), "\0");
        if ($awalan >= 5 && $awalan >= 0.8 * strlen($pendek)) {
            return true;
        }
        // Singkatan: bila searah, hanya kata ketikan ($a) yang boleh menjadi singkatan
        if ($searah && $pendek !== $a) {
            return false;
        }
        $pos = 0;
        foreach (mb_str_split($pendek) as $huruf) {
            $pos = mb_strpos($panjang, $huruf, $pos);
            if ($pos === false) {
                return false;
            }
            $pos++;
        }

        return true;
    }
}
