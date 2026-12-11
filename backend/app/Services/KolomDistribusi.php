<?php

namespace App\Services;

use App\Models\Distribusi;
use App\Models\MasterKolom;
use Illuminate\Support\Collection;

// Kolom yang diterima divisi dari satu distribusi (BR-054): kolom AKTIF paket yang juga
// diimpor di dataset (dikenal / kolom_baru / alias), urut posisi Master Kolom. Dihitung
// saat itu juga, jadi perubahan paket langsung berlaku pada unduhan berikutnya (BR-033).
// v2: setiap kolom membawa pivot "samarkan" (FR-131). v3: kolom dari banyak jenis data (sheet),
// urut jenis data (data pokok dulu) lalu urutan kolom.
class KolomDistribusi
{
    /**
     * @return array{kolom: Collection<int, MasterKolom>, tidak_tersedia: Collection<int, MasterKolom>}
     */
    public static function untuk(Distribusi $distribusi): array
    {
        $diimpor = $distribusi->dataset->kolom()
            ->whereIn('status_pemetaan', ['dikenal', 'kolom_baru', 'alias'])
            ->pluck('master_kolom_id')
            ->flip();

        $paket = $distribusi->paketKolom->kolom()
            ->where('master_kolom.is_active', true)
            ->join('lembar', 'lembar.id', '=', 'master_kolom.lembar_id')
            ->orderByDesc('lembar.is_utama')
            ->orderBy('lembar.urutan')
            ->orderBy('master_kolom.urutan')
            ->get(['master_kolom.id', 'master_kolom.kode', 'master_kolom.nama', 'master_kolom.klasifikasi', 'master_kolom.tipe_data', 'master_kolom.urutan', 'master_kolom.kategori', 'master_kolom.keterangan', 'master_kolom.dapat_difilter', 'master_kolom.lembar_id']);

        [$kolom, $tidakTersedia] = $paket->partition(fn (MasterKolom $k) => isset($diimpor[$k->id]));

        return ['kolom' => $kolom->values(), 'tidak_tersedia' => $tidakTersedia->values()];
    }

    // Kolom paket yang boleh dipakai PIC untuk menyaring/meringkas: dapat difilter & tidak disamarkan
    public static function dapatDisaring(Collection $kolom): Collection
    {
        return $kolom->filter(fn (MasterKolom $k) => $k->dapat_difilter && ! $k->pivot?->samarkan)->values();
    }
}
