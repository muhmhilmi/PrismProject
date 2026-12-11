<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// Satu bukti unduhan (API-063). Divisi memakai nama saat unduh (snapshot), bukan nama kini.
class UnduhanResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'created_at' => $this->created_at,
            'user' => ['id' => $this->user->id, 'name' => $this->user->name, 'email' => $this->user->email],
            'peran_pengunduh' => $this->peran_pengunduh,
            'divisi_id' => $this->divisi_id,
            'divisi_nama' => $this->divisi_nama,
            'dataset' => [
                'id' => $this->dataset->id, 'judul' => $this->dataset->judul, 'periode' => $this->dataset->periode->format('Y-m'),
            ],
            'pernyataan_versi' => $this->pernyataan_versi,
            'bahasa' => $this->bahasa,
            'tujuan_penggunaan' => $this->tujuan_penggunaan,
            'jumlah_kolom' => (int) $this->jumlah_kolom,
            'jumlah_baris' => $this->jumlah_baris,
            'ip_address' => $this->ip_address,
            // v2 (FR-151, FR-154, FR-161)
            'difilter' => ! empty($this->filter_baris),
            'kolom_disamarkan' => $this->kolom_disamarkan ?? [],
            // Bukti unduhan lama (v2–v3) yang dienkripsi password tetap ditandai
            'terenkripsi' => (bool) $this->terenkripsi,
            'anomali' => $this->anomali ?? [],
        ];
    }
}
