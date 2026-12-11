<?php

namespace App\Services;

use App\Models\Lembar;
use App\Models\MasterKolom;
use App\Models\MasterKolomAlias;
use Illuminate\Database\Eloquent\Collection;

// Mencocokkan header kolom file Excel dengan Master Kolom (FR-040, BR-021).
// Hanya exact match setelah normalisasi; tidak ada tebakan (fuzzy).
class HeaderMatcher
{
    // Bentuk baku nama header untuk dibandingkan (BR-021): karakter tak terlihat
    // (BOM, zero-width) dibuang, semua jenis spasi (tab, baris baru, NBSP)
    // dijadikan satu spasi, ujungnya dipangkas, lalu huruf kecil.
    // Tanda baca tidak diubah: "No. KTP" dan "No KTP" dianggap berbeda.
    public static function normalisasi(string $header): string
    {
        $tanpaKarakterTersembunyi = preg_replace('/\p{Cf}+/u', '', $header);
        $spasiTunggal = preg_replace('/[\s\p{Z}]+/u', ' ', $tanpaKarakterTersembunyi);

        return mb_strtolower(trim($spasiTunggal));
    }

    /**
     * Petakan header baris 1 (indeks 0 = kolom A) ke Master Kolom lembar $lembar lewat alias:
     * aktif → dikenal, nonaktif → nonaktif (BR-024), tidak dikenal → baru.
     * v3: $lembar null = sheet yang jenis datanya belum diketahui → semua header "baru".
     *
     * @param  array<int, mixed>  $header
     */
    public function cocokkan(array $header, ?Lembar $lembar = null, bool $tanpaLembar = false): HasilPencocokanHeader
    {
        $lembar ??= $tanpaLembar ? null : Lembar::utama();
        $terisi = [];
        $headerKosong = [];
        foreach (array_values($header) as $indeks => $teks) {
            $teks = (string) $teks;
            $normal = self::normalisasi($teks);
            if ($normal === '') {
                $headerKosong[] = $indeks + 1;
            } else {
                $terisi[] = ['posisi' => $indeks + 1, 'header_asli' => $teks, 'normal' => $normal];
            }
        }

        // Satu query untuk semua header, bukan per header
        $alias = $lembar === null ? collect() : MasterKolomAlias::with('masterKolom')
            ->where('lembar_id', $lembar->id)
            ->whereIn('nama_normal', array_unique(array_column($terisi, 'normal')))
            ->get()
            ->keyBy('nama_normal');

        $pemetaan = [];
        $kelompok = [];
        foreach ($terisi as $item) {
            $kolom = $alias->get($item['normal'])?->masterKolom;
            $pemetaan[] = [
                'posisi' => $item['posisi'],
                'header_asli' => $item['header_asli'],
                'status_pemetaan' => match (true) {
                    $kolom === null => 'baru',
                    $kolom->is_active => 'dikenal',
                    default => 'nonaktif',
                },
                'master_kolom' => $kolom,
            ];

            // BR-036: header sama setelah normalisasi, atau nama berbeda (resmi + alias)
            // yang menunjuk kolom master yang sama
            $kunci = $kolom ? "kolom:{$kolom->id}" : "nama:{$item['normal']}";
            $kelompok[$kunci][] = ['posisi' => $item['posisi'], 'header_asli' => $item['header_asli']];
        }

        $kolomDipakai = array_filter(array_map(fn (array $p) => $p['master_kolom']?->id, $pemetaan));

        return new HasilPencocokanHeader(
            pemetaan: $pemetaan,
            headerKosong: $headerKosong,
            duplikat: array_values(array_filter($kelompok, fn (array $isi) => count($isi) > 1)),
            adaNip: $lembar !== null && collect($pemetaan)->contains(fn (array $p) => $p['master_kolom'] !== null && $p['master_kolom']->id === $lembar->kolom_kunci_id),
            kolomHilang: $lembar === null ? new Collection : MasterKolom::where('is_active', true)
                ->where('lembar_id', $lembar->id)
                ->whereNotIn('id', $kolomDipakai)
                ->orderBy('urutan')
                ->get(['id', 'kode', 'nama']),
        );
    }
}
