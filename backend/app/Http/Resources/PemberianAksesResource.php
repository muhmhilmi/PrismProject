<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// Bentuk data pemberian akses (API-050)
class PemberianAksesResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'mode' => $this->mode,
            'status' => $this->status,
            'divisi' => $this->whenLoaded('divisi', fn () => [
                'id' => $this->divisi->id, 'nama' => $this->divisi->nama, 'is_active' => $this->divisi->is_active,
            ]),
            'paket_kolom' => $this->whenLoaded('paketKolom', fn () => [
                'id' => $this->paketKolom->id, 'jumlah_kolom' => (int) $this->paketKolom->jumlah_kolom,
            ]),
            'dataset' => $this->whenLoaded('dataset', fn () => $this->dataset ? [
                'id' => $this->dataset->id, 'judul' => $this->dataset->judul, 'periode' => $this->dataset->periode->format('Y-m'),
            ] : null),
            'catatan' => $this->catatan,
            // v2 (FR-131, FR-124)
            'filter_baris' => $this->filter_baris,
            'permintaan_data_id' => $this->permintaan_data_id,
            'diberikan_oleh' => $this->whenLoaded('pemberi', fn () => ['id' => $this->pemberi->id, 'name' => $this->pemberi->name]),
            'created_at' => $this->created_at,
            'dicabut_oleh' => $this->whenLoaded('pencabut', fn () => $this->pencabut ? ['id' => $this->pencabut->id, 'name' => $this->pencabut->name] : null),
            'dicabut_pada' => $this->dicabut_pada,
            'alasan_cabut' => $this->alasan_cabut,
            'bisa_diaktifkan' => (bool) $this->bisa_diaktifkan,
            'distribusi_aktif' => $this->whenLoaded('distribusiAktif', fn () => $this->distribusiAktif ? [
                'id' => $this->distribusiAktif->id, 'berlaku_sampai' => $this->distribusiAktif->berlaku_sampai,
            ] : null),
            'masa_berlaku' => $this->whenLoaded('distribusiTerbaru', fn () => $this->masaBerlaku()),
        ];
    }

    // Keadaan distribusi terbaru. null: akses ini belum pernah menerima dataset.
    private function masaBerlaku(): ?array
    {
        $distribusi = $this->distribusiTerbaru;
        if ($distribusi === null) {
            return null;
        }

        $aktif = $distribusi->status_efektif === 'aktif';

        return [
            'status' => $distribusi->status_efektif,
            'berlaku_sampai' => $distribusi->berlaku_sampai,
            // Dibulatkan ke atas: sisa 3 jam tetap ditampilkan "sisa 1 hari"
            'sisa_hari' => $aktif ? (int) ceil(now()->diffInSeconds($distribusi->berlaku_sampai) / 86400) : 0,
        ];
    }
}
