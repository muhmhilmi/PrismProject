<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\SimpanKolomRequest;
use App\Http\Resources\KolomResource;
use App\Models\AuditLog;
use App\Models\Dataset;
use App\Models\Lembar;
use App\Models\MasterKolom;
use App\Models\MasterKolomAlias;
use App\Rules\NamaKolomUnik;
use App\Services\HeaderMatcher;
use App\Services\PermintaanService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// Kelola Master Kolom & alias oleh Admin HR (FR-020, FR-021). Kolom tidak pernah
// dihapus (BR-024); kodenya tidak pernah berubah (BR-020).
class KolomController extends Controller
{
    // GET /api/kolom — semua kolom (≤ 300, tanpa paginasi), urut posisi di file
    public function index(Request $request)
    {
        $filter = $request->validate([
            'q' => 'nullable|string|max:100',
            'klasifikasi' => 'nullable|in:umum,pribadi,sensitif',
            'status' => 'nullable|in:aktif,nonaktif',
            'perlu_ditinjau' => 'nullable|boolean',
            'lembar_id' => 'nullable|integer',
        ]);

        $kolom = MasterKolom::with(['alias' => fn ($query) => $query->orderBy('id'), 'lembar:id,kode,nama,is_utama'])
            ->when($filter['lembar_id'] ?? null, fn ($query, $lembar) => $query->where('lembar_id', $lembar))
            ->withCount('paket')
            // Cari di nama resmi maupun alias (nama header lama)
            ->when($filter['q'] ?? null, fn ($query, $cari) => $query->where(
                fn ($q) => $q->where('nama', 'ilike', "%{$cari}%")
                    ->orWhereHas('alias', fn ($alias) => $alias->where('nama', 'ilike', "%{$cari}%"))
            ))
            ->when($filter['klasifikasi'] ?? null, fn ($query, $klasifikasi) => $query->where('klasifikasi', $klasifikasi))
            ->when($filter['status'] ?? null, fn ($query, $status) => $query->where('is_active', $status === 'aktif'))
            ->when($request->boolean('perlu_ditinjau'), fn ($query) => $query->where('klasifikasi_ditinjau', false))
            ->orderBy('lembar_id')
            ->orderBy('urutan')
            ->get();

        return KolomResource::collection($kolom);
    }

    // POST /api/kolom — kolom baru; tanpa klasifikasi dianggap sensitif (BR-023)
    public function store(SimpanKolomRequest $request)
    {
        $data = $request->validated();

        $lembar = isset($data['lembar_id']) ? Lembar::findOrFail($data['lembar_id']) : Lembar::utama();

        $kolom = DB::transaction(function () use ($data, $lembar) {
            $kolom = new MasterKolom([
                'nama' => $data['nama'],
                'klasifikasi' => $data['klasifikasi'] ?? 'sensitif',
                'tipe_data' => $data['tipe_data'] ?? 'teks',
                'kategori' => $data['kategori'] ?? 'lainnya',
                'urutan' => $data['urutan'] ?? (MasterKolom::max('urutan') ?? 0) + 1,
                'keterangan' => $data['keterangan'] ?? null,
                'dapat_difilter' => (bool) ($data['dapat_difilter'] ?? false),
            ]);
            $kolom->lembar_id = $lembar->id;
            $kolom->kode = MasterKolom::kodeUnikDari($data['nama'], $lembar);
            $kolom->save();

            // Setiap kolom dikenali lewat nama resminya sendiri (BR-021)
            $this->pastikanAlias($kolom, $kolom->nama, 'manual');

            AuditLog::record('kolom_dibuat', $kolom, ['kode' => $kolom->kode, ...$this->dataAudit($kolom)]);

            return $kolom;
        });

        return (new KolomResource($this->muatLengkap($kolom)))->response()->setStatusCode(201);
    }

    // PUT /api/kolom/{kolom} — ganti nama menyimpan nama lama sebagai alias (BR-022)
    public function update(SimpanKolomRequest $request, MasterKolom $kolom)
    {
        $data = $request->validated();
        $sebelum = $this->dataAudit($kolom);

        DB::transaction(function () use ($kolom, $data, $sebelum) {
            if ($data['nama'] !== $kolom->nama) {
                // File bulan lalu yang masih memakai nama lama tetap dikenali
                $this->pastikanAlias($kolom, $kolom->nama, 'rename');
                $this->pastikanAlias($kolom, $data['nama'], 'manual');
            }

            $kolom->fill([
                'nama' => $data['nama'],
                'klasifikasi' => $data['klasifikasi'] ?? $kolom->klasifikasi,
                'tipe_data' => $data['tipe_data'] ?? $kolom->tipe_data,
                'kategori' => $data['kategori'] ?? $kolom->kategori,
                'urutan' => $data['urutan'] ?? $kolom->urutan,
                'keterangan' => array_key_exists('keterangan', $data) ? $data['keterangan'] : $kolom->keterangan,
                'dapat_difilter' => array_key_exists('dapat_difilter', $data) ? (bool) $data['dapat_difilter'] : $kolom->dapat_difilter,
            ]);

            // Admin HR sudah menetapkan klasifikasi kolom ini secara sadar (FR-091)
            if (isset($data['klasifikasi'])) {
                $kolom->klasifikasi_ditinjau = true;
            }

            $kolom->save();

            AuditLog::record('kolom_diubah', $kolom, ['sebelum' => $sebelum, 'sesudah' => $this->dataAudit($kolom)]);
        });

        return new KolomResource($this->muatLengkap($kolom));
    }

