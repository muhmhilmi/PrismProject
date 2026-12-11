<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Resources\UnduhanResource;
use App\Models\PernyataanUnduhan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

// Riwayat unduhan = bukti pernyataan (FR-063). PIC hanya melihat divisinya; Admin HR &
// Pimpinan melihat semua. Hanya baca: bukti tidak dapat diubah atau dihapus (BR-056).
class UnduhanController extends Controller
{
    private const RELASI = ['user:id,name,email', 'dataset:id,judul,periode'];

    // GET /api/unduhan — terbaru dulu, paginasi 25
    public function index(Request $request)
    {
        $filter = $request->validate([
            // Tanggal menurut WIB, seperti yang dilihat pengguna
            'dari' => 'nullable|date_format:Y-m-d',
            'sampai' => 'nullable|date_format:Y-m-d|after_or_equal:dari',
            'divisi_id' => 'nullable|uuid',
            'user_id' => 'nullable|integer',
            'dataset_id' => 'nullable|uuid',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);
        $zona = config('prism.zona_waktu_tampilan');

        return $this->dalamCakupan($request)
            ->with(self::RELASI)
            ->select('pernyataan_unduhan.*')
            ->selectRaw('jsonb_array_length(kolom_diunduh) as jumlah_kolom')
            ->when($filter['dari'] ?? null, fn ($q, $dari) => $q->where('created_at', '>=', Carbon::parse($dari, $zona)->startOfDay()->utc()))
            ->when($filter['sampai'] ?? null, fn ($q, $sampai) => $q->where('created_at', '<=', Carbon::parse($sampai, $zona)->endOfDay()->utc()))
            // PIC: filter divisi lain diabaikan, cakupan tetap divisinya (AC-063-1)
            ->when($request->user()->role !== 'pic_divisi' ? ($filter['divisi_id'] ?? null) : null, fn ($q, $id) => $q->where('divisi_id', $id))
            ->when($filter['user_id'] ?? null, fn ($q, $id) => $q->where('user_id', $id))
            ->when($filter['dataset_id'] ?? null, fn ($q, $id) => $q->where('dataset_id', $id))
            ->orderByDesc('created_at')
            ->paginate($filter['per_page'] ?? 25)
            ->withQueryString()
            ->through(fn (PernyataanUnduhan $bukti) => new UnduhanResource($bukti));
    }

    // GET /api/unduhan/{unduhan} — + kolom, file, dan teks pernyataan yang disetujui
    public function show(Request $request, PernyataanUnduhan $unduhan)
    {
        if (! $this->dalamCakupan($request)->whereKey($unduhan->id)->exists()) {
            throw new BusinessRuleException('BUKAN_DIVISI_ANDA', status: 403);
        }

        $unduhan->load([...self::RELASI, 'template']);
        $unduhan->setAttribute('jumlah_kolom', count($unduhan->kolom_diunduh));

        return response()->json([
            ...(new UnduhanResource($unduhan))->resolve($request),
            'kolom_diunduh' => $unduhan->kolom_diunduh,
            'nama_file' => $unduhan->nama_file,
            'hash_file' => $unduhan->hash_file,
            'user_agent' => $unduhan->user_agent,
            // Teks persis yang disetujui: versi & bahasa saat itu
            'pernyataan_teks' => $unduhan->template->isi($unduhan->bahasa),
        ]);
    }

    private function dalamCakupan(Request $request): Builder
    {
        $user = $request->user();

        return PernyataanUnduhan::query()
            ->when($user->role === 'pic_divisi', fn ($q) => $q->where('divisi_id', $user->divisi_id));
    }
}
