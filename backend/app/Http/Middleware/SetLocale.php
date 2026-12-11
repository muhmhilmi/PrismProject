<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    // Bahasa yang didukung. Yang pertama dipakai bila header tidak ada atau
    // bahasanya tidak didukung (BR-080: default Bahasa Indonesia).
    private const BAHASA = ['id', 'en'];

    // Pesan validasi & error mengikuti bahasa UI yang dikirim frontend lewat
    // header Accept-Language (FR-100), mis. "en-US,en;q=0.9" → en.
    public function handle(Request $request, Closure $next): Response
    {
        App::setLocale($request->getPreferredLanguage(self::BAHASA));

        return $next($request);
    }
}
