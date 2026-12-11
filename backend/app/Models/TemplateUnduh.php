<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Konfigurasi unduh tersimpan milik satu PIC (FR-152): kolom & filter pilihan. Setiap kali dipakai,
// kewenangan tetap diperiksa ulang terhadap paket kolom saat itu (BR-152).
class TemplateUnduh extends Model
{
    protected $table = 'template_unduh';

    protected $fillable = ['user_id', 'nama', 'kolom', 'filter'];

    protected function casts(): array
    {
        return ['kolom' => 'array', 'filter' => 'array'];
    }
}
