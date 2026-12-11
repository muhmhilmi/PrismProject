<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Bukti satu unduhan: siapa, kapan, versi pernyataan yang disetujui, tujuan, kolom,
// dan hash file yang dikirim (FR-061). Append-only (BR-056): model & trigger DB
// menolak perubahan dan penghapusan.
class PernyataanUnduhan extends Model
{
    use HasUuids;

    const UPDATED_AT = null;

    protected $table = 'pernyataan_unduhan';

    protected $fillable = [
        'distribusi_id', 'user_id', 'peran_pengunduh', 'divisi_id', 'divisi_nama', 'dataset_id', 'paket_kolom_id',
        'pernyataan_template_id', 'pernyataan_versi', 'bahasa', 'setuju', 'tujuan_penggunaan', 'kolom_diunduh',
        'jumlah_baris', 'nama_file', 'hash_file', 'ip_address', 'user_agent',
        'filter_baris', 'kolom_disamarkan', 'terenkripsi', 'anomali',
    ];

    protected function casts(): array
    {
        return [
            'setuju' => 'boolean',
            'filter_baris' => 'array',
            'kolom_disamarkan' => 'array',
            'terenkripsi' => 'boolean',
            'anomali' => 'array',
            'kolom_diunduh' => 'array',
            'pernyataan_versi' => 'integer',
            'jumlah_baris' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => false);
        static::deleting(fn () => false);
    }

    public function distribusi(): BelongsTo
    {
        return $this->belongsTo(Distribusi::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function dataset(): BelongsTo
    {
        return $this->belongsTo(Dataset::class);
    }

    public function paketKolom(): BelongsTo
    {
        return $this->belongsTo(PaketKolom::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(PernyataanTemplate::class, 'pernyataan_template_id');
    }
}
