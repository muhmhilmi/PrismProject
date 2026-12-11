<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    // POST /api/login
    public function login(Request $request)
    {
        // Email disimpan huruf kecil (BR-010), jadi samakan sebelum dicocokkan
        $request->merge(['email' => mb_strtolower((string) $request->input('email'))]);

        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        // Hanya akun aktif (dan divisi aktif untuk PIC) yang boleh login. Guard "web"
        // disebut eksplisit (sama seperti logout) karena login selalu berbasis sesi.
        if (! Auth::guard('web')->attemptWhen($credentials, fn (User $user) => $user->bolehMasuk())) {
            AuditLog::record('login_gagal', null, ['email' => $credentials['email']]);

            throw ValidationException::withMessages([
                'email' => __('pesan.LOGIN_GAGAL'),
            ]);
        }

        $request->session()->regenerate();

        // Ditampilkan di daftar pengguna (FR-010)
        $user = Auth::guard('web')->user();
        $user->last_login_at = now();
        $user->save();

        AuditLog::record('login');

        // Respons memuat must_change_password; frontend mengarahkan ke ganti password bila true
        return $user->load('divisi:id,nama');
    }

    // GET /api/user
    public function me(Request $request)
    {
        return $request->user()->load('divisi:id,nama');
    }

    // POST /api/logout
    public function logout(Request $request)
    {
        AuditLog::record('logout');

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }
}
