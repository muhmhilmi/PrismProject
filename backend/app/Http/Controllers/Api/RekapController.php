<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Dataset;
use App\Models\Distribusi;
use App\Models\Divisi;
use App\Models\PaketKolom;
use App\Models\PemberianAkses;
use App\Models\PermintaanData;
use App\Models\PernyataanUnduhan;
use App\Models\User;
use App\Services\DeteksiAnomali;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

// Rekap pemantauan untuk Pimpinan & Admin HR (FR-090). Semua angka dihitung dengan
// query agregat; tidak ada query per baris.
class RekapController extends Controller
{
    // GET /api/rekap/ringkasan (API-090)
    public function ringkasan()
    {
        $dataset = $this->datasetTerbaru();

        $distribusi = ['total' => 0, 'aktif' => 0, 'sudah_unduh' => 0, 'belum_unduh' => 0];
        if ($dataset !== null) {
            $hitung = Distribusi::where('dataset_id', $dataset->id)
                ->selectRaw('count(*) as total')
                ->selectRaw('count(*) filter (where status = ? and berlaku_sampai > ?) as aktif', ['aktif', now()])
                ->selectRaw('count(*) filter (where exists (select 1 from pernyataan_unduhan u where u.distribusi_id = distribusi.id)) as sudah_unduh')
                ->first();
            $distribusi = [
                'total' => (int) $hitung->total,
                'aktif' => (int) $hitung->aktif,
                'sudah_unduh' => (int) $hitung->sudah_unduh,
                'belum_unduh' => (int) $hitung->total - (int) $hitung->sudah_unduh,
            ];
        }

        return response()->json([
            'dataset_terbaru' => $dataset === null ? null : [
                'id' => $dataset->id,
                'judul' => $dataset->judul,
                'periode' => $dataset->periode->format('Y-m'),
                'diterbitkan_pada' => $dataset->diterbitkan_pada,
                'jumlah_baris' => $dataset->jumlah_baris,
            ],
            'distribusi' => $distribusi,
            'unduhan_30_hari' => PernyataanUnduhan::where('created_at', '>=', now()->subDays(30))->count(),
            'pengguna_aktif' => User::where('is_active', true)->count(),
            // v2: FR-161, FR-120
            'anomali_30_hari' => PernyataanUnduhan::whereNotNull('anomali')->where('created_at', '>=', now()->subDays(30))->count(),
            'permintaan_menunggu' => PermintaanData::where('status', 'menunggu')->count(),
            'tren_unduhan' => $this->trenUnduhan(6),
        ]);
    }

    /**
     * Jumlah unduhan per bulan kalender (zona waktu tampilan), $bulan terakhir termasuk bulan berjalan.
     * Bulan tanpa unduhan tetap muncul dengan jumlah 0 agar grafik tidak berlubang.
     *
     * @return array<int, array{bulan: string, jumlah: int}>
     */
    private function trenUnduhan(int $bulan): array
    {
        $zona = config('prism.zona_waktu_tampilan');
        $awal = now($zona)->startOfMonth()->subMonths($bulan - 1)->toImmutable();
        $hitung = PernyataanUnduhan::where('created_at', '>=', $awal->utc())
            ->selectRaw("to_char((created_at at time zone 'UTC') at time zone ?, 'YYYY-MM') as bulan, count(*) as jumlah", [$zona])
            ->groupBy('bulan')
            ->pluck('jumlah', 'bulan');

        return collect(range(0, $bulan - 1))
            ->map(fn (int $i) => $awal->addMonths($i)->format('Y-m'))
            ->map(fn (string $b) => ['bulan' => $b, 'jumlah' => (int) ($hitung[$b] ?? 0)])
            ->all();
    }

