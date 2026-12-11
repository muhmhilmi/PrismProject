<?php

namespace App\Models;

use App\Services\HeaderMatcher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Nama header lain/lama yang dikenali sebagai kolom resmi (FR-021)
class MasterKolomAlias extends Model
{
    const UPDATED_AT = null;

    protected $table = 'master_kolom_alias';

    protected $fillable = ['master_kolom_id', 'lembar_id', 'nama', 'sumber'];

    // nama_normal selalu dihitung dari nama, tidak pernah diisi manual, agar
    // pencocokan header konsisten (BR-021)
    protected static function booted(): void
    {
        static::saving(function (MasterKolomAlias $alias) {
            $alias->nama_normal = HeaderMatcher::normalisasi($alias->nama);
            // v3: alias unik per lembar, mengikuti lembar kolomnya
            $alias->lembar_id ??= MasterKolom::whereKey($alias->master_kolom_id)->value('lembar_id');
        });
    }

    public function masterKolom(): BelongsTo
    {
        return $this->belongsTo(MasterKolom::class);
    }
}
