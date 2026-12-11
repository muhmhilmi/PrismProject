<?php

namespace Database\Factories;

use App\Models\Divisi;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            // Default: PIC aktif dengan divisinya sendiri (BR-011)
            'role' => 'pic_divisi',
            'divisi_id' => Divisi::factory(),
            'is_active' => true,
            // Sudah pernah ganti password; pakai wajibGantiPassword() untuk akun baru/reset
            'must_change_password' => false,
        ];
    }

    // Akun baru dibuat atau di-reset Admin HR: wajib ganti password (BR-015)
    public function wajibGantiPassword(): static
    {
        return $this->state(fn (array $attributes) => [
            'must_change_password' => true,
        ]);
    }

    public function adminHr(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => 'admin_hr',
            'divisi_id' => null,
        ]);
    }

    public function pimpinan(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => 'pimpinan',
            'divisi_id' => null,
        ]);
    }

    // PIC untuk divisi tertentu, mis. User::factory()->pic($divisi)->create()
    public function pic(Divisi $divisi): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => 'pic_divisi',
            'divisi_id' => $divisi->id,
        ]);
    }

    public function nonaktif(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
