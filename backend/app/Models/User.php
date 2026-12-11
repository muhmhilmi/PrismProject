<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'role', 'divisi_id', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            // Sengaja tidak masuk #[Fillable]: hanya diubah oleh aksi password khusus
            'must_change_password' => 'boolean',
            'password_changed_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    public function divisi(): BelongsTo
    {
        return $this->belongsTo(Divisi::class);
    }

    // Akun boleh memakai aplikasi bila aktif, dan khusus PIC divisinya juga aktif
    // (BR-007, BR-016). Dipakai saat login dan pada setiap request.
    public function bolehMasuk(): bool
    {
        if (! $this->is_active) {
            return false;
        }

        // Ditanya langsung ke database, bukan lewat relasi yang mungkin sudah dimuat
        // sebagian (mis. load('divisi:id,nama') tanpa kolom is_active)
        return $this->role !== 'pic_divisi'
            || $this->divisi()->where('is_active', true)->exists();
    }

    // True bila user ini satu-satunya Admin HR aktif (BR-013), sehingga tidak boleh
    // dinonaktifkan atau diturunkan perannya. Panggil di dalam transaksi: SEMUA baris
    // Admin HR aktif (termasuk user ini) dikunci, sehingga dua admin yang saling
    // menonaktifkan pada saat bersamaan diproses bergantian, bukan sama-sama lolos.
    public function adalahAdminAktifTerakhir(): bool
    {
        if ($this->role !== 'admin_hr' || ! $this->is_active) {
            return false;
        }

        $adminAktif = static::where('role', 'admin_hr')
            ->where('is_active', true)
            ->lockForUpdate()
            ->pluck('id');

        return $adminAktif->diff([$this->id])->isEmpty();
    }
}
