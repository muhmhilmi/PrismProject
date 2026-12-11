<?php

namespace App\Models;

use App\Services\KamusNormal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Kamus istilah penafsir permintaan (FR-122). Dua jenis: sinonim (frasa → teks pengganti,
// mis. "manager" → "manajemen") atau pemetaan (frasa → kolom + nilai, mis. hasil koreksi Admin).
class KamusSinonim extends Model
{
    protected $table = 'kamus_sinonim';

    protected $fillable = ['frasa', 'frasa_normal', 'ganti', 'master_kolom_id', 'nilai', 'sumber', 'dibuat_oleh'];

    public function kolom(): BelongsTo
    {
        return $this->belongsTo(MasterKolom::class, 'master_kolom_id');
    }

    public static function normalisasi(string $teks): string
    {
        return KamusNormal::teks($teks);
    }
}
