<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

// Prosedur darurat bila Admin HR lupa password (EC-38). Aplikasi tidak punya
// "lupa password" via email, jadi pemulihan dilakukan admin server lewat command ini.
// Password diketik di prompt tersembunyi, bukan argumen, agar tidak tersimpan di
// riwayat shell.
#[Signature('prism:reset-admin {email : Email akun Admin HR yang lupa password}')]
#[Description('Darurat: set password sementara untuk akun Admin HR (wajib diganti saat login)')]
class ResetAdmin extends Command
{
    public function handle(): int
    {
        $email = mb_strtolower(trim($this->argument('email')));
        $admin = User::where('email', $email)->first();

        if (! $admin || $admin->role !== 'admin_hr') {
            $this->error("Tidak ada akun Admin HR dengan email {$email}.");

            return self::FAILURE;
        }

        if (! $admin->is_active) {
            $this->error("Akun {$email} tidak aktif. Aktifkan dulu lewat Admin HR lain.");

            return self::FAILURE;
        }

        $password = (string) $this->secret('Password sementara baru (min. 12 karakter, huruf & angka)');
        $ulangi = (string) $this->secret('Ulangi password sementara');

        $validator = Validator::make(
            ['password' => $password, 'password_confirmation' => $ulangi],
            ['password' => ['required', 'confirmed', Password::defaults()]],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $pesan) {
                $this->error($pesan);
            }

            return self::FAILURE;
        }

        DB::transaction(function () use ($admin, $password) {
            $admin->password = $password;
            $admin->must_change_password = true;
            $admin->save();

            // BR-018: sesi lama berakhir
            DB::table('sessions')->where('user_id', $admin->id)->delete();

            AuditLog::recordSystem('password_direset', $admin, ['melalui' => 'prism:reset-admin']);
        });

        $this->info("Password {$email} berhasil di-reset. Admin wajib menggantinya saat login berikutnya.");

        return self::SUCCESS;
    }
}
