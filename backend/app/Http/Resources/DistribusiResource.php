<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// Bentuk data distribusi (API-053). Status yang ditampilkan selalu status efektif.
class DistribusiResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'dataset' => $this->whenLoaded('dataset', fn () => [
                'id' => $this->dataset->id, 'judul' => $this->dataset->judul, 'periode' => $this->dataset->periode->format('Y-m'),
            ]),
            'divisi' => $this->whenLoaded('divisi', fn () => ['id' => $this->divisi->id, 'nama' => $this->divisi->nama]),
            'paket_kolom' => $this->whenLoaded('paketKolom', fn () => ['id' => $this->paketKolom->id, 'jumlah_kolom' => (int) $this->paketKolom->jumlah_kolom]),
            'mode' => $this->whenLoaded('pemberianAkses', fn () => $this->pemberianAkses->mode),
            'tersedia_pada' => $this->tersedia_pada,
            'berlaku_sampai' => $this->berlaku_sampai,
            'status_efektif' => $this->status_efektif,
            'jumlah_unduhan' => (int) $this->jumlah_unduhan,
            'unduhan_terakhir_pada' => $this->unduhan_terakhir_pada,
        ];
    }
}
