<?php

namespace App\Services;

use App\Models\Lembar;
use App\Models\MasterKolom;
use Illuminate\Support\Collection;

/**
 * Saran "mirip dengan …" untuk Tahap 2 unggah (v4, tanpa ML): judul kolom dan nama sheet yang belum
 * dikenal dibandingkan (Kemiripan) dengan nama & alias yang sudah ada. Hanya saran — Admin HR tetap
 * memutuskan, karena salah petakan bisa mengirim kolom sensitif ke divisi yang tidak berhak.
 */
class SaranPemetaan
{
    public const AMBANG = 0.6;

    /** @var array<int, Collection<int, MasterKolom>> kolom aktif per jenis data */
    private array $kolom = [];

    private ?Collection $lembar = null;

    /**
     * @param  array<int, int>  $kecuali  kolom yang sudah dipakai header lain di sheet ini
     * @return array{id: int, nama: string, klasifikasi: string, skor: int}|null
     */
    public function kolom(string $header, ?int $lembarId, array $kecuali = []): ?array
    {
        if ($lembarId === null) {
            return null;
        }
        $this->kolom[$lembarId] ??= MasterKolom::with('alias:id,master_kolom_id,nama')
            ->where('lembar_id', $lembarId)->where('is_active', true)->get(['id', 'nama', 'klasifikasi']);

        $hasil = Kemiripan::terbaik($header, $this->kolom[$lembarId]->whereNotIn('id', $kecuali),
            fn (MasterKolom $k) => [$k->nama, ...$k->alias->pluck('nama')], self::AMBANG);

        return $hasil === null ? null : [
            'id' => $hasil[0]->id, 'nama' => $hasil[0]->nama, 'klasifikasi' => $hasil[0]->klasifikasi, 'skor' => (int) round($hasil[1] * 100),
        ];
    }

    /**
     * @param  array<int, int>  $kecuali  jenis data yang sudah ada di file
     * @return array{id: int, nama: string, skor: int}|null
     */
    public function lembar(string $namaSheet, array $kecuali = []): ?array
    {
        $this->lembar ??= Lembar::with('alias:id,lembar_id,nama')->where('is_active', true)->get(['id', 'nama']);

        $hasil = Kemiripan::terbaik($namaSheet, $this->lembar->whereNotIn('id', $kecuali),
            fn (Lembar $l) => [$l->nama, ...$l->alias->pluck('nama')], self::AMBANG);

        return $hasil === null ? null : ['id' => $hasil[0]->id, 'nama' => $hasil[0]->nama, 'skor' => (int) round($hasil[1] * 100)];
    }
}
