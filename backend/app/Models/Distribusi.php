<?php

namespace App\Models;

use Database\Factories\DistribusiFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// Hak unduh konkret satu divisi atas satu dataset dengan satu paket, berlaku 7 hari
// (BR-050). Status tersimpan bisa tertinggal dari waktu (scheduler belum jalan), jadi
// keputusan "masih berlaku" selalu memakai status efektif (BR-052).
class Distribusi extends Model
{
    /** @use HasFactory<DistribusiFactory> */
    use HasFactory, HasUuids;

    protected $table = 'distribusi';

    // Status hanya diubah oleh kedaluwarsa/cabut/tarik, bukan dari input
    protected $fillable = ['pemberian_akses_id', 'dataset_id', 'divisi_id', 'paket_kolom_id', 'tersedia_pada', 'berlaku_sampai'];

    protected function casts(): array
    {
        return [
            'tersedia_pada' => 'datetime',
            'berlaku_sampai' => 'datetime',
            'status_berubah_pada' => 'datetime',
        ];
    }

    // aktif hanya bila status aktif DAN masa berlaku belum lewat; aktif yang lewat waktu = kedaluwarsa
    protected function statusEfektif(): Attribute
    {
        return Attribute::get(fn () => $this->status === 'aktif' && $this->berlaku_sampai->isPast() ? 'kedaluwarsa' : $this->status);
    }

    // Distribusi yang benar-benar masih bisa diunduh saat ini
    public function scopeAktifEfektif(Builder $query): void
    {
        $query->where('status', 'aktif')->where('berlaku_sampai', '>', now());
    }

    // Filter berdasarkan status efektif (API-053): aktif / kedaluwarsa / dicabut
    public function scopeBerstatusEfektif(Builder $query, string $status): void
    {
        match ($status) {
            'aktif' => $query->aktifEfektif(),
            'kedaluwarsa' => $query->where(fn (Builder $q) => $q->where('status', 'kedaluwarsa')
                ->orWhere(fn (Builder $q) => $q->where('status', 'aktif')->where('berlaku_sampai', '<=', now()))),
            default => $query->where('status', $status),
        };
    }

    // Bukti unduhan dari distribusi ini
    public function unduhan(): HasMany
    {
        return $this->hasMany(PernyataanUnduhan::class);
    }

    public function pemberianAkses(): BelongsTo
    {
        return $this->belongsTo(PemberianAkses::class);
    }

    public function dataset(): BelongsTo
    {
        return $this->belongsTo(Dataset::class);
    }

    public function divisi(): BelongsTo
    {
        return $this->belongsTo(Divisi::class);
    }

    public function paketKolom(): BelongsTo
    {
        return $this->belongsTo(PaketKolom::class);
    }
}
