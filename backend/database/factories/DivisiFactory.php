<?php

namespace Database\Factories;

use App\Models\Divisi;
use App\Models\Entitas;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Divisi>
 */
class DivisiFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'kode' => null,
            // Format sama dengan data asli: huruf besar, diawali "DIVISI"
            'nama' => 'DIVISI '.mb_strtoupper(fake()->unique()->words(3, true)),
            'entitas_id' => Entitas::factory(),
            'is_active' => true,
        ];
    }

    public function nonaktif(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }
}
