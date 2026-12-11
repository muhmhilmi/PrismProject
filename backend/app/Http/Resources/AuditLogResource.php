<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// Satu baris audit untuk penampil audit log (API-080). user null = aktor sistem/anonim.
class AuditLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'created_at' => $this->created_at,
            'user' => $this->user ? ['id' => $this->user->id, 'name' => $this->user->name, 'email' => $this->user->email] : null,
            'action' => $this->action,
            'object_type' => $this->object_type,
            'object_id' => $this->object_id,
            'metadata' => $this->metadata,
            'ip_address' => $this->ip_address,
        ];
    }
}
