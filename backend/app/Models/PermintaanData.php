<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Permintaan PIC ke Admin HR (FR-120…FR-125): akses baru, perpanjangan, perubahan cakupan, atau
// pencabutan. Status: menunggu → disetujui | ditolak | dibatalkan (final). Tidak pernah dihapus.
class PermintaanData extends Model
{
    use HasUuids;

    protected $table = 'permintaan_data';

    public const JENIS = ['akses_baru', 'perpanjangan', 'perubahan_cakupan', 'pencabutan'];

    // Status & keputusan hanya diubah lewat PermintaanService
    protected $fillable = [
        'jenis', 'user_id', 'divisi_id', 'kebutuhan', 'kriteria', 'kolom_diminta', 'data_diminta', 'mode',
        'dataset_id', 'distribusi_id', 'pemberian_akses_id', 'tujuan',
    ];

    protected function casts(): array
    {
        return [
            'nomor' => 'integer',
            'kriteria' => 'array',
            'kolom_diminta' => 'array',
            'data_diminta' => 'array',
            'keputusan' => 'array',
            'diputuskan_pada' => 'datetime',
        ];
    }

    public function pemohon(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function divisi(): BelongsTo
    {
        return $this->belongsTo(Divisi::class);
    }

    public function dataset(): BelongsTo
    {
        return $this->belongsTo(Dataset::class);
    }

    public function distribusi(): BelongsTo
    {
        return $this->belongsTo(Distribusi::class);
    }

    public function pemberianAkses(): BelongsTo
    {
        return $this->belongsTo(PemberianAkses::class);
    }

    public function hasilPemberianAkses(): BelongsTo
    {
        return $this->belongsTo(PemberianAkses::class, 'hasil_pemberian_akses_id');
    }

    public function pemutus(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diputuskan_oleh');
    }
}
