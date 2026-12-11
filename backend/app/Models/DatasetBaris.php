<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Satu baris pegawai dari file dataset (FR-042). data berkunci master_kolom.kode,
// hanya berisi kolom yang diimpor; nilai teks disimpan apa adanya (NIP "00123").
class DatasetBaris extends Model
{
    protected $table = 'dataset_baris';

    public $timestamps = false;

    protected $fillable = ['dataset_id', 'lembar_id', 'nomor_baris', 'nip', 'data'];

    protected function casts(): array
    {
        return [
            'nomor_baris' => 'integer',
            'data' => 'array',
        ];
    }

    public function dataset(): BelongsTo
    {
        return $this->belongsTo(Dataset::class);
    }
}