    // PATCH /api/kolom/{kolom}/status — kolom nonaktif tidak diimpor & tidak diunduh (BR-024)
    public function status(Request $request, MasterKolom $kolom)
    {
        $aktif = (bool) $request->validate(['is_active' => 'required|boolean'])['is_active'];

        // NIP dipakai mengenali pegawai di setiap file (BR-037)
        if (($kolom->is_kunci || Lembar::where('kolom_kunci_id', $kolom->id)->exists()) && ! $aktif) {
            throw new BusinessRuleException('KOLOM_KUNCI_WAJIB_AKTIF', status: 422);
        }

        if ($kolom->is_active !== $aktif) {
            $kolom->update(['is_active' => $aktif]);
            AuditLog::record($aktif ? 'kolom_diaktifkan' : 'kolom_dinonaktifkan', $kolom, ['kode' => $kolom->kode]);
        }

        return new KolomResource($this->muatLengkap($kolom));
    }

    // POST /api/kolom/{kolom}/alias — tambah nama header lain untuk kolom ini (FR-021)
    public function storeAlias(Request $request, MasterKolom $kolom)
    {
        $data = $request->validate(['nama' => ['required', 'string', 'max:255', new NamaKolomUnik(lembarId: $kolom->lembar_id)]]);

        $alias = DB::transaction(function () use ($kolom, $data) {
            $alias = MasterKolomAlias::create(['master_kolom_id' => $kolom->id, 'nama' => $data['nama'], 'sumber' => 'manual']);
            AuditLog::record('kolom_alias_ditambah', $kolom, ['kode' => $kolom->kode, 'alias' => $alias->nama]);

            return $alias;
        });

        return response()->json(['id' => $alias->id, 'nama' => $alias->nama, 'sumber' => $alias->sumber], 201);
    }

    // DELETE /api/kolom/{kolom}/alias/{alias} — hapus alias (bukan kolomnya)
    public function destroyAlias(MasterKolom $kolom, MasterKolomAlias $alias)
    {
        abort_unless($alias->master_kolom_id === $kolom->id, 404);

        // Nama resmi harus selalu dikenali (BR-021)
        if ($alias->nama_normal === HeaderMatcher::normalisasi($kolom->nama)) {
            throw new BusinessRuleException('ALIAS_NAMA_RESMI', status: 422);
        }

        DB::transaction(function () use ($kolom, $alias) {
            $alias->delete();
            AuditLog::record('kolom_alias_dihapus', $kolom, ['kode' => $kolom->kode, 'alias' => $alias->nama, 'sumber' => $alias->sumber]);
        });

        return response()->noContent();
    }

    // Buat alias bila nama itu belum dikenali (validasi sudah memastikan tidak milik kolom lain)
    private function pastikanAlias(MasterKolom $kolom, string $nama, string $sumber): void
    {
        $sudahAda = MasterKolomAlias::where('lembar_id', $kolom->lembar_id)->where('nama_normal', HeaderMatcher::normalisasi($nama))->exists();

        if (! $sudahAda) {
            MasterKolomAlias::create(['master_kolom_id' => $kolom->id, 'nama' => $nama, 'sumber' => $sumber]);
        }
    }

    private function muatLengkap(MasterKolom $kolom): MasterKolom
    {
        return $kolom->load(['alias' => fn ($query) => $query->orderBy('id'), 'lembar:id,kode,nama,is_utama'])->loadCount('paket');
    }

    private function dataAudit(MasterKolom $kolom): array
    {
        return $kolom->only(['nama', 'klasifikasi', 'tipe_data', 'kategori', 'urutan', 'keterangan', 'dapat_difilter']);
    }

    // GET /api/kolom/{kolom}/nilai — nilai unik kolom dapat-difilter di dataset terbit (editor filter, FR-131)
    public function nilai(Request $request, MasterKolom $kolom, PermintaanService $permintaan)
    {
        $data = $request->validate(['dataset_id' => ['nullable', 'uuid']]);
        if (! $kolom->dapat_difilter || ! $kolom->is_active) {
            throw new BusinessRuleException('FILTER_KOLOM_TIDAK_BOLEH', status: 422);
        }

        $dataset = isset($data['dataset_id'])
            ? Dataset::whereKey($data['dataset_id'])->whereIn('status', ['siap', 'terbit'])->whereNull('data_dimusnahkan_pada')->firstOrFail()
            : Dataset::pokokTerbaru();

        return response()->json($permintaan->pilihanNilai($kolom, $dataset));
    }
}
