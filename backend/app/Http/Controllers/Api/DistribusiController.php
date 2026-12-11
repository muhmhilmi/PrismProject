<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\DistribusiResource;
use App\Models\Distribusi;
use App\Models\PaketKolom;
use Illuminate\Http\Request;

// Daftar hak unduh divisi (API-053, FR-051). Admin HR & Pimpinan, baca saja.
class DistribusiController extends Controller
{
    // GET /api/distribusi — terbaru dulu; filter status memakai status efektif (BR-052)
    public function index(Request $request)
    {
        $filter = $request->validate([
            'dataset_id' => 'nullable|uuid',
            'divisi_id' => 'nullable|uuid',
            'status_efektif' => 'nullable|in:aktif,kedaluwarsa,dicabut',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        return Distribusi::with(['dataset:id,judul,periode', 'divisi:id,nama', 'paketKolom' => fn ($query) => $query->withCount(PaketKolom::hitunganKolom()), 'pemberianAkses:id,mode'])
            ->withCount('unduhan as jumlah_unduhan')
            ->withMax('unduhan as unduhan_terakhir_pada', 'created_at')
            ->when($filter['dataset_id'] ?? null, fn ($query, $id) => $query->where('dataset_id', $id))
            ->when($filter['divisi_id'] ?? null, fn ($query, $id) => $query->where('divisi_id', $id))
            ->when($filter['status_efektif'] ?? null, fn ($query, $status) => $query->berstatusEfektif($status))
            ->orderByDesc('tersedia_pada')
            ->paginate($filter['per_page'] ?? 25)
            ->withQueryString()
            ->through(fn (Distribusi $distribusi) => new DistribusiResource($distribusi));
    }
}
