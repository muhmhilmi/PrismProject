<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\BusinessRuleException;
use App\Exports\PenandaUnduhan;
use App\Http\Controllers\Controller;
use App\Http\Requests\UnduhRequest;
use App\Http\Resources\DataSayaResource;
use App\Models\AuditLog;
use App\Models\Distribusi;
use App\Models\Lembar;
use App\Models\MasterKolom;
use App\Models\Notifikasi;
use App\Models\PernyataanTemplate;
use App\Models\PernyataanUnduhan;
use App\Services\DeteksiAnomali;
use App\Services\EksporDistribusiService;
use App\Services\FilterBaris;
use App\Services\KolomDistribusi;
use App\Services\PermintaanService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Throwable;

// Data yang dibagikan ke divisi PIC (FR-060). Scope divisi selalu dari user yang login,
// tidak pernah dari parameter request (BR-052).
class DataSayaController extends Controller
{
    private const RELASI = ['dataset:id,judul,periode,status,jumlah_baris', 'pemberianAkses:id,permintaan_data_id,filter_baris', 'pemberianAkses.permintaan:id,nomor'];

    // GET /api/data-saya — yang masih bisa diunduh dulu; riwayat=1 menambah 90 hari terakhir
    public function index(Request $request)
    {
        $filter = $request->validate(['riwayat' => 'nullable|boolean']);

        $distribusi = Distribusi::with(self::RELASI)
            ->withCount('unduhan as jumlah_unduhan_divisi')
            ->where('divisi_id', $request->user()->divisi_id)
            ->when(
                (bool) ($filter['riwayat'] ?? false),
                fn ($query) => $query->where('tersedia_pada', '>=', now()->subDays(90)),
                fn ($query) => $query->aktifEfektif(),
            )
            ->orderByDesc('tersedia_pada')
            ->get()
            // Yang masih berlaku di atas, lalu riwayat
            ->sortBy(fn (Distribusi $d) => $d->status_efektif === 'aktif' ? 0 : 1)
            ->values();

        return DataSayaResource::collection($distribusi->each(
            fn (Distribusi $d) => $d->setAttribute('jumlah_kolom', KolomDistribusi::untuk($d)['kolom']->count())
        ));
    }

    // GET /api/data-saya/{distribusi} — kolom yang akan diunduh, untuk modal pernyataan
    public function show(Request $request, Distribusi $distribusi)
    {
        $this->pastikanDivisiSendiri($request, $distribusi);

        $distribusi->load(self::RELASI)->loadCount('unduhan as jumlah_unduhan_divisi');
        $kolom = KolomDistribusi::untuk($distribusi);
        $distribusi->setAttribute('jumlah_kolom', $kolom['kolom']->count());

        $filterAkses = $distribusi->pemberianAkses?->filter_baris;
        $namaLembar = Lembar::pluck('nama', 'id');
        $nama = $kolom['kolom']->pluck('nama', 'kode')->all() + MasterKolom::whereIn('kode', FilterBaris::kolomDipakai($filterAkses))->pluck('nama', 'kode')->all();

        return response()->json([
            ...(new DataSayaResource($distribusi))->resolve($request),
            'kolom' => $kolom['kolom']->map(fn ($k) => [
                ...$k->only(['kode', 'nama', 'klasifikasi', 'kategori', 'keterangan']),
                // v3: jenis data (sheet di file unduhan)
                'lembar' => $namaLembar[$k->lembar_id] ?? null,
                // FR-131/FR-151: tersamar di file; dapat dipakai untuk menyaring/meringkas
                'samarkan' => (bool) $k->pivot->samarkan,
                'dapat_disaring' => $k->dapat_difilter && ! $k->pivot->samarkan,
            ])->values(),
            // Kolom paket yang tidak ada di file bulan ini
            'kolom_tidak_tersedia' => $kolom['tidak_tersedia']->map(fn ($k) => $k->only(['kode', 'nama']))->values(),
            // Jumlah baris setelah filter akses divisi (bukan seluruh dataset)
            'jumlah_baris' => $filterAkses ? EksporDistribusiService::jumlahBaris($distribusi->dataset_id, [$filterAkses]) : $distribusi->dataset->jumlah_baris,
            'filter_akses' => FilterBaris::uraian($filterAkses, $nama, app()->getLocale()),
            'ambang_sel_kecil' => config('prism.ambang_sel_kecil'),
        ]);
    }

