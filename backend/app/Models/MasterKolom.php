<?php

namespace App\Models;

use Database\Factories\MasterKolomFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

// Kolom resmi satu jenis data (FR-020; v3: milik satu lembar). Tidak pernah dihapus, hanya dinonaktifkan.
class MasterKolom extends Model
{
    /** @use HasFactory<MasterKolomFactory> */
    use HasFactory;

    protected $table = 'master_kolom';

    // kode & is_kunci sengaja tidak ada: kode dibuat sekali dan tidak berubah (BR-020),
    // kolom kunci (NIP) hanya ditetapkan oleh seeder
    // Sama dengan CHECK di database dan utils/kategoriKolom.js di frontend
    public const KATEGORI = ['alamat_kontak', 'data_pribadi', 'data_tambahan', 'disiplin', 'identitas_organisasi', 'jenjang_posisi', 'metadata', 'payroll', 'riwayat_kepegawaian', 'struktur_organisasi', 'lainnya'];

    protected $fillable = ['nama', 'klasifikasi', 'tipe_data', 'kategori', 'urutan', 'is_active', 'keterangan', 'klasifikasi_ditinjau', 'dapat_difilter'];

    // v3: kolom tanpa lembar (mis. dari seeder/factory lama) menjadi milik lembar utama
    protected static function booted(): void
    {
        static::creating(function (MasterKolom $kolom) {
            $kolom->lembar_id ??= Lembar::utamaId();
        });
        // Kolom NIP data pokok (is_kunci, dari seeder) adalah kunci pegawai lembar utama
        static::saved(function (MasterKolom $kolom) {
            if ($kolom->is_kunci) {
                Lembar::whereKey($kolom->lembar_id)->where('is_utama', true)->whereNull('kolom_kunci_id')->update(['kolom_kunci_id' => $kolom->id]);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'urutan' => 'integer',
            'lembar_id' => 'integer',
            'is_kunci' => 'boolean',
            'is_active' => 'boolean',
            'klasifikasi_ditinjau' => 'boolean',
            'dapat_difilter' => 'boolean',
        ];
    }

    public function lembar(): BelongsTo
    {
        return $this->belongsTo(Lembar::class);
    }

    public function alias(): HasMany
    {
        return $this->hasMany(MasterKolomAlias::class);
    }

    // Dataset tempat kolom ini dibuat lewat keputusan "kolom baru" (FR-041)
    public function datasetAsal(): BelongsTo
    {
        return $this->belongsTo(Dataset::class, 'dibuat_dari_dataset_id');
    }

    public function paket(): BelongsToMany
    {
        return $this->belongsToMany(PaketKolom::class, 'paket_kolom_isi', 'master_kolom_id', 'paket_kolom_id');
    }

    // Kode unik dari nama, mis. "Birth date" → birth_date, "Org.unit" → orgunit.
    // Bila sudah dipakai kolom lain, ditambah _2, _3, dst. Kolom lembar selain utama diawali
    // kode lembarnya (riwayat_diklat__nip), agar kode tetap unik global & terbaca asalnya (v3).
    public static function kodeUnikDari(string $nama, ?Lembar $lembar = null): string
    {
        $awalan = $lembar && ! $lembar->is_utama ? "{$lembar->kode}__" : '';
        $dasar = $awalan.(Str::limit(Str::slug($nama, '_'), 70 - strlen($awalan), '') ?: 'kolom');
        $kode = $dasar;

        for ($nomor = 2; static::where('kode', $kode)->exists(); $nomor++) {
            $kode = "{$dasar}_{$nomor}";
        }

        return $kode;
    }
}
