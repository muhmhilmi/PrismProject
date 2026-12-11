<?php

namespace Database\Factories;

use App\Models\Dataset;
use App\Models\Distribusi;
use App\Models\PemberianAkses;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Distribusi>
 */
class DistribusiFactory extends Factory
{
    /**
     * Default: aktif, baru tersedia, berlaku 7 hari. Divisi & paket mengikuti pemberian aksesnya.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'pemberian_akses_id' => PemberianAkses::factory(),
            'dataset_id' => Dataset::factory()->terbit(),
            'divisi_id' => fn (array $isi) => PemberianAkses::find($isi['pemberian_akses_id'])->divisi_id,
            'paket_kolom_id' => fn (array $isi) => PemberianAkses::find($isi['pemberian_akses_id'])->paket_kolom_id,
            'tersedia_pada' => now(),
            'berlaku_sampai' => now()->addDays(config('prism.masa_berlaku_hari')),
            'status' => 'aktif',
        ];
    }

    // Status masih aktif tetapi masa berlakunya sudah lewat (scheduler belum menandai)
    public function lewatWaktu(): static
    {
        return $this->state(fn (array $attributes) => [
            'tersedia_pada' => now()->subDays(8),
            'berlaku_sampai' => now()->subDay(),
        ]);
    }

    public function kedaluwarsa(): static
    {
        return $this->lewatWaktu()->state(fn (array $attributes) => [
            'status' => 'kedaluwarsa',
            'status_berubah_pada' => now(),
        ]);
    }

    public function dicabut(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'dicabut',
            'status_berubah_pada' => now(),
        ]);
    }
}