    // POST /api/data-saya/{distribusi}/pratinjau — jumlah baris untuk kolom/filter pilihan PIC (FR-151)
    public function pratinjau(Request $request, Distribusi $distribusi)
    {
        $this->pastikanBolehUnduh($request, $distribusi, catat: false);
        $filter = $this->filterPilihan($request, $distribusi);

        return response()->json([
            'jumlah_baris' => EksporDistribusiService::jumlahBaris($distribusi->dataset_id, [$distribusi->pemberianAkses?->filter_baris, $filter]),
        ]);
    }

    // GET /api/data-saya/{distribusi}/nilai/{kode} — nilai unik kolom yang boleh disaring (FR-151)
    public function nilai(Request $request, Distribusi $distribusi, string $kode, PermintaanService $permintaan)
    {
        $this->pastikanBolehUnduh($request, $distribusi, catat: false);
        $this->pastikanDapatDisaring($distribusi, [$kode]);

        $nilai = FilterBaris::terapkan(FilterBaris::barisPokok($distribusi->dataset_id), [$distribusi->pemberianAkses?->filter_baris])
            ->selectRaw('DISTINCT btrim(dataset_baris.data ->> ?) AS v', [$kode])
            ->whereRaw("coalesce(btrim(dataset_baris.data ->> ?), '') <> ''", [$kode])
            ->orderBy('v')->limit(500)->pluck('v');

        return response()->json(['nilai' => $nilai]);
    }

    /**
     * POST /api/data-saya/{distribusi}/agregasi — jumlah pegawai per kelompok, tanpa data per orang
     * (FR-153, BR-153). Kelompok dengan anggota di bawah ambang ditampilkan "< ambang" agar
     * individu tidak dapat dikenali. Tercatat di audit; tidak memerlukan pernyataan karena
     * tidak ada data pribadi yang keluar.
     */
    public function agregasi(Request $request, Distribusi $distribusi)
    {
        $data = $request->validate(['dimensi' => ['required', 'array', 'min:1', 'max:2'], 'dimensi.*' => ['string', 'distinct']]);
        $this->pastikanBolehUnduh($request, $distribusi, catat: false);
        $this->pastikanDapatDisaring($distribusi, $data['dimensi']);
        $filter = $this->filterPilihan($request, $distribusi);
        $ambang = config('prism.ambang_sel_kecil');

        $query = FilterBaris::terapkan(FilterBaris::barisPokok($distribusi->dataset_id), [$distribusi->pemberianAkses?->filter_baris, $filter]);
        foreach ($data['dimensi'] as $i => $kode) {
            $query->selectRaw("coalesce(nullif(btrim(dataset_baris.data ->> ?), ''), '—') AS d{$i}", [$kode])->groupByRaw("d{$i}");
        }
        $baris = $query->selectRaw('count(*) AS jumlah')->orderByDesc('jumlah')->limit(1000)->get();

        AuditLog::record('agregasi_dilihat', $distribusi, [
            'dataset_id' => $distribusi->dataset_id,
            'dimensi' => $data['dimensi'],
            'filter' => $filter,
            'jumlah_kelompok' => $baris->count(),
        ]);

        return response()->json([
            'dimensi' => $data['dimensi'],
            'ambang' => $ambang,
            'total' => (int) $baris->sum('jumlah'),
            'kelompok' => $baris->map(fn ($b) => [
                'nilai' => array_map(fn ($i) => $b->{"d{$i}"}, array_keys($data['dimensi'])),
                // Sel kecil disembunyikan (BR-153)
                'jumlah' => $b->jumlah >= $ambang ? (int) $b->jumlah : null,
            ])->values(),
        ]);
    }

    // Kolom harus ada di paket aktif divisi, dapat difilter, dan tidak disamarkan (BR-151)
    private function pastikanDapatDisaring(Distribusi $distribusi, array $kode): void
    {
        $boleh = KolomDistribusi::dapatDisaring(KolomDistribusi::untuk($distribusi)['kolom'])->pluck('kode')->all();
        if (array_diff($kode, $boleh) !== []) {
            throw new BusinessRuleException('FILTER_KOLOM_TIDAK_BOLEH', status: 422);
        }
    }

