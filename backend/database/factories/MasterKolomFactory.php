<?php

namespace Database\Factories;

use App\Models\MasterKolom;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MasterKolom>
 */
class MasterKolomFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $nama = ucfirst(fake()->unique()->words(2, true));

        return [
            'kode' => MasterKolom::kodeUnikDari($nama),
            'nama' => $nama,
            'klasifikasi' => 'umum',
            'tipe_data' => 'teks',
            'kategori' => 'lainnya',
            'urutan' => fake()->unique()->numberBetween(1, 10000),
            'is_kunci' => false,
            'is_active' => true,
        ];
    }

    public function sensitif(): static
    {
        return $this->state(fn (array $attributes) => ['klasifikasi' => 'sensitif']);
    }

    public function nonaktif(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }
}
