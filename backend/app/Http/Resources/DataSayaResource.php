<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// Satu distribusi dari sisi PIC divisi (API-060). Status selalu status efektif.
class DataSayaResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'dataset' => [
                'id' => $this->dataset->id, 'judul' => $this->dataset->judul, 'periode' => $this->dataset->periode->format('Y-m'),
            ],
            'jumlah_kolom' => (int) $this->jumlah_kolom,
            'tersedia_pada' => $this->tersedia_pada,
            'berlaku_sampai' => $this->berlaku_sampai,
            'status_efektif' => $this->status_efektif,
            'jumlah_unduhan_divisi' => (int) $this->jumlah_unduhan_divisi,
            // BR-125: akses tambahan dari permintaan ditandai agar PIC bisa membedakannya
            'permintaan_nomor' => $this->pemberianAkses?->permintaan?->nomor,
        ];
    }
}