    private function filterPilihan(Request $request, Distribusi $distribusi): ?array
    {
        $distribusi->loadMissing(['dataset', 'paketKolom', 'pemberianAkses']);
        $boleh = KolomDistribusi::dapatDisaring(KolomDistribusi::untuk($distribusi)['kolom'])->pluck('kode')->all();

        return FilterBaris::validasi($request->input('filter'), 'filter', $boleh);
    }

    // POST /api/data-saya/{distribusi}/unduh — setiap unduhan (termasuk ulang) = pernyataan
    // baru + bukti baru (FR-061). Urutan: validasi → kewenangan → file → bukti → kirim.
    public function unduh(UnduhRequest $request, Distribusi $distribusi, EksporDistribusiService $ekspor, DeteksiAnomali $deteksi)
    {
        $data = $request->validated();
        $this->pastikanBolehUnduh($request, $distribusi);

        // BR-053: harus menyetujui teks versi yang aktif saat ini
        $template = PernyataanTemplate::aktif();
        if ($template === null || $template->id !== $data['pernyataan_template_id']) {
            throw new BusinessRuleException('PERNYATAAN_BERUBAH');
        }

        // Paket sangat lebar (hingga 132 kolom) butuh ±250 MB; hanya dinaikkan, tidak diturunkan
        $this->pastikanMemori('512M');

        // FR-064: id & waktu bukti ditetapkan lebih dulu agar sama dengan yang tercantum di file
        $user = $request->user();
        $penanda = new PenandaUnduhan(
            id: (new PernyataanUnduhan)->newUniqueId(),
            nama: $user->name,
            email: $user->email,
            divisi: $distribusi->divisi->nama,
            waktu: now(),
            tujuan: $data['tujuan_penggunaan'],
            versi: $template->versi,
            bahasa: $data['bahasa'],
        );

        // v2 (FR-151): kolom pilihan harus bagian dari paket saat ini; filter hanya kolom yang boleh disaring
        $kolomPaket = KolomDistribusi::untuk($distribusi)['kolom'];
        $kolomPilihan = $data['kolom'] ?? null;
        if ($kolomPilihan !== null && array_diff($kolomPilihan, $kolomPaket->pluck('kode')->all()) !== []) {
            throw new BusinessRuleException('KOLOM_DI_LUAR_PAKET', status: 422);
        }
        $filterPilihan = $this->filterPilihan($request, $distribusi);
        $nama = MasterKolom::pluck('nama', 'kode')->all();
        $filterAkses = $distribusi->pemberianAkses?->filter_baris;
        $penanda = new PenandaUnduhan(
            id: $penanda->id, nama: $penanda->nama, email: $penanda->email, divisi: $penanda->divisi,
            waktu: $penanda->waktu, tujuan: $penanda->tujuan, versi: $penanda->versi, bahasa: $penanda->bahasa,
            cakupanBaris: collect([FilterBaris::uraian($filterAkses, $nama, $data['bahasa']), FilterBaris::uraian($filterPilihan, $nama, $data['bahasa'])])
                ->filter()->implode($data['bahasa'] === 'en' ? ' AND ' : ' DAN ') ?: null,
            kolomDisamarkan: $kolomPaket->filter(fn ($k) => $k->pivot->samarkan && ($kolomPilihan === null || in_array($k->kode, $kolomPilihan, true)))->pluck('nama')->values()->all(),
        );
        // FR-161: penanda anomali (hanya menandai, tidak memblokir)
        $anomali = $deteksi->periksa($user, $data['tujuan_penggunaan'], $penanda->waktu);

        // EC-16: file dibuat lebih dulu; gagal di sini → tidak ada bukti yang tercatat
        $file = $ekspor->ekspor($distribusi, $penanda, $kolomPilihan, $filterPilihan);
        try {
            $bukti = DB::transaction(function () use ($request, $distribusi, $template, $data, $file, $penanda, $anomali) {
                $bukti = PernyataanUnduhan::make([
                    'distribusi_id' => $distribusi->id,
                    'user_id' => $request->user()->id,
                    'peran_pengunduh' => 'pic_divisi',
                    'divisi_id' => $distribusi->divisi_id,
                    'divisi_nama' => $distribusi->divisi->nama,
                    'dataset_id' => $distribusi->dataset_id,
                    'paket_kolom_id' => $distribusi->paket_kolom_id,
                    'pernyataan_template_id' => $template->id,
                    'pernyataan_versi' => $template->versi,
                    'bahasa' => $data['bahasa'],
                    'setuju' => true,
                    'tujuan_penggunaan' => $data['tujuan_penggunaan'],
                    'kolom_diunduh' => $file['kolom'],
                    'jumlah_baris' => $file['jumlah_baris'],
                    'nama_file' => $file['nama_file'],
                    'hash_file' => $file['hash_file'],
                    'ip_address' => (string) $request->ip(),
                    'user_agent' => mb_substr((string) $request->userAgent(), 0, 500) ?: null,
                    'filter_baris' => array_values(array_filter($file['filter'])) ?: null,
                    'kolom_disamarkan' => $file['kolom_disamarkan'] ?: null,
                    'anomali' => $anomali ?: null,
                ])->forceFill(['id' => $penanda->id, 'created_at' => $penanda->waktu]);
                $bukti->save();

                // Tujuan penggunaan disimpan di bukti, bukan di audit (BR-061)
                AuditLog::record('data_diunduh', $bukti, [
                    'distribusi_id' => $distribusi->id,
                    'dataset_id' => $distribusi->dataset_id,
                    'divisi_id' => $distribusi->divisi_id,
                    'divisi' => $distribusi->divisi->nama,
                    'jumlah_kolom' => count($file['kolom']),
                    'jumlah_baris' => $file['jumlah_baris'],
                    'pernyataan_versi' => $template->versi,
                    'hash_file' => $file['hash_file'],
                    'difilter' => array_filter($file['filter']) !== [],
                    'anomali' => $anomali,
                ]);

                return $bukti;
            });
        } catch (Throwable $e) {
            File::delete($file['path']);

            throw $e;
        }

        if ($anomali !== []) {
            Notifikasi::kirim(Notifikasi::peran(['admin_hr', 'pimpinan']), 'anomali_unduhan', [
                'nama' => $user->name,
                'divisi' => $distribusi->divisi->nama,
                'anomali' => $anomali,
            ], '/anomali');
        }

        return response()->download($file['path'], $file['nama_file'], [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'X-Pernyataan-Id' => $bukti->id,
            'Cache-Control' => 'no-store',
        ])
            // download() menandai respons "public"; file berisi data pribadi tidak boleh disimpan cache bersama
            ->setPrivate()
            ->deleteFileAfterSend();
    }

