<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// Teks pernyataan kerahasiaan berversi (FR-062). Tidak dapat diubah atau dihapus;
// perubahan redaksi = versi baru, versi lama dinonaktifkan (BR-057).
class PernyataanTemplate extends Model
{
    use HasUuids;

    const UPDATED_AT = null;

    protected $table = 'pernyataan_template';

    protected $fillable = ['versi', 'isi_id', 'isi_en', 'is_active', 'dibuat_oleh'];

    protected function casts(): array
    {
        return [
            'versi' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    // Satu-satunya perubahan yang diizinkan: menonaktifkan versi aktif.
    // Database juga menolak perubahan lain lewat trigger.
    protected static function booted(): void
    {
        static::updating(fn (PernyataanTemplate $template) => array_keys($template->getDirty()) === ['is_active']
            && $template->getOriginal('is_active') === true
            && $template->is_active === false);
        static::deleting(fn () => false);
    }

    public static function aktif(): ?self
    {
        return static::where('is_active', true)->first();
    }

    // Teks sesuai bahasa yang ditampilkan ke pengguna
    public function isi(string $bahasa): string
    {
        return $bahasa === 'en' ? $this->isi_en : $this->isi_id;
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh');
    }

    // Bukti unduhan yang menyetujui versi ini
    public function unduhan(): HasMany
    {
        return $this->hasMany(PernyataanUnduhan::class);
    }
}
