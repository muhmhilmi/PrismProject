<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\DivisiFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Divisi extends Model
{
    /** @use HasFactory<DivisiFactory> */
    use HasFactory, HasUuids;

    protected $table = 'divisi';

    protected $fillable = ['kode', 'nama', 'entitas_id', 'direktorat_id', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function entitas(): BelongsTo
    {
        return $this->belongsTo(Entitas::class);
    }

    public function riwayat(): HasMany
    {
        return $this->hasMany(DivisiRiwayat::class)->latest('berlaku_mulai');
    }

    // Nama yang berlaku pada waktu tertentu, agar log lama tampil dengan nama
    // saat itu (BR-006). Perubahan nama pertama sesudah $waktu menyimpan nama
    // lama yang masih berlaku pada $waktu; bila tidak ada, nama sekarang.
    public function namaPada(CarbonInterface $waktu): string
    {
        // Riwayat yang sudah di-eager-load dipakai langsung agar daftar panjang tidak N+1
        $perubahanBerikutnya = $this->relationLoaded('riwayat')
            ? $this->riwayat->sortBy('berlaku_mulai')->first(fn (DivisiRiwayat $r) => $r->berlaku_mulai->gt($waktu))
            : $this->riwayat()
                ->reorder('berlaku_mulai')
                ->where('berlaku_mulai', '>', $waktu)
                ->first();

        return $perubahanBerikutnya?->nama_lama ?? $this->nama;
    }
}
