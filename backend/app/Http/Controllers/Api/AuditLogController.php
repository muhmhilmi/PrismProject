<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\AuditLogResource;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\RantaiAudit;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// Penampil audit log (FR-080), hanya baca: tidak ada route ubah/hapus (BR-060).
// Melihat audit log tidak dicatat agar tidak menghasilkan log berulang.
class AuditLogController extends Controller
{
    private const HARI_DEFAULT = 7;

    private const HARI_MAKS = 366;

    // GET /api/audit-log — terbaru dulu, paginasi 50 (maks 100)
    public function index(Request $request)
    {
        $filter = $request->validate([
            // Tanggal menurut WIB, seperti yang dilihat pengguna
            'dari' => 'nullable|date_format:Y-m-d',
            'sampai' => 'nullable|date_format:Y-m-d|after_or_equal:dari',
            'action' => 'nullable|array',
            'action.*' => 'string|max:50',
            'user_id' => 'nullable|integer',
            'object_type' => 'nullable|string|max:50',
            'object_id' => 'nullable|string|max:64',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);
        [$dari, $sampai] = $this->rentang($filter);

        return AuditLog::query()
            ->with('user:id,name,email')
            ->whereBetween('created_at', [$dari, $sampai])
            ->when($filter['action'] ?? null, fn ($q, $aksi) => $q->whereIn('action', $aksi))
            ->when($filter['user_id'] ?? null, fn ($q, $id) => $q->where('user_id', $id))
            ->when($filter['object_type'] ?? null, fn ($q, $tipe) => $q->where('object_type', $tipe))
            ->when($filter['object_id'] ?? null, fn ($q, $id) => $q->where('object_id', $id))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($filter['per_page'] ?? 50)
            ->withQueryString()
            ->through(fn (AuditLog $log) => new AuditLogResource($log));
    }

    // GET /api/audit-log/pilihan — isi dropdown filter: aksi & tipe objek yang pernah tercatat,
    // dan semua pengguna (Pimpinan tidak punya akses ke daftar pengguna)
    public function pilihan()
    {
        return response()->json([
            'action' => $this->nilaiBerbeda('action'),
            'object_type' => $this->nilaiBerbeda('object_type'),
            'user' => User::orderBy('name')->get(['id', 'name', 'email']),
        ]);
    }

    /**
     * Nilai berbeda satu kolom ber-index tanpa memindai seluruh tabel: CTE rekursif melompat
     * ke nilai berikutnya lewat index (loose index scan), sehingga waktunya mengikuti jumlah
     * nilai berbeda (puluhan), bukan jumlah baris audit (terus tumbuh). DISTINCT biasa memindai
     * semua baris (±270 ms pada 100.000 baris, TASK-062).
     *
     * @param  'action'|'object_type'  $kolom  berawalan index (action, created_at) / (object_type, object_id)
     * @return array<int, string>
     */
    private function nilaiBerbeda(string $kolom): array
    {
        $sql = "WITH RECURSIVE t(nilai) AS (
                    (SELECT {$kolom} FROM audit_logs WHERE {$kolom} IS NOT NULL ORDER BY {$kolom} LIMIT 1)
                    UNION ALL
                    SELECT (SELECT {$kolom} FROM audit_logs WHERE {$kolom} > t.nilai ORDER BY {$kolom} LIMIT 1)
                    FROM t WHERE t.nilai IS NOT NULL
                )
                SELECT nilai FROM t WHERE nilai IS NOT NULL";

        return array_column(DB::select($sql), 'nilai');
    }

    /**
     * Default 7 hari terakhir (termasuk hari ini, WIB); rentang lebih dari 366 hari → 422.
     *
     * @return array{0: Carbon, 1: Carbon} batas UTC
     */
    private function rentang(array $filter): array
    {
        $zona = config('prism.zona_waktu_tampilan');
        $sampai = isset($filter['sampai']) ? Carbon::parse($filter['sampai'], $zona) : Carbon::now($zona);
        $dari = isset($filter['dari']) ? Carbon::parse($filter['dari'], $zona) : $sampai->copy()->subDays(self::HARI_DEFAULT - 1);
        $dari->startOfDay();
        $sampai->endOfDay();

        if ($dari->diffInDays($sampai) >= self::HARI_MAKS) {
            throw ValidationException::withMessages(['sampai' => __('pesan.RENTANG_TANGGAL_MAKS', ['hari' => self::HARI_MAKS])]);
        }

        return [$dari->utc(), $sampai->utc()];
    }

    // GET /api/audit-log/integritas — verifikasi rantai hash (FR-160). Menampilkan maksimal 20 kerusakan.
    public function integritas()
    {
        RantaiAudit::segel();
        $hasil = RantaiAudit::verifikasi();

        return response()->json([
            ...$hasil,
            'utuh' => $hasil['rusak'] === [],
            'jumlah_rusak' => count($hasil['rusak']),
            'rusak' => array_slice($hasil['rusak'], 0, 20),
            'diperiksa_pada' => now(),
        ]);
    }
}
