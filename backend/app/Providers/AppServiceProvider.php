<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Objek tunggal dikirim langsung tanpa bungkus {"data": ...}, sama seperti
        // endpoint yang sudah ada (PRD 14.1)
        JsonResource::withoutWrapping();

        // BR-014: aturan password yang sama untuk tambah akun, reset, dan ganti
        // password. Dipakai lewat Password::defaults().
        Password::defaults(fn () => Password::min(12)->letters()->numbers());

        // BR-017: 5 percobaan/menit untuk satu email dari satu IP (cegah tebak
        // password satu akun) dan 20/menit per IP (cegah coba banyak akun)
        RateLimiter::for('login', function (Request $request) {
            $email = mb_strtolower((string) $request->input('email'));

            return [
                Limit::perMinute(5)->by('email:'.$email.'|'.$request->ip()),
                Limit::perMinute(20)->by('ip:'.$request->ip()),
            ];
        });

        // API-040: unggah dataset maks. 10/menit per pengguna (membaca file cukup berat)
        RateLimiter::for('unggah', fn (Request $request) => Limit::perMinute(10)->by('user:'.$request->user()?->id));

        // BR-059: unduh dibatasi per pengguna (default 10/menit)
        RateLimiter::for('unduh', fn (Request $request) => Limit::perMinute(config('prism.rate_limit_unduh_per_menit'))
            ->by('user:'.$request->user()?->id));

        // FR-112: /up (healthcheck Docker) ikut gagal (500) bila database tidak bisa dihubungi
        Event::listen(DiagnosingHealth::class, fn () => DB::select('select 1'));
    }
}
