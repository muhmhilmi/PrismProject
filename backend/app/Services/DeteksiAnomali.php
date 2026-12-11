<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\PernyataanUnduhan;
use App\Models\User;
use Carbon\CarbonInterface;

// Penanda anomali unduhan (FR-161, BR-161). Berbasis aturan yang dapat dijelaskan; hanya
// MENANDAI, tidak pernah memblokir unduhan. Dijalankan sebelum bukti unduhan disimpan,
// hasilnya ikut tersimpan di bukti (pernyataan_unduhan.anomali).
class DeteksiAnomali
{
    public const JENIS = ['setelah_reset_password', 'tujuan_berulang', 'lonjakan_unduhan', 'luar_jam_kerja'];

    /** @return array<int, string> kode anomali; kosong = wajar */
    public function periksa(User $user, string $tujuan, CarbonInterface $waktu): array
    {
        $cfg = config('prism.anomali');
        $temuan = [];

        // Unduhan segera setelah Admin mereset password akun ini (akun bisa dipakai pihak lain)
        $reset = AuditLog::where('action', 'password_direset')
            ->where('object_type', 'User')->where('object_id', (string) $user->id)
            ->where('created_at', '>=', $waktu->copy()->subHours($cfg['jam_setelah_reset']))
            ->exists();
        if ($reset) {
            $temuan[] = 'setelah_reset_password';
        }

        // Tujuan disalin persis dari unduhan sebelumnya (pernyataan diisi otomatis tanpa dibaca)
        $normal = self::normalTujuan($tujuan);
        $pernah = PernyataanUnduhan::where('user_id', $user->id)
            ->whereRaw("lower(regexp_replace(btrim(tujuan_penggunaan), '\\s+', ' ', 'g')) = ?", [$normal])
            ->exists();
        if ($pernah) {
            $temuan[] = 'tujuan_berulang';
        }

        // Banyak unduhan dalam satu jam (termasuk unduhan ini)
        $sejamTerakhir = PernyataanUnduhan::where('user_id', $user->id)
            ->where('created_at', '>=', $waktu->copy()->subHour())->count() + 1;
        if ($sejamTerakhir >= $cfg['lonjakan_per_jam']) {
            $temuan[] = 'lonjakan_unduhan';
        }

        $lokal = $waktu->copy()->setTimezone(config('prism.zona_waktu_tampilan'));
        if ($lokal->isWeekend() || $lokal->hour < $cfg['jam_kerja_mulai'] || $lokal->hour >= $cfg['jam_kerja_selesai']) {
            $temuan[] = 'luar_jam_kerja';
        }

        return $temuan;
    }

    public static function normalTujuan(string $tujuan): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($tujuan)));
    }
}
