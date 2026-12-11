<?php

namespace App\Services;

use DateTimeImmutable;
use DateTimeInterface;
use PhpOffice\PhpSpreadsheet\Shared\Date;

// Konversi nilai sel Excel menjadi string untuk dataset_baris (BR-039). Nilai teks
// tidak pernah diubah selain dipangkas spasinya, jadi NIP "00123" tetap "00123".
class KonversiNilai
{
    public const TANGGAL_TIDAK_VALID = 'tanggal_tidak_valid';

    public const ANGKA_PRESISI_HILANG = 'angka_presisi_hilang';

    // Format tanggal teks yang dikenali, selain serial Excel
    private const FORMAT_TANGGAL = ['d/m/Y', 'd-m-Y', 'd.m.Y', 'Y-m-d', 'd/m/Y H:i:s'];

    // Excel hanya menyimpan 15 digit angka; angka sebesar ini sudah dibulatkan Excel
    private const BATAS_PRESISI = 1e15;

    /**
     * @return array{0: ?string, 1: ?string} [nilai, masalah] — masalah salah satu konstanta di atas atau null
     */
    public static function konversi(mixed $sel, string $tipeData): array
    {
        if ($sel === null || (is_string($sel) && trim($sel) === '')) {
            return [null, null];
        }

        // Sel bertipe tanggal di Excel (pembaca streaming) sudah berupa objek tanggal
        if ($sel instanceof DateTimeInterface) {
            return [$sel->format($sel->format('H:i:s') === '00:00:00' ? 'Y-m-d' : 'Y-m-d H:i:s'), null];
        }

        if ($tipeData === 'tanggal') {
            return self::tanggal($sel);
        }

        if (is_bool($sel)) {
            return [$sel ? 'TRUE' : 'FALSE', null];
        }

        if (is_int($sel) || is_float($sel)) {
            return [self::angka($sel), abs($sel) >= self::BATAS_PRESISI ? self::ANGKA_PRESISI_HILANG : null];
        }

        return [trim((string) $sel), null];
    }

    private static function tanggal(mixed $sel): array
    {
        // Sel tanggal asli Excel tersimpan sebagai serial (1 = 1900-01-01)
        if ((is_int($sel) || is_float($sel)) && $sel >= 1 && $sel < 2958466) {
            return [Date::excelToDateTimeObject($sel)->format('Y-m-d'), null];
        }

        $teks = trim((string) $sel);
        // EC-26: tanggal kosong versi SAP
        if ($teks === '00.00.0000') {
            return [null, null];
        }

        foreach (self::FORMAT_TANGGAL as $format) {
            $tanggal = DateTimeImmutable::createFromFormat('!'.$format, $teks);
            // Tolak tanggal yang "digeser" PHP, mis. 31/02/2026 → 03/03/2026
            if ($tanggal !== false && $tanggal->format($format) === $teks) {
                return [$tanggal->format('Y-m-d'), null];
            }
        }

        return [is_float($sel) || is_int($sel) ? self::angka($sel) : $teks, self::TANGGAL_TIDAK_VALID];
    }

    // Tanpa notasi ilmiah dan tanpa ".0" untuk bilangan bulat
    private static function angka(int|float $angka): string
    {
        if (is_int($angka)) {
            return (string) $angka;
        }

        if (floor($angka) === $angka) {
            return number_format($angka, 0, '.', '');
        }

        // Representasi terpendek yang tetap tepat, mis. 0.1 → "0.1"
        $teks = var_export($angka, true);

        return str_contains($teks, 'E') ? rtrim(rtrim(number_format($angka, 15, '.', ''), '0'), '.') : $teks;
    }
}
