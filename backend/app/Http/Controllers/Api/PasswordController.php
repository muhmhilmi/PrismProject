<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

// Ganti password oleh user sendiri (FR-012). Bisa dipakai walau akun masih
// wajib ganti password, karena justru inilah jalan keluarnya.
class PasswordController extends Controller
{
    // PUT /api/user/password
    public function update(Request $request)
    {
        $data = $request->validate([
            'password_lama' => ['required', 'string', 'current_password'],
            'password' => ['required', 'confirmed', 'different:password_lama', Password::defaults()],
        ]);

        $user = $request->user();
        $user->password = $data['password'];
        $user->must_change_password = false;
        $user->password_changed_at = now();
        $user->save();

        // ID sesi baru setelah password berganti, mencegah sesi lama dipakai ulang
        $request->session()->regenerate();

        AuditLog::record('password_diganti', $user);

        return $user->load('divisi:id,nama');
    }
}
