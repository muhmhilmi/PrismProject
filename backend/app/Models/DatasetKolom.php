<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Satu header file dataset dan pemetaannya ke Master Kolom (FR-040, FR-041)
class DatasetKolom extends Model
{
    protected $table = 'dataset_kolom';

    public $timestamps = false;

    protected $fillable = ['dataset_id', 'dataset_lembar_id', 'posisi', 'header_asli', 'status_pemetaan', 'master_kolom_id'];

    // v3: header tanpa sheet (penulisan lama, factory) menjadi milik sheet pertama data pokok
    protected static function booted(): void
    {
        static::creating(function (DatasetKolom $kolom) {
            $kolom->dataset_lembar_id ??= DatasetLembar::firstOrCreate(
                ['dataset_id' => $kolom->dataset_id, 'posisi' => 1],
                ['nama_sheet' => 'Sheet1', 'status_pemetaan' => 'dikenal', 'lembar_id' => Lembar::utamaId()],
            )->id;
        });
    }

    protected function casts(): array
    {
        return ['posisi' => 'integer'];
    }

    public function dataset(): BelongsTo
    {
        return $this->belongsTo(Dataset::class);
    }

    public function datasetLembar(): BelongsTo
    {
        return $this->belongsTo(DatasetLembar::class);
    }

    public function masterKolom(): BelongsTo
    {
        return $this->belongsTo(MasterKolom::class);
    }
}
