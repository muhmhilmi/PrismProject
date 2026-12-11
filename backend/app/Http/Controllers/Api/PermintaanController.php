<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\AjukanPermintaanRequest;
use App\Http\Requests\AlasanRequest;
use App\Http\Requests\SetujuiPermintaanRequest;
use App\Http\Resources\PermintaanResource;
use App\Models\MasterKolom;
use App\Models\PermintaanData;
use App\Services\EksporDistribusiService;
use App\Services\FilterBaris;
use App\Services\PermintaanService;
use Illuminate\Http\Request;

// Permintaan data (FR-120…FR-125). PIC mengajukan & melihat permintaan divisinya; Admin HR
// memutuskan; Pimpinan melihat semua (hanya baca).
class PermintaanController extends Controller
{
    private const RELASI = ['pemohon:id,name', 'divisi:id,nama', 'dataset:id,judul,periode', 'pemutus:id,name',
        'distribusi.dataset:id,judul,periode', 'pemberianAkses:id,mode,status,dataset_id'];

    // GET /api/permintaan
    public function index(Request $request)
    {
        $filter = $request->validate([
            'status' => 'nullable|in:menunggu,disetujui,ditolak,dibatalkan',
            'jenis' => 'nullable|in:'.implode(',', PermintaanData::JENIS),
            'divisi_id' => 'nullable|uuid',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);
        $user = $request->user();

        return PermintaanData::with(self::RELASI)
            // PIC hanya permintaan divisinya sendiri (BR-122)
            ->when($user->role === 'pic_divisi', fn ($q) => $q->where('divisi_id', $user->divisi_id))
            ->when($filter['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($filter['jenis'] ?? null, fn ($q, $j) => $q->where('jenis', $j))
            ->when($user->role !== 'pic_divisi' && ($filter['divisi_id'] ?? null), fn ($q) => $q->where('divisi_id', $filter['divisi_id']))
            // Yang menunggu di atas, lalu terbaru
            ->orderByRaw("status = 'menunggu' DESC")
            ->orderByDesc('created_at')
            ->paginate($filter['per_page'] ?? 25)
            ->withQueryString()
            ->through(fn (PermintaanData $p) => new PermintaanResource($p));
    }

    // GET /api/permintaan/{permintaan} — Admin & Pimpinan mendapat rancangan keputusan
    public function show(Request $request, PermintaanData $permintaan, PermintaanService $service)
    {
        $this->pastikanBolehLihat($request, $permintaan);
        $permintaan->load(self::RELASI);

        $tambahan = [];
        // Saran pencocokan & nama kolom hanya untuk Admin HR/Pimpinan: PIC tidak melihat struktur data (v4)
        if ($request->user()->role !== 'pic_divisi') {
            $tambahan['kolom_nama'] = MasterKolom::pluck('nama', 'kode');
            if ($permintaan->status === 'menunggu') {
                $dataset = $service->datasetAcuan($permintaan);
                $saran = $service->saran($permintaan, $dataset);
                $rancangan = $service->rancangan($permintaan, $saran);
                $tambahan += [
                    'saran' => $saran,
                    'rancangan' => $rancangan,
                    'dataset_acuan' => $dataset ? ['id' => $dataset->id, 'judul' => $dataset->judul, 'periode' => $dataset->periode->format('Y-m'), 'jumlah_baris' => $dataset->jumlah_baris] : null,
                    'jumlah_baris_rancangan' => $dataset ? EksporDistribusiService::jumlahBaris($dataset->id, [$rancangan['filter_baris']]) : null,
                ];
            }
        }

        return response()->json([...(new PermintaanResource($permintaan))->resolve($request), ...$tambahan]);
    }

    // POST /api/permintaan — PIC
    public function store(AjukanPermintaanRequest $request, PermintaanService $service)
    {
        $permintaan = $service->ajukan($request->user(), $request->validated());

        return (new PermintaanResource($permintaan->load(self::RELASI)))->response()->setStatusCode(201);
    }

    // POST /api/permintaan/{permintaan}/batalkan — PIC pemohon, selama masih menunggu
    public function batalkan(Request $request, PermintaanData $permintaan, PermintaanService $service)
    {
        $this->pastikanBolehLihat($request, $permintaan);

        return new PermintaanResource($service->batalkan($permintaan, $request->user())->load(self::RELASI));
    }

    // POST /api/permintaan/{permintaan}/pratinjau — jumlah baris untuk filter yang sedang disusun Admin
    public function pratinjau(Request $request, PermintaanData $permintaan, PermintaanService $service)
    {
        $request->validate(['filter_baris' => ['nullable', 'array']]);
        $filter = FilterBaris::validasi($request->input('filter_baris'));
        $dataset = $service->datasetAcuan($permintaan);

        return response()->json([
            'jumlah_baris' => $dataset ? EksporDistribusiService::jumlahBaris($dataset->id, [$filter]) : null,
            'total_baris' => $dataset?->jumlah_baris,
        ]);
    }

    // POST /api/permintaan/{permintaan}/setujui — Admin
    public function setujui(SetujuiPermintaanRequest $request, PermintaanData $permintaan, PermintaanService $service)
    {
        return new PermintaanResource($service->setujui($permintaan, $request->user(), $request->keputusan())->load(self::RELASI));
    }

    // POST /api/permintaan/{permintaan}/tolak — Admin, alasan wajib (BR-124)
    public function tolak(AlasanRequest $request, PermintaanData $permintaan, PermintaanService $service)
    {
        return new PermintaanResource($service->tolak($permintaan, $request->user(), $request->validated('alasan'))->load(self::RELASI));
    }

    private function pastikanBolehLihat(Request $request, PermintaanData $permintaan): void
    {
        $user = $request->user();
        if ($user->role === 'pic_divisi' && $permintaan->divisi_id !== $user->divisi_id) {
            throw new BusinessRuleException('BUKAN_DIVISI_ANDA', status: 403);
        }
    }
}
