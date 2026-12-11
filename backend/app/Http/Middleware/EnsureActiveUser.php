<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveUser
{
    // Akun atau divisi yang dinonaktifkan Admin HR langsung kehilangan akses,
    // walaupun sesinya masih berlaku (BR-016). Sesinya diakhiri sekalian.
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->bolehMasuk()) {
            Auth::guard('web')->logout();

            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            abort(401, __('pesan.SESI_TIDAK_AKTIF'));
        }

        return $next($request);
    }
}
