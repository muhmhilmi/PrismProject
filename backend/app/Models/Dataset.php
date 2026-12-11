<?php

namespace App\Models;

use App\Exceptions\BusinessRuleException;
use Database\Factories\DatasetFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\QueryException;

// Satu file Excel untuk satu periode (FR-040…046). v5: tidak harus berisi data pegawai; jenis data
// yang mewakilinya ada di lembar_acuan_id (data pokok bila ada).
// Status: draft → siap → terbit → ditarik, atau draft/siap → dibatalkan (PRD 13.1).
class Dataset extends Model
{
    /** @use HasFactory<DatasetFactory> */
    use HasFactory, HasUuids;

    protected $table = 'dataset';

    // Status, hasil impor, dan data terbit/tutup sengaja tidak fillable:
    // hanya diubah lewat transisi status, bukan dari input request
    protected $fillable = ['judul', 'periode', 'nama_file_asli', 'ukuran_file', 'hash_file', 'path_file_sementara', 'diunggah_oleh'];

    protected function casts(): array
    {
        return [
            'periode' => 'date',
            'ukuran_file' => 'integer',
            'jumlah_baris' => 'integer',
            'ringkasan_validasi' => 'array',
            'kolom_hilang' => 'array',
            'diimpor_pada' => 'datetime',
            'diterbitkan_pada' => 'datetime',
            'ditutup_pada' => 'datetime',
            'kualitas' => 'array',
            'kualitas_dikonfirmasi_pada' => 'datetime',
            'data_dimusnahkan_pada' => 'datetime',
            'impor_galat' => 'array',
            'lembar_acuan_id' => 'integer',
        ];
    }

    // Kunci baris dataset untuk transisi status (PRD 13.1). Dipanggil di dalam
    // transaksi. NOWAIT: request kedua (double click, impor yang masih berjalan)
    // langsung ditolak, tidak menunggu.
    public static function kunci(string $id, array $statusBoleh): self
    {
        try {
            $dataset = static::whereKey($id)->lock('for update nowait')->firstOrFail();
        } catch (QueryException $e) {
            // 55P03: baris sedang dikunci proses lain
            throw $e->getCode() === '55P03' ? new BusinessRuleException('SEDANG_DIPROSES') : $e;
        }

        if (! in_array($dataset->status, $statusBoleh, true)) {
            throw new BusinessRuleException('STATUS_TIDAK_SESUAI');
        }

        return $dataset;
    }

    public function lembarAcuan(): BelongsTo
    {
        return $this->belongsTo(Lembar::class, 'lembar_acuan_id');
    }

    // v5: jenis data yang diimpor (untuk daftar dataset: "Data Pegawai", "LHKPN", …)
    public function jenisData(): BelongsToMany
    {
        return $this->belongsToMany(Lembar::class, 'dataset_lembar', 'dataset_id', 'lembar_id')
            ->wherePivotIn('status_pemetaan', ['dikenal', 'lembar_baru', 'alias'])
            ->orderByDesc('lembar.is_utama')->orderBy('lembar.urutan');
    }

    // v5: dataset yang berisi data pokok pegawai
    public function scopeBerisiDataPokok($query)
    {
        return $query->where('lembar_acuan_id', Lembar::utamaId());
    }

    /**
     * v5: dataset data pokok terbit terbaru, untuk pilihan nilai syarat & hitungan pegawai.
     * $sampai = periode maksimum (mis. periode file LHKPN yang sedang disaring).
     */
    public static function pokokTerbaru(?string $sampai = null): ?self
    {
        return static::berisiDataPokok()->where('status', 'terbit')->whereNull('data_dimusnahkan_pada')
            ->when($sampai, fn ($q) => $q->where('periode', '<=', $sampai))
            ->orderByDesc('periode')->orderByDesc('diterbitkan_pada')->first();
    }

    /**
     * v5: jenis data yang benar-benar diimpor dari file ini. Dataset lama tanpa catatan sheet
     * dianggap berisi data acuannya (data pokok).
     *
     * @return array<int, int>
     */
    public function jenisDataDiimpor(): array
    {
        $ids = $this->lembar()->whereNotNull('lembar_id')->whereIn('status_pemetaan', ['dikenal', 'lembar_baru', 'alias'])
            ->pluck('lembar_id')->map(fn ($id) => (int) $id)->unique()->values()->all();

        return $ids ?: [$this->lembar_acuan_id ?? Lembar::utamaId()];
    }

    // Header file urut sheet lalu posisi
    public function kolom(): HasMany
    {
        return $this->hasMany(DatasetKolom::class)->orderBy('dataset_lembar_id')->orderBy('posisi');
    }

    // v3: sheet di file urut posisi
    public function lembar(): HasMany
    {
        return $this->hasMany(DatasetLembar::class)->orderBy('posisi');
    }

    public function baris(): HasMany
    {
        return $this->hasMany(DatasetBaris::class);
    }

    public function distribusi(): HasMany
    {
        return $this->hasMany(Distribusi::class);
    }

    public function pengunggah(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diunggah_oleh');
    }

    public function penerbit(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diterbitkan_oleh');
    }

    public function penutup(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ditutup_oleh');
    }

    public function pengonfirmasiKualitas(): BelongsTo
    {
        return $this->belongsTo(User::class, 'kualitas_dikonfirmasi_oleh');
    }

    // FR-111: ada temuan kualitas tingkat kritis yang belum dikonfirmasi Admin HR
    public function perluKonfirmasiKualitas(): bool
    {
        return collect($this->kualitas['temuan'] ?? [])->contains('tingkat', 'kritis')
            && $this->kualitas_dikonfirmasi_pada === null;
    }
}
