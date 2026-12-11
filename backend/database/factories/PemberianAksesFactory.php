<?php

namespace Database\Factories;

use App\Models\Dataset;
use App\Models\Divisi;
use App\Models\PaketKolom;
use App\Models\PemberianAkses;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PemberianAkses>
 */
class PemberianAksesFactory extends Factory
{
    /**
     * Default: recurring aktif.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'divisi_id' => Divisi::factory(),
            'paket_kolom_id' => PaketKolom::factory(),
            'mode' => 'recurring',
            'dataset_id' => null,
            'status' => 'aktif',
            'diberikan_oleh' => User::factory()->adminHr(),
        ];
    }

    // Untuk satu dataset terbit saja (BR-041)
    public function sekali(?Dataset $dataset = null): static
    {
        return $this->state(fn (array $attributes) => [
            'mode' => 'sekali',
            'dataset_id' => $dataset?->id ?? Dataset::factory()->terbit(),
        ]);
    }

    public function dicabut(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'dicabut',
            'dicabut_oleh' => fn (array $isi) => $isi['diberikan_oleh'],
            'dicabut_pada' => now(),
            'alasan_cabut' => 'Divisi tidak lagi membutuhkan data ini.',
        ]);
    }
}
