<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        // Email disimpan huruf kecil agar cocok dengan login (BR-010)
        $email = mb_strtolower(trim((string) env('PRISM_ADMIN_EMAIL')));
        $password = env('PRISM_ADMIN_PASSWORD');

        if (! $email || ! $password) {
            $this->command->error('Isi PRISM_ADMIN_EMAIL dan PRISM_ADMIN_PASSWORD di file .env terlebih dahulu.');

            return;
        }

        // Admin baru otomatis must_change_password = true (default kolom di database),
        // jadi wajib mengganti password dari .env saat login pertama (A-17).
        // Admin yang sudah ada tidak diubah.
        User::firstOrCreate(
            ['email' => $email],
            [
                'name' => 'Admin HR',
                'password' => $password, // otomatis di-hash oleh model User
                'role' => 'admin_hr',
                'is_active' => true,
            ]
        );
    }
}