    /**
     * GET /api/rekap/anomali — unduhan yang ditandai anomali (FR-161). Hanya penanda untuk ditinjau;
     * unduhan tetap sah. Bisa disaring per jenis, divisi, dan pengguna.
     */
    public function anomali(Request $request)
    {
        $filter = $request->validate([
            'jenis' => ['nullable', Rule::in(DeteksiAnomali::JENIS)],
            'divisi_id' => 'nullable|uuid',
            'user_id' => 'nullable|integer',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        return PernyataanUnduhan::with(['user:id,name,email', 'dataset:id,judul,periode'])
            ->whereNotNull('anomali')
            ->when($filter['jenis'] ?? null, fn ($q, $j) => $q->whereJsonContains('anomali', $j))
            ->when($filter['divisi_id'] ?? null, fn ($q, $d) => $q->where('divisi_id', $d))
            ->when($filter['user_id'] ?? null, fn ($q, $u) => $q->where('user_id', $u))
            ->orderByDesc('created_at')
            ->paginate($filter['per_page'] ?? 25)
            ->withQueryString()
            ->through(fn (PernyataanUnduhan $u) => [
                'id' => $u->id,
                'created_at' => $u->created_at,
                'user' => ['id' => $u->user->id, 'name' => $u->user->name, 'email' => $u->user->email],
                'divisi_id' => $u->divisi_id,
                'divisi_nama' => $u->divisi_nama,
                'dataset' => ['id' => $u->dataset->id, 'judul' => $u->dataset->judul, 'periode' => $u->dataset->periode->format('Y-m')],
                'tujuan_penggunaan' => $u->tujuan_penggunaan,
                'anomali' => $u->anomali,
                'ip_address' => $u->ip_address,
            ]);
    }

    // GET /api/rekap/divisi (API-091) — satu baris per distribusi dataset terpilih (default terbit terbaru)
    public function divisi(Request $request)
    {
        $filter = $request->validate([
            'dataset_id' => 'nullable|uuid|exists:dataset,id',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);
        $datasetId = $filter['dataset_id'] ?? $this->datasetTerbaru()?->id;

        $hasil = Distribusi::query()
            ->where('dataset_id', $datasetId)
            ->with(['divisi:id,nama', 'divisi.riwayat', 'paketKolom' => fn ($query) => $query->withCount(PaketKolom::hitunganKolom()), 'pemberianAkses:id,mode'])
            ->withCount('unduhan as jumlah_unduhan')
            ->withMax('unduhan as unduhan_terakhir_pada', 'created_at')
            ->addSelect(['pengunduh_terakhir_id' => PernyataanUnduhan::select('user_id')
                ->whereColumn('distribusi_id', 'distribusi.id')
                ->orderByDesc('created_at')
                ->limit(1)])
            ->orderBy(DB::table('divisi')->select('nama')->whereColumn('divisi.id', 'distribusi.divisi_id'))
            ->orderBy('distribusi.id')
            ->paginate($filter['per_page'] ?? 25)
            ->withQueryString();

        $pengunduh = User::whereIn('id', $hasil->pluck('pengunduh_terakhir_id')->filter()->unique())->get(['id', 'name'])->keyBy('id');

        return $hasil->through(fn (Distribusi $d) => [
            'id' => $d->id,
            // Nama divisi saat data dibagikan (BR-006)
            'divisi' => ['id' => $d->divisi_id, 'nama' => $d->divisi->namaPada($d->tersedia_pada)],
            'paket_kolom' => ['id' => $d->paket_kolom_id, 'jumlah_kolom' => (int) $d->paketKolom->jumlah_kolom],
            'mode' => $d->pemberianAkses->mode,
            'status_efektif' => $d->status_efektif,
            'berlaku_sampai' => $d->berlaku_sampai,
            'jumlah_unduhan' => (int) $d->jumlah_unduhan,
            'pengunduh_terakhir' => $d->pengunduh_terakhir_id ? $pengunduh[$d->pengunduh_terakhir_id]->only(['id', 'name']) : null,
            'unduhan_terakhir_pada' => $d->unduhan_terakhir_pada ? Carbon::parse($d->unduhan_terakhir_pada) : null,
        ]);
    }

    // GET /api/rekap/pengguna (API-092) — per pengunduh & divisi (snapshot nama saat unduh)
    public function pengguna(Request $request)
    {
        $filter = $request->validate([
            // Tanggal menurut WIB, seperti yang dilihat pengguna
            'dari' => 'nullable|date_format:Y-m-d',
            'sampai' => 'nullable|date_format:Y-m-d|after_or_equal:dari',
            'divisi_id' => 'nullable|uuid',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);
        $zona = config('prism.zona_waktu_tampilan');
        $sampai = isset($filter['sampai']) ? Carbon::parse($filter['sampai'], $zona) : Carbon::now($zona);
        $dari = isset($filter['dari']) ? Carbon::parse($filter['dari'], $zona) : $sampai->copy()->subDays(29);

        $hasil = PernyataanUnduhan::query()
            ->select('user_id', 'divisi_id', 'divisi_nama')
            ->selectRaw('count(*) as jumlah_unduhan')
            ->selectRaw('count(distinct dataset_id) as jumlah_dataset')
            ->selectRaw('max(created_at) as unduhan_terakhir_pada')
            ->whereBetween('created_at', [$dari->startOfDay()->utc(), $sampai->endOfDay()->utc()])
            ->when($filter['divisi_id'] ?? null, fn ($q, $id) => $q->where('divisi_id', $id))
            ->groupBy('user_id', 'divisi_id', 'divisi_nama')
            ->orderByDesc('jumlah_unduhan')
            ->orderByDesc('unduhan_terakhir_pada')
            ->orderBy('user_id')
            ->paginate($filter['per_page'] ?? 25)
            ->withQueryString();

        $user = User::whereIn('id', $hasil->pluck('user_id')->unique())->get(['id', 'name', 'email'])->keyBy('id');

        return $hasil->through(fn (PernyataanUnduhan $baris) => [
            'user' => $user[$baris->user_id]->only(['id', 'name', 'email']),
            'divisi' => $baris->divisi_id ? ['id' => $baris->divisi_id, 'nama' => $baris->divisi_nama] : null,
            'jumlah_unduhan' => (int) $baris->jumlah_unduhan,
            'jumlah_dataset' => (int) $baris->jumlah_dataset,
            'unduhan_terakhir_pada' => Carbon::parse($baris->unduhan_terakhir_pada),
        ]);
    }

    // GET /api/rekap/beranda — angka ringkas & aktivitas terakhir untuk Dashboard (desain 2026-11).
    // Label objek dimuat sekali per jenis (tanpa query per baris).
    public function beranda()
    {
        $log = AuditLog::query()
            ->with('user:id,name,role')
            ->whereIn('action', self::AKSI_AKTIVITAS)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        $datasetId = $log->map(fn (AuditLog $l) => $l->object_type === 'Dataset' ? $l->object_id : ($l->metadata['dataset_id'] ?? null))
            ->filter()->unique()->values();
        $dataset = Dataset::whereIn('id', $datasetId)->get(['id', 'judul'])->keyBy('id');
        $pemberian = PemberianAkses::with('divisi:id,nama')
            ->whereIn('id', $log->where('object_type', 'PemberianAkses')->pluck('object_id'))
            ->get(['id', 'divisi_id'])->keyBy('id');
        $berakses = PemberianAkses::where('status', 'aktif')->select('divisi_id');

        return response()->json([
            'statistik' => [
                'dataset_terbit' => Dataset::where('status', 'terbit')->count(),
                'divisi_berakses' => Divisi::whereIn('id', $berakses)->count(),
                'contoh_divisi' => Divisi::whereIn('id', $berakses)->orderBy('nama')->limit(3)->pluck('nama'),
                'unduhan_7_hari' => PernyataanUnduhan::where('created_at', '>=', now()->subDays(7))->count(),
            ],
            'aktivitas' => $log->map(fn (AuditLog $l) => [
                'id' => $l->id,
                'created_at' => $l->created_at,
                'action' => $l->action,
                'pelaku' => $l->user ? [
                    'id' => $l->user->id,
                    'nama' => $l->user->name,
                    'peran' => $l->user->role,
                    // Snapshot nama divisi pengunduh saat kejadian (BR-006)
                    'divisi' => $l->action === 'data_diunduh' ? ($l->metadata['divisi'] ?? null) : null,
                ] : null,
                'objek' => $this->objekAktivitas($l, $dataset, $pemberian),
            ])->values(),
        ]);
    }

    private const AKSI_AKTIVITAS = [
        'data_diunduh', 'dataset_diunggah', 'dataset_diterbitkan', 'dataset_dibatalkan', 'dataset_ditarik',
        'akses_diberikan', 'akses_dicabut', 'pernyataan_template_dibuat',
        'permintaan_diajukan', 'permintaan_disetujui', 'permintaan_ditolak',
    ];

    private function objekAktivitas(AuditLog $l, $dataset, $pemberian): array
    {
        return match ($l->object_type) {
            'PernyataanUnduhan' => [
                'jenis' => 'unduhan',
                'id' => $l->object_id,
                'label' => $dataset->get($l->metadata['dataset_id'] ?? '')?->judul,
                'dataset_id' => $l->metadata['dataset_id'] ?? null,
            ],
            'Dataset' => ['jenis' => 'dataset', 'id' => $l->object_id, 'label' => $dataset->get($l->object_id)?->judul],
            'PemberianAkses' => [
                'jenis' => 'akses',
                'id' => $l->object_id,
                'label' => $pemberian->get($l->object_id)?->divisi?->nama ?? ($l->metadata['divisi'] ?? null),
            ],
            'PermintaanData' => ['jenis' => 'permintaan', 'id' => $l->object_id, 'label' => isset($l->metadata['nomor']) ? '#'.$l->metadata['nomor'] : null],
            'PernyataanTemplate' => ['jenis' => 'pernyataan', 'id' => $l->object_id, 'label' => isset($l->metadata['versi']) ? (string) $l->metadata['versi'] : null],
            default => ['jenis' => 'lain', 'id' => $l->object_id, 'label' => null],
        };
    }

    private function datasetTerbaru(): ?Dataset
    {
        return Dataset::where('status', 'terbit')->orderByDesc('diterbitkan_pada')->first();
    }
}
