<?php

namespace App\Models;

use Database\Factories\PemberianAksesFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

// Kewenangan satu divisi menerima kolom satu paket (FR-050). Recurring: setiap dataset
// yang terbit; sekali: satu dataset tertentu. Tidak dihapus; dicabut atau selesai.
class PemberianAkses extends Model
{
    /** @use HasFactory<PemberianAksesFactory> */
    use HasFactory, HasUuids;

    protected $table = 'pemberian_akses';

    // Status & data pencabutan hanya diubah lewat aksi cabut/tarik, bukan dari input
    protected $fillable = ['divisi_id', 'paket_kolom_id', 'mode', 'dataset_id', 'catatan', 'diberikan_oleh', 'filter_baris', 'permintaan_data_id'];

    protected function casts(): array
    {
        return ['dicabut_pada' => 'datetime', 'filter_baris' => 'array'];
    }

    // Permintaan PIC yang menghasilkan akses ini (FR-124), bila ada
    public function permintaan(): BelongsTo
    {
        return $this->belongsTo(PermintaanData::class, 'permintaan_data_id');
    }

    public function divisi(): BelongsTo
    {
        return $this->belongsTo(Divisi::class);
    }

    public function paketKolom(): BelongsTo
    {
        return $this->belongsTo(PaketKolom::class);
    }

    // Hanya untuk mode sekali
    public function dataset(): BelongsTo
    {
        return $this->belongsTo(Dataset::class);
    }

    public function pemberi(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diberikan_oleh');
    }

    public function pencabut(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dicabut_oleh');
    }

    public function distribusi(): HasMany
    {
        return $this->hasMany(Distribusi::class);
    }

    // Distribusi paling baru, apa pun statusnya, untuk kolom Masa Berlaku
    public function distribusiTerbaru(): HasOne
    {
        return $this->hasOne(Distribusi::class)->orderByDesc('tersedia_pada');
    }

    // Distribusi yang masih bisa diunduh saat ini (yang berlaku paling lama). Bukan ofMany():
    // itu memakai MAX(id) sebagai pemecah seri, dan PostgreSQL tidak punya MAX untuk uuid.
    public function distribusiAktif(): HasOne
    {
        return $this->hasOne(Distribusi::class)
            ->where('status', 'aktif')
            ->where('berlaku_sampai', '>', now())
            ->orderByDesc('berlaku_sampai');
    }
}
