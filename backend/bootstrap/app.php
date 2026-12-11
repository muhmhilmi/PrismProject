<?php

use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\TerapkanRequestId;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
        // Paling awal di grup api, agar semua pesan (termasuk 401/403/429) sudah sesuai bahasa
        $middleware->api(prepend: [SetLocale::class, TerapkanRequestId::class]);
        // Aplikasi hanya API (tanpa halaman login Blade): tamu tidak pernah di-redirect, selalu
        // 401 JSON — bawaan Laravel mencari route "login" lalu gagal 500 bila Accept bukan JSON
        $middleware->redirectGuestsTo(fn () => null);
        // Nginx meneruskan IP klien asli lewat FastCGI (REMOTE_ADDR), jadi proxy hanya perlu
        // dipercaya bila ada load balancer/reverse proxy lain di depan Nginx (docs/DEPLOYMENT.md)
        if ($proxy = env('TRUSTED_PROXIES')) {
            $middleware->trustProxies(at: array_map('trim', explode(',', $proxy)));
        }
        $middleware->alias([
            'role' => EnsureRole::class,
            'active' => EnsureActiveUser::class,
            'password.changed' => EnsurePasswordChanged::class,
        ]);
        // Cek akun/peran sebelum model binding: peran yang tidak berhak selalu 403, tidak
        // bisa membedakan id yang ada (404) dari yang tidak ada (Bagian 11 #4, TEST-134)
        foreach ([EnsureActiveUser::class, EnsurePasswordChanged::class, EnsureRole::class] as $cek) {
            $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: $cek);
        }
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Error 500 di production: pesan umum yang bisa dibaca user, tanpa detail
        // teknis. Detailnya tetap tercatat di log aplikasi (PRD bagian 23).
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            if ($response->getStatusCode() === 500 && ! config('app.debug') && $request->is('api/*')) {
                return response()->json(['message' => __('pesan.SERVER_ERROR')], 500);
            }

            return $response;
        });
    })->create();
