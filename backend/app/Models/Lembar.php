<?php

namespace App\Models;

use App\Services\HeaderMatcher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Jenis data = satu sheet dalam file Excel bulanan (v3). Dikenali dari nama sheet lewat alias,
 * punya kolom sendiri (master_kolom.lembar_id). Tepat satu lembar utama (data pokok pegawai):
 * syarat pegawai disusun dari kolomnya lalu diteruskan ke lembar lain lewat NIP (kolom_kunci_id).
 */
class Lembar extends Model
{
    protected $table = 'lembar';

    // kode & is_utama tidak fillable: kode dibuat sekali, lembar utama hanya dari migrasi
    protected $fillable = ['nama', 'keterangan', 'urutan', 'is_active'];

    protected function casts(): array
    {
        return ['is_utama' => 'boolean', 'is_active' => 'boolean', 'urutan' => 'integer'];
    }

    public static function utama(): self
    {
        return static::where('is_utama', true)->firstOrFail();
    }

    public static function utamaId(): int
    {
        return (int) static::where('is_utama', true)->value('id');
    }

    public function kolom(): HasMany
    {
        return $this->hasMany(MasterKolom::class);
    }

    public function alias(): HasMany
    {
        return $this->hasMany(LembarAlias::class);
    }

    public function kolomKunci(): BelongsTo
    {
        return $this->belongsTo(MasterKolom::class, 'kolom_kunci_id');
    }

    // Kode unik dari nama sheet, mis. "Riwayat Diklat" → riwayat_diklat
    public static function kodeUnikDari(string $nama): string
    {
        $dasar = Str::limit(Str::slug($nama, '_'), 50, '') ?: 'lembar';
        $kode = $dasar;
        for ($nomor = 2; static::where('kode', $kode)->exists(); $nomor++) {
            $kode = "{$dasar}_{$nomor}";
        }

        return $kode;
    }

    // Lembar dari nama sheet (lewat alias), null bila belum dikenal
    public static function dariNamaSheet(string $nama): ?self
    {
        return LembarAlias::with('lembar')->where('nama_normal', HeaderMatcher::normalisasi($nama))->first()?->lembar;
    }
}
