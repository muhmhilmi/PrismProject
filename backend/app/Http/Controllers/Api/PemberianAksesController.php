<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AlasanRequest;
use App\Http\Requests\BeriAksesRequest;
use App\Http\Requests\UbahPaketKolomRequest;
use App\Http\Resources\PemberianAksesResource;
use App\Models\Dataset;
use App\Models\Distribusi;
use App\Models\MasterKolom;
use App\Models\PaketKolom;
use App\Models\PemberianAkses;
use App\Models\User;
use App\Services\DistribusiService;
use App\Services\EksporDistribusiService;
use App\Services\FilterBaris;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

// Akses divisi beserta paket kolom pribadinya (FR-050…052). Admin HR mengelola, Pimpinan melihat.
// Tidak pernah dihapus; dicabut bila tidak dipakai lagi.
class PemberianAksesController extends Controller
{
    private function relasi(): array
    {
        return [
            'divisi:id,nama,is_active',
            'paketKolom' => fn ($query) => $query->withCount(PaketKolom::hitunganKolom()),
            'dataset:id,judul,periode,status', 'pemberi:id,name', 'pencabut:id,name', 'distribusiAktif', 'distribusiTerbaru',
        ];
    }

    // GET /api/pemberian-akses — terbaru dulu, paginasi
    public function index(Request $request)
    {
        $filter = $request->validate([
            'divisi_id' => 'nullable|uuid',
            'mode' => 'nullable|in:recurring,sekali',
            'status' => 'nullable|in:aktif,dicabut,selesai',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        $halaman = PemberianAkses::with($this->relasi())
            ->when($filter['divisi_id'] ?? null, fn ($query, $id) => $query->where('divisi_id', $id))
            ->when($filter['mode'] ?? null, fn ($query, $mode) => $query->where('mode', $mode))
            ->when($filter['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->orderByDesc('created_at')
            ->paginate($filter['per_page'] ?? 25)
            ->withQueryString();

        $this->tandaiBisaDiaktifkan($halaman->getCollection());

        return $halaman->through(fn (PemberianAkses $pemberian) => new PemberianAksesResource($pemberian));
    }

    // Petunjuk tombol Aktifkan Kembali. Sekali query per halaman, bukan per baris; keputusan
    // akhir tetap di DistribusiService saat tombol ditekan.
    private function tandaiBisaDiaktifkan(Collection $akses): void
    {
        $dicabut = $akses->where('status', 'dicabut');
        if ($dicabut->isEmpty()) {
            return;
        }

        $divisi = $dicabut->pluck('divisi_id')->unique();
        $recurringAktif = PemberianAkses::whereIn('divisi_id', $divisi)->where('mode', 'recurring')->where('status', 'aktif')->pluck('divisi_id')->flip();
        $distribusiAktif = Distribusi::aktifEfektif()->whereIn('divisi_id', $divisi)->get(['dataset_id', 'divisi_id'])
            ->map(fn (Distribusi $d) => "{$d->dataset_id}|{$d->divisi_id}")->flip();

        $dicabut->each(fn (PemberianAkses $p) => $p->setAttribute('bisa_diaktifkan', $p->divisi->is_active && ($p->mode === 'recurring'
            ? ! $recurringAktif->has($p->divisi_id)
            : $p->dataset->status === 'terbit' && ! $distribusiAktif->has("{$p->dataset_id}|{$p->divisi_id}"))));
    }

    // GET /api/pemberian-akses/{pemberian}
    public function show(PemberianAkses $pemberian)
    {
        return new PemberianAksesResource($pemberian->load($this->relasi()));
    }

    // POST /api/pemberian-akses — satu pemberian per divisi, semua atau tidak sama sekali (BR-043)
    public function store(BeriAksesRequest $request, DistribusiService $service)
    {
        $dibuat = $service->beriAkses($request->dataAkses(), $request->user());

        return response()->json([
            'dibuat' => $dibuat->map(fn (PemberianAkses $p) => [
                'id' => $p->id,
                'divisi_id' => $p->divisi_id,
                'distribusi' => $p->distribusi->first() ? [
                    'id' => $p->distribusi->first()->id,
                    'berlaku_sampai' => $p->distribusi->first()->berlaku_sampai,
                ] : null,
            ])->values(),
        ], 201);
    }

    // POST /api/pemberian-akses/{pemberian}/aktifkan-kembali — membuat akses baru, baris lama tetap dicabut
    public function aktifkanKembali(AlasanRequest $request, PemberianAkses $pemberian, DistribusiService $service)
    {
        $baru = $service->aktifkanKembali($pemberian, $request->validated('alasan'), $request->user());

        return (new PemberianAksesResource($baru->fresh($this->relasi())))->response()->setStatusCode(201);
    }

    // GET /api/pemberian-akses/{pemberian}/kolom — isi paket, urut posisi di file
    public function kolom(PemberianAkses $pemberian)
    {
        return response()->json(
            $pemberian->paketKolom->kolom()->orderBy('urutan')->get(['master_kolom.id', 'kode', 'nama', 'klasifikasi', 'kategori', 'is_active', 'urutan', 'dapat_difilter'])
                ->map(fn ($k) => [...$k->only(['id', 'kode', 'nama', 'klasifikasi', 'kategori', 'is_active', 'urutan', 'dapat_difilter']), 'samarkan' => (bool) $k->pivot->samarkan])
        );
    }

    // PUT /api/pemberian-akses/{pemberian}/kolom — hanya berlaku untuk unduhan berikutnya divisi ini
    public function ubahKolom(UbahPaketKolomRequest $request, PemberianAkses $pemberian, DistribusiService $service)
    {
        $service->ubahPaket(
            $pemberian,
            $request->validated('kolom_ids'),
            $request->validated('catatan'),
            $request->validated('samarkan_ids') ?? [],
            FilterBaris::validasi($request->input('filter_baris')),
            $request->has('filter_baris'),
        );

        return new PemberianAksesResource($pemberian->fresh($this->relasi()));
    }

    // POST /api/pemberian-akses/{pemberian}/kolom/pratinjau — dampak perubahan sebelum disimpan (FR-162)
    public function pratinjauUbah(UbahPaketKolomRequest $request, PemberianAkses $pemberian)
    {
        $sebelum = $pemberian->paketKolom->kolom()->get(['master_kolom.id', 'kode', 'nama', 'klasifikasi']);
        $sesudahIds = collect($request->validated('kolom_ids'))->map(fn ($id) => (int) $id);
        $samarSesudah = collect($request->validated('samarkan_ids') ?? [])->map(fn ($id) => (int) $id);
        $sesudah = MasterKolom::whereIn('id', $sesudahIds)->get(['id', 'kode', 'nama', 'klasifikasi']);
        $ringkas = fn ($k) => $k->only(['kode', 'nama', 'klasifikasi']);

        $ditambah = $sesudah->whereNotIn('id', $sebelum->pluck('id'))->values();
        $dihapus = $sebelum->whereNotIn('id', $sesudahIds)->values();
        $samarSebelum = $sebelum->filter(fn ($k) => $k->pivot->samarkan)->pluck('id');

        $filterBaru = $request->has('filter_baris') ? FilterBaris::validasi($request->input('filter_baris')) : $pemberian->filter_baris;
        $acuan = $pemberian->distribusiAktif?->dataset_id
            ?? ($pemberian->mode === 'sekali' ? $pemberian->dataset_id : Dataset::pokokTerbaru()?->id);

        return response()->json([
            'kolom_ditambah' => $ditambah->map($ringkas),
            'kolom_dihapus' => $dihapus->map($ringkas),
            'sensitif_ditambah' => $ditambah->where('klasifikasi', 'sensitif')->count(),
            'samaran_dibuka' => $sebelum->whereIn('id', $samarSebelum)->whereIn('id', $sesudahIds)->whereNotIn('id', $samarSesudah)->values()->map($ringkas),
            'samaran_ditambah' => $sesudah->whereIn('id', $samarSesudah)->whereNotIn('id', $samarSebelum)->values()->map($ringkas),
            'filter_berubah' => $filterBaru != $pemberian->filter_baris,
            'jumlah_baris' => $acuan ? [
                'sebelum' => EksporDistribusiService::jumlahBaris($acuan, [$pemberian->filter_baris]),
                'sesudah' => EksporDistribusiService::jumlahBaris($acuan, [$filterBaru]),
            ] : null,
            'distribusi_aktif' => Distribusi::aktifEfektif()->where('pemberian_akses_id', $pemberian->id)->count(),
            'jumlah_pic' => User::where('role', 'pic_divisi')->where('divisi_id', $pemberian->divisi_id)->where('is_active', true)->count(),
        ]);
    }

    // POST /api/pemberian-akses/pratinjau-filter — jumlah baris yang lolos filter (editor filter, FR-131)
    public function pratinjauFilter(Request $request)
    {
        $data = $request->validate(['dataset_id' => ['nullable', 'uuid'], 'filter_baris' => ['nullable', 'array']]);
        $filter = FilterBaris::validasi($data['filter_baris'] ?? null);
        $dataset = isset($data['dataset_id'])
            ? Dataset::whereKey($data['dataset_id'])->whereIn('status', ['siap', 'terbit'])->firstOrFail()
            : Dataset::pokokTerbaru();

        return response()->json([
            'dataset' => $dataset ? ['id' => $dataset->id, 'judul' => $dataset->judul, 'periode' => $dataset->periode->format('Y-m')] : null,
            'jumlah_baris' => $dataset ? EksporDistribusiService::jumlahBaris($dataset->id, [$filter]) : null,
            'total_baris' => $dataset?->jumlah_baris,
        ]);
    }

    // POST /api/pemberian-akses/{pemberian}/cabut — final, distribusi aktifnya ikut dicabut (BR-047)
    public function cabut(AlasanRequest $request, PemberianAkses $pemberian, DistribusiService $service)
    {
        $dicabut = $service->cabut($pemberian, $request->validated('alasan'), $request->user());

        return response()->json([
            ...(new PemberianAksesResource($pemberian->fresh($this->relasi())))->resolve($request),
            'distribusi_dicabut' => $dicabut,
        ]);
    }
}