    // BR-052, diperiksa pada setiap request tanpa bergantung scheduler. Penolakan 403/410
    // dicatat (unduh_ditolak) di luar transaksi agar tidak ikut dibatalkan.
    private function pastikanBolehUnduh(Request $request, Distribusi $distribusi, bool $catat = true): void
    {
        $distribusi->loadMissing(['dataset', 'divisi', 'pemberianAkses']);

        $alasan = match (true) {
            $distribusi->divisi_id !== $request->user()->divisi_id => 'BUKAN_DIVISI_ANDA',
            $distribusi->status_efektif !== 'aktif', $distribusi->dataset->status !== 'terbit',
            $distribusi->dataset->data_dimusnahkan_pada !== null => 'DISTRIBUSI_TIDAK_AKTIF',
            default => null,
        };

        if ($alasan !== null) {
            if ($catat) {
                AuditLog::record('unduh_ditolak', $distribusi, ['alasan' => $alasan]);
            }

            throw new BusinessRuleException($alasan, status: $alasan === 'BUKAN_DIVISI_ANDA' ? 403 : 410);
        }
    }

    private function pastikanMemori(string $minimum): void
    {
        $batas = ini_parse_quantity(ini_get('memory_limit'));
        if ($batas !== -1 && $batas < ini_parse_quantity($minimum)) {
            ini_set('memory_limit', $minimum);
        }
    }

    // UUID tidak bisa ditebak, tetapi tetap dicek: hanya divisi penerima yang boleh melihat
    private function pastikanDivisiSendiri(Request $request, Distribusi $distribusi): void
    {
        if ($distribusi->divisi_id !== $request->user()->divisi_id) {
            throw new BusinessRuleException('BUKAN_DIVISI_ANDA', status: 403);
        }
    }
}
