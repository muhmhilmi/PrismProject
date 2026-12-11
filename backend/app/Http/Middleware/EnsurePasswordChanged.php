<?php

namespace App\Http\Middleware;

use App\Exceptions\BusinessRuleException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasswordChanged
{
    // Akun baru atau hasil reset wajib mengganti password dulu (BR-015). Route yang
    // tetap boleh dipakai (lihat profil, ganti password, logout) tidak memakai middleware ini.
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->must_change_password) {
            throw new BusinessRuleException('PASSWORD_HARUS_DIGANTI', status: 403);
        }

        return $next($request);
    }
}
