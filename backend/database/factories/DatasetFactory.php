<?php

namespace Database\Factories;

use App\Models\Dataset;
use App\Models\Lembar;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Dataset>
 */
class DatasetFactory extends Factory
{
    /**
     * Default: draft yang baru diunggah, file sementara masih ada.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        // Periode berbeda per dataset agar tidak bentrok dengan aturan satu terbit per periode
        $periode = CarbonImmutable::create(2020)->addMonths(fake()->unique()->numberBetween(0, 239));
        $id = (string) Str::uuid();

        return [
            'id' => $id,
            'judul' => 'Data Pegawai '.$periode->translatedFormat('F Y'),
            'periode' => $periode,
            'status' => 'draft',
            'nama_file_asli' => 'data-pegawai-'.$periode->format('Y-m').'.xlsx',
            'ukuran_file' => fake()->numberBetween(100_000, 5_000_000),
            'hash_file' => hash('sha256', $id),
            'path_file_sementara' => "unggahan/{$id}.xlsx",
            'diunggah_oleh' => User::factory()->adminHr(),
        ];
    }

    // Sudah diimpor, menunggu diterbitkan
    public function siap(int $jumlahBaris = 3): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'siap',
            'jumlah_baris' => $jumlahBaris,
            // Bentuk sama dengan RingkasanValidasi::hasil()
            'ringkasan_validasi' => [
                'jumlah_baris' => $jumlahBaris,
                'baris_kosong_dilewati' => 0,
                'nip_kosong' => ['jumlah' => 0, 'baris' => []],
                'nip_duplikat' => ['jumlah' => 0, 'contoh' => []],
                'tanggal_tidak_valid' => [],
                'angka_presisi_hilang' => [],
            ],
            'kolom_hilang' => [],
            'diimpor_pada' => now(),
            // v5: dataset pabrik berisi data pokok
            'lembar_acuan_id' => fn () => Lembar::utamaId(),
        ]);
    }

    // File sementara sudah dihapus saat terbit
    public function terbit(int $jumlahBaris = 3): static
    {
        return $this->siap($jumlahBaris)->state(fn (array $attributes) => [
            'status' => 'terbit',
            'path_file_sementara' => null,
            'diterbitkan_oleh' => fn (array $isi) => $isi['diunggah_oleh'],
            'diterbitkan_pada' => now(),
        ]);
    }

    public function ditarik(): static
    {
        return $this->terbit()->state(fn (array $attributes) => [
            'status' => 'ditarik',
            'ditutup_oleh' => fn (array $isi) => $isi['diunggah_oleh'],
            'ditutup_pada' => now(),
            'alasan_tutup' => 'Data salah unggah, diganti file perbaikan.',
        ]);
    }

    public function dibatalkan(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'dibatalkan',
            'path_file_sementara' => null,
            'ditutup_oleh' => fn (array $isi) => $isi['diunggah_oleh'],
            'ditutup_pada' => now(),
        ]);
    }
}
