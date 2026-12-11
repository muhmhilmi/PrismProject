<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    // Contoh pemakaian di route: ->middleware('role:admin_hr,pimpinan')
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user || ! $user->is_active || ! in_array($user->role, $roles, true)) {
            abort(403, __('pesan.TIDAK_BERWENANG'));
        }

        return $next($request);
    }
}
