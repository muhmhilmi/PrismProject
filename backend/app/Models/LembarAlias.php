<?php

namespace App\Models;

use App\Services\HeaderMatcher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Nama sheet yang dikenali sebagai satu jenis data (v3), seperti alias kolom (FR-021)
class LembarAlias extends Model
{
    const UPDATED_AT = null;

    protected $table = 'lembar_alias';

    protected $fillable = ['lembar_id', 'nama', 'sumber'];

    protected static function booted(): void
    {
        static::saving(function (LembarAlias $alias) {
            $alias->nama_normal = HeaderMatcher::normalisasi($alias->nama);
        });
    }

    public function lembar(): BelongsTo
    {
        return $this->belongsTo(Lembar::class);
    }
}
