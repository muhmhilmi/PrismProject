<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\SimpanUserRequest;
use App\Http\Requests\UbahUserRequest;
use App\Http\Resources\UserResource;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

// Kelola akun pengguna oleh Admin HR (FR-010). Tidak ada hapus akun (BR-016).
class UserController extends Controller
{
    // GET /api/users — cari nama/email, filter peran/divisi/status, paginasi
    public function index(Request $request)
    {
        $filter = $request->validate([
            'q' => 'nullable|string|max:100',
            'role' => ['nullable', Rule::in(['admin_hr', 'pic_divisi', 'pimpinan'])],
            'divisi_id' => 'nullable|uuid',
            'status' => 'nullable|in:aktif,nonaktif',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        return User::with('divisi:id,nama')
            ->when($filter['q'] ?? null, fn ($query, $cari) => $query->where(
                fn ($q) => $q->where('name', 'ilike', "%{$cari}%")->orWhere('email', 'ilike', "%{$cari}%")
            ))
            ->when($filter['role'] ?? null, fn ($query, $role) => $query->where('role', $role))
            ->when($filter['divisi_id'] ?? null, fn ($query, $divisiId) => $query->where('divisi_id', $divisiId))
            ->when($filter['status'] ?? null, fn ($query, $status) => $query->where('is_active', $status === 'aktif'))
            ->orderBy('name')
            ->paginate($filter['per_page'] ?? 25)
            ->withQueryString()
            ->through(fn (User $user) => new UserResource($user));
    }

    // POST /api/users — akun baru wajib ganti password saat login pertama (BR-015)
    public function store(SimpanUserRequest $request)
    {
        $data = $request->validated();

        $user = new User([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'role' => $data['role'],
            'divisi_id' => $data['role'] === 'pic_divisi' ? $data['divisi_id'] : null,
            'is_active' => true,
        ]);
        $user->must_change_password = true;
        $user->save();

        AuditLog::record('user_dibuat', $user, $this->dataAudit($user));

        return (new UserResource($user->load('divisi:id,nama')))->response()->setStatusCode(201);
    }

    // PUT /api/users/{user} — ubah nama, email, peran, divisi (tanpa password)
    public function update(UbahUserRequest $request, User $user)
    {
        $data = $request->validated();
        // Admin HR & Pimpinan tidak terikat divisi (BR-011)
        $data['divisi_id'] = $data['role'] === 'pic_divisi' ? $data['divisi_id'] : null;

        if ($user->is($request->user()) && $data['role'] !== $user->role) {
            throw new BusinessRuleException('TIDAK_BOLEH_UBAH_DIRI_SENDIRI', status: 422);
        }

        DB::transaction(function () use ($user, $data) {
            if ($data['role'] !== 'admin_hr' && $user->adalahAdminAktifTerakhir()) {
                throw new BusinessRuleException('ADMIN_TERAKHIR', status: 422);
            }

            $sebelum = $this->dataAudit($user);
            $user->update($data);

            AuditLog::record('user_diubah', $user, ['sebelum' => $sebelum, 'sesudah' => $this->dataAudit($user)]);
        });

        return new UserResource($user->load('divisi:id,nama'));
    }

    // PATCH /api/users/{user}/status — aktifkan atau nonaktifkan akun
    public function status(Request $request, User $user)
    {
        $aktif = (bool) $request->validate(['is_active' => 'required|boolean'])['is_active'];

        // BR-012: Admin HR tidak boleh menonaktifkan dirinya sendiri
        if ($user->is($request->user())) {
            throw new BusinessRuleException('TIDAK_BOLEH_UBAH_DIRI_SENDIRI', status: 422);
        }

        // Status sudah sesuai: tidak ada perubahan, tidak dicatat ulang
        if ($user->is_active === $aktif) {
            return new UserResource($user->load('divisi:id,nama'));
        }

        DB::transaction(function () use ($user, $aktif) {
            if (! $aktif && $user->adalahAdminAktifTerakhir()) {
                throw new BusinessRuleException('ADMIN_TERAKHIR', status: 422);
            }

            $user->update(['is_active' => $aktif]);

            // Akun nonaktif langsung keluar dari semua perangkat
            if (! $aktif) {
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }

            AuditLog::record($aktif ? 'user_diaktifkan' : 'user_dinonaktifkan', $user);
        });

        return new UserResource($user->load('divisi:id,nama'));
    }

    // POST /api/users/{user}/reset-password — Admin HR mengetik password sementara
    // (tanpa email/SMTP). User wajib menggantinya saat login berikutnya (FR-011).
    public function resetPassword(Request $request, User $user)
    {
        // Untuk akun sendiri gunakan ganti password (BR-012)
        if ($user->is($request->user())) {
            throw new BusinessRuleException('TIDAK_BOLEH_UBAH_DIRI_SENDIRI', status: 422);
        }

        $data = $request->validate(['password' => ['required', 'confirmed', Password::defaults()]]);

        DB::transaction(function () use ($user, $data) {
            $user->password = $data['password'];
            $user->must_change_password = true;
            $user->save();

            // BR-018: semua sesi user ini berakhir; harus login dengan password sementara
            DB::table('sessions')->where('user_id', $user->id)->delete();

            AuditLog::record('password_direset', $user);
        });

        return response()->noContent();
    }

    // Data yang dicatat di audit log — tanpa password (BR-061)
    private function dataAudit(User $user): array
    {
        return $user->only(['name', 'email', 'role', 'divisi_id']);
    }
}
