<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// Bentuk data template pernyataan (API-061, API-064)
class PernyataanTemplateResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'versi' => $this->versi,
            'is_active' => $this->is_active,
            'isi_id' => $this->isi_id,
            'isi_en' => $this->isi_en,
            'dibuat_oleh' => $this->whenLoaded('pembuat', fn () => $this->pembuat ? ['id' => $this->pembuat->id, 'name' => $this->pembuat->name] : null),
            'created_at' => $this->created_at,
            'jumlah_dipakai' => $this->whenHas('jumlah_dipakai', fn ($n) => (int) $n),
        ];
    }
}
