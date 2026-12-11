<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// Bentuk data user yang boleh keluar dari API (API-010). Daftar field ditulis
// eksplisit agar password/token tidak pernah ikut terkirim.
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role,
            'is_active' => $this->is_active,
            'must_change_password' => $this->must_change_password,
            'last_login_at' => $this->last_login_at,
            'divisi' => $this->divisi ? ['id' => $this->divisi->id, 'nama' => $this->divisi->nama] : null,
            'created_at' => $this->created_at,
        ];
    }
}
