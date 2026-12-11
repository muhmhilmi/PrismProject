<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\AlasanRequest;
use App\Http\Requests\ImporDatasetRequest;
use App\Http\Requests\UnggahDatasetRequest;
use App\Http\Resources\DatasetResource;
use App\Jobs\ImporDatasetJob;
use App\Models\AuditLog;
use App\Models\Dataset;
use App\Models\DatasetKolom;
use App\Models\DatasetLembar;
use App\Models\Lembar;
use App\Services\DistribusiService;
use App\Services\HasilPencocokanHeader;
use App\Services\HeaderMatcher;
use App\Services\ImporDatasetService;
use App\Services\PembacaExcel;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

// Dataset: satu file Excel pegawai per periode (FR-040…046). Admin HR mengelola;
// Pimpinan hanya melihat daftar & detail metadata, tanpa isi baris (A-04, AC-043-3).
class DatasetController extends Controller
{
    // GET /api/dataset — terbaru dulu, paginasi
    public function index(Request $request)
    {
        $filter = $request->validate([
            'status' => 'nullable|in:draft,siap,terbit,dibatalkan,ditarik',
            'periode_dari' => 'nullable|date_format:Y-m',
            'periode_sampai' => 'nullable|date_format:Y-m',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        return Dataset::with(['pengunggah:id,name', 'jenisData:lembar.id,nama,is_utama'])
            ->withCount(['distribusi as jumlah_distribusi_aktif' => fn ($query) => $query->aktifEfektif()])
            ->when($filter['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filter['periode_dari'] ?? null, fn ($query, $dari) => $query->where('periode', '>=', "{$dari}-01"))
            ->when($filter['periode_sampai'] ?? null, fn ($query, $sampai) => $query->where('periode', '<=', "{$sampai}-01"))
            ->orderByDesc('periode')
            ->orderByDesc('created_at')
            ->paginate($filter['per_page'] ?? 25)
            ->withQueryString()
            ->through(fn (Dataset $dataset) => new DatasetResource($dataset));
    }

    // GET /api/dataset/{dataset} — metadata, pemetaan kolom, ringkasan validasi
    public function show(Dataset $dataset)
    {
        return new DatasetResource($this->muatDetail($dataset));
    }

    // POST /api/dataset/{dataset}/konfirmasi-kualitas — Admin HR menyatakan temuan kritis sudah diperiksa (FR-111)
    public function konfirmasiKualitas(AlasanRequest $request, Dataset $dataset)
    {
        $dataset = DB::transaction(function () use ($request, $dataset) {
            $dataset = Dataset::kunci($dataset->id, ['siap']);
            $this->pastikanPemisahanTugas($dataset, $request);
            if (! $dataset->perluKonfirmasiKualitas()) {
                throw new BusinessRuleException('KUALITAS_TIDAK_PERLU_KONFIRMASI');
            }

            $dataset->kualitas_dikonfirmasi_oleh = $request->user()->id;
            $dataset->kualitas_dikonfirmasi_pada = now();
            $dataset->alasan_konfirmasi_kualitas = $request->validated('alasan');
            $dataset->save();

            AuditLog::record('kualitas_dikonfirmasi', $dataset, [
                'alasan' => $dataset->alasan_konfirmasi_kualitas,
                'temuan_kritis' => collect($dataset->kualitas['temuan'] ?? [])->where('tingkat', 'kritis')->pluck('kode')->values()->all(),
            ]);

            return $dataset;
        });

        return new DatasetResource($this->muatDetail($dataset));
    }

    // FR-112: bila aktif, pengunggah tidak boleh mengonfirmasi/menerbitkan datasetnya sendiri
    private function pastikanPemisahanTugas(Dataset $dataset, Request $request): void
    {
        if (config('prism.pemisahan_tugas') && $dataset->diunggah_oleh === $request->user()->id) {
            throw new BusinessRuleException('PEMISAHAN_TUGAS', status: 403);
        }
    }

    // POST /api/dataset/{dataset}/terbitkan — siap → terbit (FR-044)
    public function terbitkan(Request $request, Dataset $dataset, DistribusiService $distribusi)
    {
        $path = null;
        $distribusiDibuat = 0;

        $dataset = DB::transaction(function () use ($request, $dataset, $distribusi, &$path, &$distribusiDibuat) {
            $dataset = Dataset::kunci($dataset->id, ['siap']);
            $this->pastikanPemisahanTugas($dataset, $request);
            // FR-111: temuan kritis wajib dikonfirmasi lebih dulu
            if ($dataset->perluKonfirmasiKualitas()) {
                throw new BusinessRuleException('KUALITAS_PERLU_KONFIRMASI');
            }

            // BR-034 (v5): satu periode boleh punya beberapa dataset terbit (mis. Data Pegawai & LHKPN),
            // asalkan jenis datanya tidak sama. Koreksi jenis data yang sudah terbit: Tarik dulu.
            // Kunci per periode agar dua penerbitan bersamaan tidak lolos pemeriksaan ini berdua.
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['dataset_terbit:'.$dataset->periode->format('Y-m')]);
            $jenis = $dataset->jenisDataDiimpor();
            $bentrok = Dataset::where('periode', $dataset->periode)->where('status', 'terbit')->whereKeyNot($dataset->id)->get(['id', 'judul', 'lembar_acuan_id'])
                ->map(fn (Dataset $lain) => [$lain, array_values(array_intersect($jenis, $lain->jenisDataDiimpor()))])
                ->first(fn ($pasangan) => $pasangan[1] !== []);
            if ($bentrok !== null) {
                [$lain, $sama] = $bentrok;
                throw new BusinessRuleException('PERIODE_SUDAH_TERBIT', __('pesan.PERIODE_SUDAH_TERBIT', [
                    'lembar' => Lembar::whereIn('id', $sama)->orderBy('urutan')->pluck('nama')->implode(', '), 'judul' => $lain->judul,
                ]), extra: ['dataset_id' => $lain->id, 'judul' => $lain->judul]);
            }

            $path = $dataset->path_file_sementara;
            $dataset->status = 'terbit';
            $dataset->diterbitkan_oleh = auth()->id();
            $dataset->diterbitkan_pada = now();
            $dataset->path_file_sementara = null;
            $dataset->save();

            // FR-053: divisi dengan akses recurring langsung menerima dataset ini, dalam
            // transaksi yang sama — gagal membuat distribusi berarti dataset tidak terbit (EC-15)
            $distribusiDibuat = $distribusi->turunkanRecurring($dataset);

            AuditLog::record('dataset_diterbitkan', $dataset, [
                'jumlah_baris' => $dataset->jumlah_baris,
                'distribusi_dibuat' => $distribusiDibuat,
            ]);

            return $dataset;
        });

        // A-25: file asli tidak disimpan lagi setelah terbit; isi tetap ada di dataset_baris
        $this->hapusFileSementara($path);

        return response()->json([
            ...(new DatasetResource($this->muatDetail($dataset)))->resolve(),
            'distribusi_dibuat' => $distribusiDibuat,
        ]);
    }

    // POST /api/dataset/{dataset}/batalkan — draft/siap → dibatalkan; baris dihapus, metadata tetap (FR-045)
    public function batalkan(Dataset $dataset)
    {
        $path = null;

        $dataset = DB::transaction(function () use ($dataset, &$path) {
            $dataset = Dataset::kunci($dataset->id, ['draft', 'siap']);
            $statusSebelum = $dataset->status;

            $barisDihapus = DB::table('dataset_baris')->where('dataset_id', $dataset->id)->delete();

            $path = $dataset->path_file_sementara;
            $dataset->status = 'dibatalkan';
            $dataset->ditutup_oleh = auth()->id();
            $dataset->ditutup_pada = now();
            $dataset->path_file_sementara = null;
            $dataset->impor_status = null;
            $dataset->impor_galat = null;
            $dataset->save();

            AuditLog::record('dataset_dibatalkan', $dataset, [
                'status_sebelum' => $statusSebelum,
                'baris_dihapus' => $barisDihapus,
            ]);

            return $dataset;
        });

        $this->hapusFileSementara($path);

        return new DatasetResource($this->muatDetail($dataset));
    }

    // GET /api/dataset/{dataset}/pratinjau — cuplikan workbook privat untuk Admin HR.
    // Hanya tersedia selama file sumber masih disimpan (draft/siap); tidak pernah membuka isi ke Pimpinan.
    public function pratinjau(Dataset $dataset, PembacaExcel $pembaca)
    {
        abort_unless(in_array($dataset->status, ['draft', 'siap'], true) && $dataset->path_file_sementara, 404);

        $disk = Storage::disk('local');
        abort_unless($disk->exists($dataset->path_file_sementara), 404);

        $posisi = (int) request()->query('sheet', 1);
        abort_unless($posisi >= 1 && $posisi <= PembacaExcel::LEMBAR_MAKS, 404);

        return response()->json([
            'nama_file' => $dataset->nama_file_asli,
            'ukuran_file' => $dataset->ukuran_file,
            'batas_baris_per_sheet' => 30,
            'lembar' => $pembaca->pratinjau($disk->path($dataset->path_file_sementara), $posisi, 30),
        ])->header('Cache-Control', 'private, no-store');
    }

    // POST /api/dataset — unggah file, baca nama & header setiap sheet, buat dataset draft (FR-040; v3).
    // Isi baris belum dibaca; impor dilakukan setelah pemetaan sheet & kolom ditinjau (FR-041/042).
    public function store(UnggahDatasetRequest $request, PembacaExcel $pembaca, HeaderMatcher $matcher)
    {
        $data = $request->validated();
        $file = $request->file('file');
        $id = (string) Str::uuid();

        // Nama acak, di disk privat (tidak bisa diakses lewat web), bukan nama asli
        $path = $file->storeAs('unggahan', "{$id}.xlsx", 'local');
        if ($path === false) {
            throw new RuntimeException('File unggahan gagal disimpan.');
        }

        try {
            $sheet = $this->petakanSheet($pembaca->struktur(Storage::disk('local')->path($path)), $matcher);

            $dataset = $this->simpan($id, $data, $file, $path, $sheet, $request->user()->id);
        } catch (Throwable $e) {
            // File yang ditolak tidak boleh tertinggal di server
            Storage::disk('local')->delete($path);

            throw $e;
        }

        // Digabung langsung: additional() akan membungkus respons dengan "data"
        return response()->json([
            ...(new DatasetResource($this->muatDetail($dataset)))->resolve($request),
            'peringatan' => $this->peringatan($dataset),
        ], 201);
    }

    // POST /api/dataset/{dataset}/impor — terapkan keputusan sheet & kolom lalu impor baris (FR-041, FR-042).
    // v3: file besar diimpor di latar belakang (202), progresnya terbaca di GET /api/dataset/{id}.
    public function impor(ImporDatasetRequest $request, Dataset $dataset, ImporDatasetService $service)
    {
        $keputusan = $request->validated('keputusan');
        $keputusanLembar = $request->validated('keputusan_lembar') ?? [];

        if (in_array($dataset->impor_status, ['antre', 'berjalan'], true)) {
            throw new BusinessRuleException('IMPOR_SEDANG_BERJALAN');
        }

        if ($this->imporDiLatar($dataset)) {
            $jumlah = Dataset::whereKey($dataset->id)->where('status', 'draft')
                ->where(fn ($q) => $q->whereNull('impor_status')->orWhere('impor_status', 'gagal'))
                ->update(['impor_status' => 'antre', 'impor_galat' => null]);
            // Dua klik "Impor" bersamaan: hanya satu yang masuk antrean
            if ($jumlah === 0) {
                throw new BusinessRuleException($dataset->status === 'draft' ? 'IMPOR_SEDANG_BERJALAN' : 'STATUS_TIDAK_SESUAI');
            }

            ImporDatasetJob::dispatch($dataset->id, $keputusan, $keputusanLembar, $request->user()->id, $request->ip());

            return (new DatasetResource($this->muatDetail($dataset->refresh())))->response()->setStatusCode(202);
        }

        // EC-05: proses tetap selesai walau browser terputus; 3.000×132 ± puluhan detik
        ignore_user_abort(true);
        // Hanya menaikkan batas waktu (PHP-FPM default 30 detik). Batas 0 = tanpa batas (CLI,
        // test) dibiarkan, karena set_time_limit berlaku untuk sisa proses, bukan satu request.
        $batasDetik = (int) ini_get('max_execution_time');
        if ($batasDetik !== 0 && $batasDetik < 120) {
            set_time_limit(120);
        }

        $dataset = $service->impor($dataset, $keputusan, $keputusanLembar);

        return new DatasetResource($this->muatDetail($dataset));
    }

    // File kecil tetap langsung (hasil & galat seketika); latar hanya bila ada queue worker
    private function imporDiLatar(Dataset $dataset): bool
    {
        return config('queue.default') !== 'sync'
            && $dataset->ukuran_file >= config('prism.impor_latar_mulai_kb') * 1024;
    }

    /**
     * v3: kenali jenis data setiap sheet dari namanya, lalu cocokkan header dengan kolom jenis data itu.
     * File satu sheet selalu dianggap data pokok pegawai (perilaku sebelum v3). Sheet tanpa header diabaikan.
     *
     * @param  array<int, array{posisi: int, nama: string, header: array}>  $struktur
     * @return array<int, array{posisi: int, nama: string, status: string, lembar: ?Lembar, hasil: ?HasilPencocokanHeader}>
     */
    private function petakanSheet(array $struktur, HeaderMatcher $matcher): array
    {
        $tunggal = count($struktur) === 1;

        return array_map(function (array $sheet) use ($matcher, $tunggal) {
            $adaHeader = array_filter($sheet['header'], fn ($h) => HeaderMatcher::normalisasi((string) $h) !== '') !== [];
            if (! $adaHeader) {
                return [...$sheet, 'status' => 'abaikan', 'lembar' => null, 'hasil' => null];
            }

            // v5: nama sheet umum ("Sheet1") bisa berisi data apa saja (mis. LHKPN), jadi hanya dianggap
            // jenis data yang dikenali bila judul kolomnya memang cocok; file satu sheet bernama lain yang
            // belum dikenal dianggap data pokok hanya bila judul kolomnya cocok dengan data pokok.
            // Selain itu sheet berstatus "baru" dan Admin yang memilih jenis datanya.
            $lembar = Lembar::dariNamaSheet($sheet['nama']);
            $namaUmum = preg_match('/^(sheet|lembar|worksheet)\s*\d*$/i', trim($sheet['nama'])) === 1;
            if ($lembar !== null && $namaUmum && $lembar->is_active && ! $this->judulCocok($sheet['header'], $lembar, $matcher)) {
                $lembar = null;
            } elseif ($lembar === null && $tunggal && $this->judulCocok($sheet['header'], Lembar::utama(), $matcher, ketat: true)) {
                $lembar = Lembar::utama();
            }
            $status = match (true) {
                $lembar === null => 'baru',
                $lembar->is_active => 'dikenal',
                default => 'nonaktif',
            };

            $hasil = $matcher->cocokkan($sheet['header'], $status === 'dikenal' ? $lembar : null, tanpaLembar: true);
            if ($status === 'dikenal') {
                $hasil->pastikanSah(wajibNip: $lembar->is_utama, sheet: $tunggal ? null : $sheet['nama']);
            }

            return [...$sheet, 'status' => $status, 'lembar' => $lembar, 'hasil' => $hasil];
        }, $struktur);
    }

    /**
     * Minimal 30% judul kolom sheet dikenali sebagai kolom jenis data itu. Bila tidak $ketat, jenis
     * data yang kolomnya belum banyak (< 3, mis. baru dibuat) selalu dianggap cocok.
     */
    private function judulCocok(array $header, Lembar $lembar, HeaderMatcher $matcher, bool $ketat = false): bool
    {
        if (! $ketat && $lembar->kolom()->where('is_active', true)->count() < 3) {
            return true;
        }
        // Kolom kunci (NIP) ada di hampir semua sheet, jadi tidak dihitung sebagai tanda kecocokan
        $pemetaan = array_filter($matcher->cocokkan($header, $lembar, tanpaLembar: true)->pemetaan,
            fn (array $p) => $p['master_kolom']?->id === null || $p['master_kolom']->id !== $lembar->kolom_kunci_id);
        $dikenal = count(array_filter($pemetaan, fn (array $p) => $p['status_pemetaan'] === 'dikenal'));

        return $pemetaan === [] || $dikenal / count($pemetaan) >= 0.3;
    }

    private function simpan(string $id, array $data, UploadedFile $file, string $path, array $sheet, int $userId): Dataset
    {
        return DB::transaction(function () use ($id, $data, $file, $path, $sheet, $userId) {
            $utama = collect($sheet)->first(fn (array $s) => $s['status'] === 'dikenal' && $s['lembar']->is_utama);
            $hilang = fn (?HasilPencocokanHeader $hasil) => $hasil?->kolomHilang
                ->map(fn ($kolom) => ['master_kolom_id' => $kolom->id, 'kode' => $kolom->kode, 'nama' => $kolom->nama])
                ->values()->all() ?? [];

            $dataset = new Dataset([
                'judul' => $data['judul'],
                'periode' => Carbon::createFromFormat('!Y-m', $data['periode']),
                'nama_file_asli' => $this->namaFileAman($file->getClientOriginalName()),
                'ukuran_file' => $file->getSize(),
                'hash_file' => hash_file('sha256', Storage::disk('local')->path($path)),
                'path_file_sementara' => $path,
                'diunggah_oleh' => $userId,
            ]);
            $dataset->id = $id;
            $dataset->status = 'draft';
            // Kolom hilang data pokok (tampilan lama); per sheet ada di dataset_lembar
            $dataset->kolom_hilang = $hilang($utama['hasil'] ?? null);
            $dataset->save();

            foreach ($sheet as $s) {
                $lembarFile = new DatasetLembar([
                    'dataset_id' => $dataset->id,
                    'posisi' => $s['posisi'],
                    'nama_sheet' => Str::limit($s['nama'], 255, ''),
                    'status_pemetaan' => $s['status'],
                    'lembar_id' => $s['lembar']?->id,
                ]);
                $lembarFile->kolom_hilang = $s['status'] === 'dikenal' ? $hilang($s['hasil']) : [];
                $lembarFile->save();

                if ($s['hasil'] !== null) {
                    DatasetKolom::insert(array_map(fn (array $p) => [
                        'dataset_id' => $dataset->id,
                        'dataset_lembar_id' => $lembarFile->id,
                        'posisi' => $p['posisi'],
                        'header_asli' => $p['header_asli'],
                        'status_pemetaan' => $p['status_pemetaan'],
                        'master_kolom_id' => $p['master_kolom']?->id,
                    ], $s['hasil']->pemetaan));
                }
            }

            // Nama file boleh dicatat, isi file tidak (NFR-PR04)
            AuditLog::record('dataset_diunggah', $dataset, [
                'judul' => $dataset->judul,
                'periode' => $data['periode'],
                'nama_file_asli' => $dataset->nama_file_asli,
                'ukuran_file' => $dataset->ukuran_file,
                'hash_file' => $dataset->hash_file,
                'jumlah_kolom' => $utama === null ? [] : $utama['hasil']->jumlahPerStatus(),
                'jumlah_kolom_hilang' => count($dataset->kolom_hilang),
                'jumlah_sheet' => count($sheet),
                'sheet' => collect($sheet)->countBy('status')->all(),
            ]);

            return $dataset;
        });
    }

    // AC-040-7: file identik pernah diunggah ke dataset yang tidak dibatalkan
    private function peringatan(Dataset $dataset): array
    {
        $sama = Dataset::where('hash_file', $dataset->hash_file)
            ->whereKeyNot($dataset->id)
            ->where('status', '!=', 'dibatalkan')
            ->latest()
            ->first(['id', 'judul']);

        return $sama ? [['code' => 'FILE_PERNAH_DIUNGGAH', 'dataset_id' => $sama->id, 'judul' => $sama->judul]] : [];
    }

    // POST /api/dataset/{dataset}/tarik — terbit → ditarik; hak unduh dicabut, baris data tetap (FR-046)
    public function tarik(AlasanRequest $request, Dataset $dataset, DistribusiService $service)
    {
        $dicabut = $service->tarikDataset($dataset, $request->validated('alasan'), $request->user());

        return response()->json([
            ...(new DatasetResource($this->muatDetail($dataset->fresh())))->resolve($request),
            'distribusi_dicabut' => $dicabut,
        ]);
    }

    // Detail lengkap untuk respons satu dataset: pemetaan, pelaku transisi, ringkasan distribusi
    private function muatDetail(Dataset $dataset): Dataset
    {
        return $dataset
            ->load(['lembar.lembar:id,kode,nama,is_utama,kolom_kunci_id', 'lembar.kolom.masterKolom', 'kolom.masterKolom', 'pengunggah:id,name', 'penerbit:id,name', 'penutup:id,name', 'pengonfirmasiKualitas:id,name'])
            ->loadCount([
                'distribusi as distribusi_aktif' => fn ($query) => $query->aktifEfektif(),
                'distribusi as distribusi_kedaluwarsa' => fn ($query) => $query->berstatusEfektif('kedaluwarsa'),
                'distribusi as distribusi_dicabut' => fn ($query) => $query->where('status', 'dicabut'),
            ]);
    }

    // Dipanggil setelah transaksi selesai: bila transaksi gagal, file tetap ada
    private function hapusFileSementara(?string $path): void
    {
        if ($path !== null) {
            Storage::disk('local')->delete($path);
        }
    }

    // Hanya nama file (tanpa folder), tanpa karakter kontrol, maks 255 karakter
    private function namaFileAman(string $nama): string
    {
        $nama = preg_replace('/[\x00-\x1F\x7F]/u', '', basename(str_replace('\\', '/', $nama)));

        return Str::limit($nama, 255, '') ?: 'dataset.xlsx';
    }
}
