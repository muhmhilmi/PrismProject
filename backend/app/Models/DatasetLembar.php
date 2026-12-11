<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// Satu sheet di file unggahan dan pemetaannya ke jenis data (v3)
class DatasetLembar extends Model
{
    protected $table = 'dataset_lembar';

    public $timestamps = false;

    protected $fillable = ['dataset_id', 'posisi', 'nama_sheet', 'status_pemetaan', 'lembar_id'];

    protected function casts(): array
    {
        return ['posisi' => 'integer', 'jumlah_baris' => 'integer', 'ringkasan_validasi' => 'array', 'kolom_hilang' => 'array'];
    }

    public function dataset(): BelongsTo
    {
        return $this->belongsTo(Dataset::class);
    }

    public function lembar(): BelongsTo
    {
        return $this->belongsTo(Lembar::class);
    }

    public function kolom(): HasMany
    {
        return $this->hasMany(DatasetKolom::class)->orderBy('posisi');
    }

    // Sheet yang isinya diimpor (bukan diabaikan / nonaktif)
    public function diimpor(): bool
    {
        return $this->lembar_id !== null && in_array($this->status_pemetaan, ['dikenal', 'lembar_baru', 'alias'], true);
    }
}
