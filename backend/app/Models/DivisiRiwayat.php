<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DivisiRiwayat extends Model
{
    protected $table = 'divisi_riwayat';

    protected $fillable = ['divisi_id', 'nama_lama', 'nama_baru', 'diubah_oleh', 'berlaku_mulai'];

    protected function casts(): array
    {
        return ['berlaku_mulai' => 'datetime'];
    }

    public function pengubah(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diubah_oleh');
    }
}
