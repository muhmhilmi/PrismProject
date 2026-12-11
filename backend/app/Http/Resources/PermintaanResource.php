<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// Satu permintaan data (API-120…125), dilihat PIC pemohon, Admin HR, dan Pimpinan.
class PermintaanResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nomor' => $this->nomor,
            'jenis' => $this->jenis,
            'status' => $this->status,
            'pemohon' => $this->whenLoaded('pemohon', fn () => ['id' => $this->pemohon->id, 'name' => $this->pemohon->name]),
            'divisi' => $this->whenLoaded('divisi', fn () => ['id' => $this->divisi->id, 'nama' => $this->divisi->nama]),
            'kebutuhan' => $this->kebutuhan,
            'kriteria' => $this->kriteria ?? [],
            'kolom_diminta' => $this->kolom_diminta ?? [],
            // v4: data yang dibutuhkan, ditulis PIC dengan kata-kata sendiri (tanpa melihat daftar kolom)
            'data_diminta' => $this->data_diminta ?? [],
            'mode' => $this->mode,
            'dataset' => $this->whenLoaded('dataset', fn () => $this->dataset ? [
                'id' => $this->dataset->id, 'judul' => $this->dataset->judul, 'periode' => $this->dataset->periode->format('Y-m'),
            ] : null),
            'distribusi' => $this->whenLoaded('distribusi', fn () => $this->distribusi ? [
                'id' => $this->distribusi->id, 'dataset' => ['judul' => $this->distribusi->dataset->judul, 'periode' => $this->distribusi->dataset->periode->format('Y-m')],
            ] : null),
            'pemberian_akses' => $this->whenLoaded('pemberianAkses', fn () => $this->pemberianAkses ? [
                'id' => $this->pemberianAkses->id, 'mode' => $this->pemberianAkses->mode, 'status' => $this->pemberianAkses->status,
            ] : null),
            'tujuan' => $this->tujuan,
            'keputusan' => $this->keputusan,
            'alasan_keputusan' => $this->alasan_keputusan,
            'diputuskan_oleh' => $this->whenLoaded('pemutus', fn () => $this->pemutus ? ['id' => $this->pemutus->id, 'name' => $this->pemutus->name] : null),
            'diputuskan_pada' => $this->diputuskan_pada,
            'hasil_pemberian_akses_id' => $this->hasil_pemberian_akses_id,
            'created_at' => $this->created_at,
        ];
    }
}
