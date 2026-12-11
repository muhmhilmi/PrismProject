<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// Bentuk data Master Kolom (API-020). jumlah_paket = banyaknya Paket Akses
// (aktif maupun nonaktif) yang memuat kolom ini.
class KolomResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'kode' => $this->kode,
            'nama' => $this->nama,
            'klasifikasi' => $this->klasifikasi,
            'tipe_data' => $this->tipe_data,
            'kategori' => $this->kategori,
            'urutan' => $this->urutan,
            // v3: jenis data (sheet) tempat kolom ini berada
            'lembar_id' => $this->lembar_id,
            'lembar' => $this->whenLoaded('lembar', fn () => $this->lembar ? [
                'id' => $this->lembar->id, 'kode' => $this->lembar->kode, 'nama' => $this->lembar->nama, 'is_utama' => $this->lembar->is_utama,
            ] : null),
            'is_kunci' => $this->is_kunci,
            'is_active' => $this->is_active,
            'klasifikasi_ditinjau' => $this->klasifikasi_ditinjau,
            'keterangan' => $this->keterangan,
            'dapat_difilter' => (bool) $this->dapat_difilter,
            'alias' => $this->alias->map(fn ($alias) => [
                'id' => $alias->id,
                'nama' => $alias->nama,
                'sumber' => $alias->sumber,
            ])->values(),
            'jumlah_paket' => (int) $this->paket_count,
        ];
    }
}
