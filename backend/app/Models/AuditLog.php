<?php

namespace App\Models;

use App\Services\RantaiAudit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    const UPDATED_AT = null;

    protected $table = 'audit_logs';

    protected $fillable = ['user_id', 'action', 'object_type', 'object_id', 'metadata', 'ip_address'];

    protected function casts(): array
    {
        return ['metadata' => 'array'];
    }

    // Aktor; null untuk aksi sistem (scheduler/command) atau login gagal
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // Audit log append-only: tolak semua perubahan dan penghapusan
    protected static function booted(): void
    {
        static::updating(fn () => false);
        static::deleting(fn () => false);
        // FR-160: setiap baris baru disegel ke rantai hash setelah transaksinya commit
        static::created(fn () => RantaiAudit::jadwalkan());
    }

    // Cara mencatat: AuditLog::record('divisi_diubah', $divisi, ['nama' => '...'])
    public static function record(string $action, ?Model $object = null, array $metadata = []): self
    {
        $request = request();

        return static::create([
            'user_id' => $request->user()?->id,
            'action' => $action,
            'object_type' => $object ? class_basename($object) : null,
            'object_id' => $object?->getKey(),
            'metadata' => $metadata ?: null,
            'ip_address' => $request->ip(),
        ]);
    }

    // Untuk aksi otomatis (scheduler, command): tanpa user & IP, ditandai aktor system.
    // Contoh: AuditLog::recordSystem('distribusi_kedaluwarsa', $distribusi)
    public static function recordSystem(string $action, ?Model $object = null, array $metadata = []): self
    {
        return static::create([
            'user_id' => null,
            'action' => $action,
            'object_type' => $object ? class_basename($object) : null,
            'object_id' => $object?->getKey(),
            'metadata' => ['aktor' => 'system', ...$metadata],
            'ip_address' => null,
        ]);
    }
}
