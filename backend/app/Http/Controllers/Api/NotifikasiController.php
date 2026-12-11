<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Notifikasi;
use Illuminate\Http\Request;

// Notifikasi in-app milik user yang login (FR-140). Tidak ada akses ke notifikasi orang lain.
class NotifikasiController extends Controller
{
    // GET /api/notifikasi — terbaru dulu + jumlah belum dibaca (untuk lencana lonceng)
    public function index(Request $request)
    {
        $filter = $request->validate(['per_page' => 'nullable|integer|min:1|max:50', 'belum_dibaca' => 'nullable|boolean']);
        $milik = Notifikasi::where('user_id', $request->user()->id);

        $halaman = (clone $milik)
            ->when($filter['belum_dibaca'] ?? false, fn ($q) => $q->belumDibaca())
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate($filter['per_page'] ?? 15, ['id', 'jenis', 'data', 'tautan', 'dibaca_pada', 'created_at']);

        return response()->json([
            ...$halaman->toArray(),
            'jumlah_belum_dibaca' => (clone $milik)->belumDibaca()->count(),
        ]);
    }

    // POST /api/notifikasi/{notifikasi}/baca
    public function baca(Request $request, Notifikasi $notifikasi)
    {
        abort_if($notifikasi->user_id !== $request->user()->id, 404);
        if ($notifikasi->dibaca_pada === null) {
            $notifikasi->forceFill(['dibaca_pada' => now()])->save();
        }

        return response()->noContent();
    }

    // POST /api/notifikasi/baca-semua
    public function bacaSemua(Request $request)
    {
        $jumlah = Notifikasi::where('user_id', $request->user()->id)->belumDibaca()->update(['dibaca_pada' => now()]);

        return response()->json(['ditandai' => $jumlah]);
    }
}
