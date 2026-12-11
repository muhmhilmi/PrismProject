<?php

namespace App\Http\Resources;

use App\Models\Lembar;
use App\Services\DistribusiService;
use App\Services\PemeriksaKualitas;
use App\Services\ProgresImpor;
use App\Services\SaranPemetaan;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection as SupportCollection;

// Bentuk data dataset (API-040…042). Tidak pernah memuat isi baris pegawai.
// Detail (pemetaan, ringkasan validasi) hanya bila relasi kolom dimuat. v3: per sheet di "lembar".
class DatasetResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'judul' => $this->judul,
            'periode' => $this->periode->format('Y-m'),
            'status' => $this->status,
            'nama_file_asli' => $this->nama_file_asli,
            'ukuran_file' => $this->ukuran_file,
            'jumlah_baris' => $this->jumlah_baris,
            // v5: jenis data di file ini, mis. ["Data Pegawai", "Riwayat Diklat"] atau ["LHKPN"]
            'jenis_data' => $this->whenLoaded('jenisData', fn () => $this->jenisData->pluck('nama')->values()),
            // Kolom sheet data pokok (sama dengan v2); semua sheet ada di "lembar"
            'jumlah_kolom_file' => $this->whenLoaded('kolom', fn () => $this->kolomPokok()->count()),
            'pemetaan' => $this->whenLoaded('kolom', fn () => $this->pemetaan($this->kolomPokok(), $this->relationLoaded('lembar') ? $this->lembar->first(fn ($s) => $s->lembar?->is_utama === true)?->lembar_id : Lembar::utamaId())),
            // v3: setiap sheet di file beserta jenis data & pemetaan kolomnya
            'lembar' => $this->whenLoaded('lembar', fn () => $this->lembar->map(fn ($sheet) => [
                'posisi' => $sheet->posisi,
                'nama_sheet' => $sheet->nama_sheet,
                'status_pemetaan' => $sheet->status_pemetaan,
                'lembar' => $sheet->lembar ? [
                    'id' => $sheet->lembar->id,
                    'kode' => $sheet->lembar->kode,
                    'nama' => $sheet->lembar->nama,
                    'is_utama' => $sheet->lembar->is_utama,
                    'ada_nip' => $sheet->lembar->kolom_kunci_id !== null,
                ] : null,
                'jumlah_baris' => $sheet->jumlah_baris,
                'jumlah_kolom' => $sheet->kolom->count(),
                'kolom_hilang' => array_map(fn (array $kolom) => [
                    'id' => $kolom['master_kolom_id'], 'kode' => $kolom['kode'], 'nama' => $kolom['nama'],
                ], $sheet->kolom_hilang ?? []),
                'ringkasan_validasi' => $this->sensorRingkasan($sheet->ringkasan_validasi, $request),
                'pemetaan' => $this->pemetaan($sheet->kolom, $sheet->lembar_id),
                // v4: sheet baru yang namanya mirip jenis data yang sudah ada (hanya saran)
                'saran_lembar' => $this->status === 'draft' && $sheet->status_pemetaan === 'baru'
                    ? $this->saran()->lembar($sheet->nama_sheet, $this->lembar->pluck('lembar_id')->filter()->all()) : null,
            ])->values()),
            // v3: impor latar — null bila tidak ada impor latar yang antre/berjalan/gagal
            'impor' => $this->impor_status === null ? null : [
                'status' => $this->impor_status,
                'progres' => in_array($this->impor_status, ['antre', 'berjalan'], true) ? app(ProgresImpor::class)->baca($this->id) : null,
                'galat' => $this->impor_galat,
            ],
            'kolom_hilang' => array_map(fn (array $kolom) => [
                'id' => $kolom['master_kolom_id'],
                'kode' => $kolom['kode'],
                'nama' => $kolom['nama'],
            ], $this->kolom_hilang ?? []),
            'ringkasan_validasi' => $this->whenLoaded('kolom', fn () => $this->ringkasanUntuk($request)),
            // Daftar: jumlah divisi yang saat ini bisa mengunduh; detail: rincian per status efektif
            'jumlah_distribusi_aktif' => $this->whenHas('jumlah_distribusi_aktif', fn ($n) => (int) $n),
            // Detail dataset siap: jumlah divisi yang akan menerima saat diterbitkan
            'jumlah_penerima_recurring' => $this->when(
                $this->status === 'siap' && $this->relationLoaded('kolom'),
                fn () => app(DistribusiService::class)->jumlahPenerimaRecurring($this->resource),
            ),
            'distribusi_ringkas' => $this->when(array_key_exists('distribusi_aktif', $this->resource->getAttributes()), fn () => [
                'aktif' => (int) $this->distribusi_aktif,
                'kedaluwarsa' => (int) $this->distribusi_kedaluwarsa,
                'dicabut' => (int) $this->distribusi_dicabut,
            ]),
            'diunggah_oleh' => $this->pengguna('pengunggah'),
            'diimpor_pada' => $this->diimpor_pada,
            'diterbitkan_oleh' => $this->pengguna('penerbit'),
            'diterbitkan_pada' => $this->diterbitkan_pada,
            'ditutup_oleh' => $this->pengguna('penutup'),
            'ditutup_pada' => $this->ditutup_pada,
            'alasan_tutup' => $this->alasan_tutup,
            // FR-110…FR-113
            'kualitas' => $this->kualitas,
            'perlu_konfirmasi_kualitas' => $this->status === 'siap' && $this->resource->perluKonfirmasiKualitas(),
            'kualitas_dikonfirmasi_oleh' => $this->pengguna('pengonfirmasiKualitas'),
            'kualitas_dikonfirmasi_pada' => $this->kualitas_dikonfirmasi_pada,
            'alasan_konfirmasi_kualitas' => $this->alasan_konfirmasi_kualitas,
            'data_dimusnahkan_pada' => $this->data_dimusnahkan_pada,
            'pemisahan_tugas' => (bool) config('prism.pemisahan_tugas'),
            'created_at' => $this->created_at,
        ];
    }

    // Contoh NIP duplikat hanya untuk Admin HR yang memperbaiki file sumber;
    // Pimpinan cukup melihat jumlahnya
    private function ringkasanUntuk(Request $request): ?array
    {
        return $this->sensorRingkasan($this->ringkasan_validasi, $request);
    }

    private function sensorRingkasan(?array $ringkasan, Request $request): ?array
    {
        if (is_array($ringkasan['nip_duplikat'] ?? null) && $request->user()?->role !== 'admin_hr') {
            unset($ringkasan['nip_duplikat']['contoh']);
        }

        return $ringkasan;
    }

    // Kolom sheet data pokok; file lama (satu sheet) = semua kolom
    private function kolomPokok(): Collection
    {
        if (! $this->relationLoaded('lembar')) {
            return $this->kolom;
        }
        $pokok = $this->lembar->first(fn ($sheet) => $sheet->lembar?->is_utama === true);

        return $pokok === null ? new Collection : $this->kolom->where('dataset_lembar_id', $pokok->id)->values();
    }

    private ?SaranPemetaan $saranPemetaan = null;

    private function saran(): SaranPemetaan
    {
        return $this->saranPemetaan ??= new SaranPemetaan;
    }

    private function pemetaan(Collection $kolom, ?int $lembarId = null): SupportCollection
    {
        // v4: header baru yang mirip kolom yang sudah ada di jenis data ini (hanya saat draft)
        $terpakai = $kolom->pluck('master_kolom_id')->filter()->all();
        $saran = fn ($k) => $this->status === 'draft' && $k->status_pemetaan === 'baru' ? $this->saran()->kolom($k->header_asli, $lembarId, $terpakai) : null;

        return $kolom->map(fn ($kolom) => [
            'posisi' => $kolom->posisi,
            'header_asli' => $kolom->header_asli,
            'status_pemetaan' => $kolom->status_pemetaan,
            // FR-110: saran klasifikasi untuk header baru (kolom baru tetap default sensitif)
            'saran_klasifikasi' => $kolom->status_pemetaan === 'baru' ? PemeriksaKualitas::saranKlasifikasi($kolom->header_asli) : null,
            'saran_kolom' => $saran($kolom),
            'master_kolom' => $kolom->masterKolom ? [
                'id' => $kolom->masterKolom->id,
                'kode' => $kolom->masterKolom->kode,
                'nama' => $kolom->masterKolom->nama,
                'klasifikasi' => $kolom->masterKolom->klasifikasi,
            ] : null,
        ])->values();
    }

    private function pengguna(string $relasi): mixed
    {
        return $this->whenLoaded($relasi, fn () => $this->{$relasi}
            ? ['id' => $this->{$relasi}->id, 'name' => $this->{$relasi}->name]
            : null);
    }
}
