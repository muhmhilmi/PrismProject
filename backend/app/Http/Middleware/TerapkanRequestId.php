<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

// NFR-O02: id request dari Nginx ($request_id → header X-Request-Id) dicantumkan di setiap
// baris log request ini, sehingga error 5xx bisa dicocokkan dengan access log Nginx.
class TerapkanRequestId
{
    public function handle(Request $request, Closure $next): Response
    {
        $id = (string) $request->header('X-Request-Id');
        // Hanya format yang wajar, agar header dari klien tidak bisa menyisipkan teks ke log
        if (preg_match('/^[A-Za-z0-9-]{8,64}$/', $id)) {
            Log::shareContext(['request_id' => $id]);
        }

        return $next($request);
    }
}
