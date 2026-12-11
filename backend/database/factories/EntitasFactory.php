<?php

namespace Database\Factories;

use App\Models\Entitas;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Entitas>
 */
class EntitasFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nama' => fake()->unique()->company(),
        ];
    }

    // Satu-satunya entitas di v1; DivisiController mencarinya dengan nama ini
    public function plnPusat(): static
    {
        return $this->state(fn (array $attributes) => [
            'nama' => 'PLN Pusat',
        ]);
    }
}
