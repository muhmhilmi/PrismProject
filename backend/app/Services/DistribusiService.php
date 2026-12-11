<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\AuditLog;
use App\Models\Dataset;
use App\Models\Distribusi;
use App\Models\Divisi;
use App\Models\MasterKolom;
use App\Models\Notifikasi;
use App\Models\PaketKolom;
use App\Models\PemberianAkses;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

// Pemberian akses & distribusi (FR-050…053, FR-046). Setiap aksi berjalan dalam satu
// transaksi: gagal di tengah → tidak ada pemberian/distribusi yang setengah jadi.
class DistribusiService
{
    // FR-070: jumlah distribusi per transaksi saat menandai kedaluwarsa
    public const BATCH_KEDALUWARSA = 500;

    // BR-050: tepat N×24 jam sejak tersedia
    public function hitungBerlakuSampai(CarbonInterface $mulai): CarbonImmutable
    {
        return CarbonImmutable::instance($mulai)->addDays(config('prism.masa_berlaku_hari'));
    }

    /**
     * FR-050: satu pemberian per divisi, atomik (BR-043). Recurring langsung menerima dataset
     * terbit terbaru bila ada (BR-046); sekali menerima dataset yang dipilih.
     *
     * v2: filter_baris (FR-131), samarkan_ids (FR-131), permintaan_data_id (FR-124) opsional.
     *
     * @param  array{kolom_ids: array<int, int>, divisi_ids: array<int, string>, mode: string, dataset_id?: ?string, catatan?: ?string, filter_baris?: ?array, samarkan_ids?: array<int, int>, permintaan_data_id?: ?string}  $data
     * @return Collection<int, PemberianAkses> beserta relasi distribusi yang dibuat
     */
    public function beriAkses(array $data, User $admin): Collection
    {
        try {
            return DB::transaction(function () use ($data, $admin) {
                $bermasalah = $this->divisiBermasalah($data);
                if ($bermasalah->isNotEmpty()) {
                    throw new BusinessRuleException('AKSES_SUDAH_ADA', extra: ['divisi_bermasalah' => $bermasalah->values()]);
                }

                // v5: recurring langsung menerima dataset terbit terbaru dari setiap jenis file yang memuat
                // kolom paketnya (mis. Data Pegawai Desember & LHKPN Desember)
                $datasetAwal = $data['mode'] === 'sekali'
                    ? collect([Dataset::findOrFail($data['dataset_id'])])
                    : $this->datasetTerbaruUntuk($data['kolom_ids']);
                $divisi = Divisi::whereIn('id', $data['divisi_ids'])->get()->keyBy('id');
                $kodeKolom = $this->kodeKolom($data['kolom_ids']);

                return collect($data['divisi_ids'])->map(function (string $divisiId) use ($data, $admin, $datasetAwal, $divisi, $kodeKolom) {
                    $pemberian = PemberianAkses::create([
                        'divisi_id' => $divisiId,
                        // Setiap divisi memegang salinan paketnya sendiri
                        'paket_kolom_id' => PaketKolom::buatPaket($data['kolom_ids'], $admin->id, $data['samarkan_ids'] ?? [])->id,
                        'mode' => $data['mode'],
                        'dataset_id' => $data['mode'] === 'sekali' ? $datasetAwal->first()->id : null,
                        'catatan' => $data['catatan'] ?? null,
                        'diberikan_oleh' => $admin->id,
                        'filter_baris' => $data['filter_baris'] ?? null,
                        'permintaan_data_id' => $data['permintaan_data_id'] ?? null,
                    ]);

                    AuditLog::record('akses_diberikan', $pemberian, [
                        'divisi_id' => $divisiId,
                        'divisi' => $divisi[$divisiId]->nama,
                        'paket_kolom_id' => $pemberian->paket_kolom_id,
                        'mode' => $pemberian->mode,
                        'dataset_id' => $pemberian->dataset_id,
                        'filter_baris' => $pemberian->filter_baris,
                        'permintaan_data_id' => $pemberian->permintaan_data_id,
                    ]);
                    AuditLog::record('paket_kolom_dibuat', $pemberian, [
                        'divisi' => $divisi[$divisiId]->nama,
                        'kolom' => $kodeKolom,
                        'kolom_disamarkan' => $this->kodeKolom($data['samarkan_ids'] ?? []),
                    ]);

                    $distribusi = $datasetAwal->flatMap(fn (Dataset $dataset) => $this->buatDistribusi($dataset, collect([$pemberian])))->values();
                    $pemberian->setRelation('distribusi', $distribusi);

                    return $pemberian;
                });
            });
        } catch (QueryException $e) {
            // Dua admin memberi akses yang sama bersamaan: index unik menolak yang kedua
            if (str_contains($e->getMessage(), 'pemberian_akses_recurring_aktif_unik') || str_contains($e->getMessage(), 'distribusi_aktif_unik')) {
                throw new BusinessRuleException('AKSES_SUDAH_ADA', extra: ['divisi_bermasalah' => $this->divisiBermasalah($data)->values()]);
            }

            throw $e;
        }
    }

    /**
     * Mengganti isi paket kolom satu akses divisi. Divisi lain tidak terpengaruh, dan unduhan
     * yang sudah terjadi tetap tersimpan di bukti; perubahan berlaku pada unduhan berikutnya.
     * v2: penyamaran per kolom dan filter baris ikut diganti bila $ubahFilter.
     *
     * @param  array<int, int>  $kolomIds
     * @param  array<int, int>  $samarkanIds
     */
    public function ubahPaket(PemberianAkses $pemberian, array $kolomIds, ?string $catatan, array $samarkanIds = [], ?array $filter = null, bool $ubahFilter = false): void
    {
        DB::transaction(function () use ($pemberian, $kolomIds, $catatan, $samarkanIds, $filter, $ubahFilter) {
            $pemberian = PemberianAkses::whereKey($pemberian->id)->lockForUpdate()->firstOrFail();
            if ($pemberian->status !== 'aktif') {
                throw new BusinessRuleException('STATUS_TIDAK_SESUAI');
            }

            $samarSebelum = $pemberian->paketKolom->kolom()->wherePivot('samarkan', true)->pluck('master_kolom.id')->all();
            $perubahan = $pemberian->paketKolom->kolom()->sync(PaketKolom::isiPivot($kolomIds, $samarkanIds));
            $pemberian->catatan = $catatan;
            if ($ubahFilter) {
                $pemberian->filter_baris = $filter;
            }
            $catatanBerubah = $pemberian->isDirty('catatan');
            $filterBerubah = $pemberian->isDirty('filter_baris');
            $pemberian->save();

            $samarSesudah = array_map('intval', $samarkanIds);
            $samarBerubah = array_values(array_diff($samarSesudah, $samarSebelum)) || array_values(array_diff(array_intersect($samarSebelum, $kolomIds), $samarSesudah));

            if ($perubahan['attached'] || $perubahan['detached'] || $catatanBerubah || $filterBerubah || $samarBerubah) {
                AuditLog::record('paket_kolom_diubah', $pemberian, [
                    'divisi' => $pemberian->divisi->nama,
                    'kolom_ditambah' => $this->kodeKolom($perubahan['attached']),
                    'kolom_dihapus' => $this->kodeKolom($perubahan['detached']),
                    'kolom_disamarkan' => $this->kodeKolom($samarSesudah),
                    'filter_baris' => $filterBerubah ? $pemberian->filter_baris : null,
                ]);
            }
        });
    }

    // Audit memakai kode kolom, yang tetap walau nama kolom diganti
    private function kodeKolom(array $ids): array
    {
        return MasterKolom::whereIn('id', $ids)->orderBy('urutan')->pluck('kode')->all();
    }

    /**
     * FR-053: dipanggil di dalam transaksi terbit. Hanya recurring aktif dengan divisi
     * aktif (BR-045). Distribusi aktif yang identik dilewati (BR-049).
     */
    public function turunkanRecurring(Dataset $dataset): int
    {
        return $this->buatDistribusi($dataset, $this->pemberianRecurringLayak($dataset)->get())->count();
    }

    // Untuk konfirmasi Terbitkan: berapa divisi yang akan menerima dataset (SCR-11)
    public function jumlahPenerimaRecurring(?Dataset $dataset = null): int
    {
        // Per divisi: recurring hasil permintaan (BR-125) tidak menambah jumlah divisi
        return $this->pemberianRecurringLayak($dataset)->distinct()->count('divisi_id');
    }

    /**
     * v5: dataset terbit terbaru per jenis file (jenis data acuan) yang memuat jenis data kolom paket.
     *
     * @param  array<int, int>  $kolomIds
     * @return Collection<int, Dataset>
     */
    private function datasetTerbaruUntuk(array $kolomIds): Collection
    {
        $lembarPaket = MasterKolom::whereIn('id', $kolomIds)->distinct()->pluck('lembar_id')->map(fn ($id) => (int) $id)->all();

        return Dataset::where('status', 'terbit')->whereNull('data_dimusnahkan_pada')
            ->orderByDesc('periode')->orderByDesc('diterbitkan_pada')->get()
            ->unique(fn (Dataset $d) => $d->lembar_acuan_id ?? 0)
            ->filter(fn (Dataset $d) => array_intersect($lembarPaket, $d->jenisDataDiimpor()) !== [])
            ->values();
    }

    // BR-045: recurring aktif dengan divisi aktif. v5: hanya yang paketnya memuat minimal satu kolom
    // yang ada di dataset — divisi yang hanya berhak atas Data Pegawai tidak menerima file LHKPN.
    private function pemberianRecurringLayak(?Dataset $dataset = null): Builder
    {
        return PemberianAkses::query()
            ->where('mode', 'recurring')
            ->where('status', 'aktif')
            ->whereHas('divisi', fn ($q) => $q->where('is_active', true))
            ->when($dataset, fn ($q) => $q->whereIn('paket_kolom_id', DB::table('paket_kolom_isi')
                ->join('master_kolom', 'master_kolom.id', '=', 'paket_kolom_isi.master_kolom_id')
                ->whereIn('master_kolom.lembar_id', $dataset->jenisDataDiimpor())->select('paket_kolom_isi.paket_kolom_id')));
    }

    /**
     * Mengaktifkan kembali akses yang dicabut dengan membuat baris akses baru beserta salinan
     * paketnya. Baris lama tetap tercatat dicabut (BR-047), dan divisi menerima masa berlaku baru:
     * recurring dari dataset terbit terbaru, sekali dari dataset semula.
     */
    public function aktifkanKembali(PemberianAkses $pemberian, string $alasan, User $admin): PemberianAkses
    {
        return DB::transaction(function () use ($pemberian, $alasan, $admin) {
            $asal = PemberianAkses::with(['divisi', 'dataset'])->whereKey($pemberian->id)->lockForUpdate()->firstOrFail();
            if ($asal->status !== 'dicabut') {
                throw new BusinessRuleException('STATUS_TIDAK_SESUAI');
            }
            if (! $asal->divisi->is_active) {
                throw new BusinessRuleException('DIVISI_TIDAK_AKTIF');
            }
            if ($asal->mode === 'sekali' && $asal->dataset->status !== 'terbit') {
                throw new BusinessRuleException('DATASET_BELUM_TERBIT');
            }

            $kolomIds = $asal->paketKolom->kolom()->where('is_active', true)->pluck('master_kolom.id')->all();
            if ($kolomIds === []) {
                throw new BusinessRuleException('PAKET_KOLOM_TANPA_KOLOM_AKTIF');
            }

            $baru = $this->beriAkses([
                'kolom_ids' => $kolomIds,
                'divisi_ids' => [$asal->divisi_id],
                'mode' => $asal->mode,
                'dataset_id' => $asal->dataset_id,
                'catatan' => $asal->catatan,
            ], $admin)->sole();

            AuditLog::record('akses_diaktifkan_kembali', $baru, [
                'divisi' => $asal->divisi->nama,
                'asal_pemberian_id' => $asal->id,
                'alasan' => $alasan,
            ]);

            return $baru;
        });
    }

    // FR-052: baris yang dicabut bersifat final (BR-047). Mengembalikan jumlah distribusi dicabut.
    public function cabut(PemberianAkses $pemberian, string $alasan, User $admin): int
    {
        return DB::transaction(function () use ($pemberian, $alasan, $admin) {
            $pemberian = PemberianAkses::whereKey($pemberian->id)->lockForUpdate()->firstOrFail();
            if ($pemberian->status !== 'aktif') {
                throw new BusinessRuleException('STATUS_TIDAK_SESUAI');
            }

            $pemberian->status = 'dicabut';
            $pemberian->dicabut_oleh = $admin->id;
            $pemberian->dicabut_pada = now();
            $pemberian->alasan_cabut = $alasan;
            $pemberian->save();

            $dicabut = $this->cabutDistribusi(Distribusi::where('pemberian_akses_id', $pemberian->id));

            AuditLog::record('akses_dicabut', $pemberian, ['alasan' => $alasan, 'distribusi_dicabut' => $dicabut]);

            // FR-140: PIC divisi tahu aksesnya dicabut (alasan tidak disertakan; dapat ditanyakan ke Admin)
            Notifikasi::kirim(Notifikasi::picDivisi($pemberian->divisi_id), 'akses_dicabut', [
                'mode' => $pemberian->mode,
            ], '/katalog');

            return $dicabut;
        });
    }

    // FR-046: terbit → ditarik. Baris data tetap disimpan (jejak unduhan). BR-048.
    public function tarikDataset(Dataset $dataset, string $alasan, User $admin): int
    {
        return DB::transaction(function () use ($dataset, $alasan, $admin) {
            $dataset = Dataset::kunci($dataset->id, ['terbit']);

            $dataset->status = 'ditarik';
            $dataset->ditutup_oleh = $admin->id;
            $dataset->ditutup_pada = now();
            $dataset->alasan_tutup = $alasan;
            $dataset->save();

            $dicabut = $this->cabutDistribusi(Distribusi::where('dataset_id', $dataset->id));

            // Pemberian sekali untuk dataset ini sudah tidak punya tujuan lagi
            $selesai = PemberianAkses::where('dataset_id', $dataset->id)->where('mode', 'sekali')->where('status', 'aktif')
                ->update(['status' => 'selesai', 'updated_at' => now()]);

            $divisiTerdampak = Distribusi::where('dataset_id', $dataset->id)->where('status', 'dicabut')->distinct()->pluck('divisi_id');
            foreach ($divisiTerdampak as $divisiId) {
                Notifikasi::kirim(Notifikasi::picDivisi($divisiId), 'dataset_ditarik', ['judul' => $dataset->judul], '/data-saya');
            }

            AuditLog::record('dataset_ditarik', $dataset, [
                'alasan' => $alasan,
                'distribusi_dicabut' => $dicabut,
                'pemberian_sekali_selesai' => $selesai,
            ]);

            return $dicabut;
        });
    }

    // AC-050-3: divisi yang sudah punya recurring aktif, atau distribusi aktif untuk dataset itu.
    // BR-125: akses hasil permintaan bersifat tambahan, jadi tidak pernah bermasalah di sini.
    private function divisiBermasalah(array $data): Collection
    {
        if (! empty($data['permintaan_data_id'])) {
            return collect();
        }

        $ids = $data['divisi_ids'];

        $sudahAda = $data['mode'] === 'recurring'
            ? PemberianAkses::whereIn('divisi_id', $ids)->where('mode', 'recurring')->where('status', 'aktif')->pluck('divisi_id')
            : Distribusi::aktifEfektif()->whereIn('divisi_id', $ids)->where('dataset_id', $data['dataset_id'])->pluck('divisi_id');
        $alasan = $data['mode'] === 'recurring' ? 'recurring_aktif' : 'distribusi_aktif';

        return Divisi::whereIn('id', $sudahAda->unique())->orderBy('nama')->get(['id', 'nama'])
            ->map(fn (Divisi $d) => ['id' => $d->id, 'nama' => $d->nama, 'alasan' => $alasan]);
    }

    /**
     * Satu distribusi per pemberian untuk dataset ini; yang identik dengan distribusi
     * aktif lain dilewati (BR-049) dan dicatat di log aplikasi.
     *
     * @param  Collection<int, PemberianAkses>  $pemberian
     * @return Collection<int, Distribusi> distribusi yang benar-benar dibuat
     */
    private function buatDistribusi(Dataset $dataset, Collection $pemberian): Collection
    {
        if ($pemberian->isEmpty()) {
            return collect();
        }

        // Distribusi "aktif" yang masa berlakunya sudah lewat jangan menghalangi yang baru
        $this->kedaluwarsakan(Distribusi::where('dataset_id', $dataset->id));

        $sekarang = CarbonImmutable::now();
        $baris = $pemberian->map(fn (PemberianAkses $p) => [
            'id' => (string) Str::uuid7(),
            'pemberian_akses_id' => $p->id,
            'dataset_id' => $dataset->id,
            'divisi_id' => $p->divisi_id,
            'paket_kolom_id' => $p->paket_kolom_id,
            'dari_permintaan' => $p->permintaan_data_id !== null,
            'tersedia_pada' => $sekarang,
            'berlaku_sampai' => $this->hitungBerlakuSampai($sekarang),
            'status' => 'aktif',
            'created_at' => $sekarang,
            'updated_at' => $sekarang,
        ]);

        $dibuat = DB::table('distribusi')->insertOrIgnore($baris->all());
        if ($dibuat < $baris->count()) {
            Log::info('Distribusi dilewati karena sudah ada distribusi aktif identik (BR-049)', [
                'dataset_id' => $dataset->id,
                'dilewati' => $baris->count() - $dibuat,
            ]);
        }

        $distribusi = Distribusi::with('divisi:id,nama')->whereIn('id', $baris->pluck('id'))->get();
        foreach ($distribusi as $d) {
            AuditLog::record('distribusi_dibuat', $d, [
                'divisi_id' => $d->divisi_id,
                'divisi' => $d->divisi->nama,
                'dataset_id' => $d->dataset_id,
                'berlaku_sampai' => $d->berlaku_sampai->toIso8601String(),
            ]);
        }

        // FR-140: PIC tiap divisi penerima diberi tahu (satu INSERT per divisi, tanpa email)
        if ($distribusi->isNotEmpty()) {
            $pic = User::where('role', 'pic_divisi')->where('is_active', true)
                ->whereIn('divisi_id', $distribusi->pluck('divisi_id'))->get(['id', 'divisi_id'])->groupBy('divisi_id');
            foreach ($distribusi as $d) {
                Notifikasi::kirim($pic->get($d->divisi_id, collect())->pluck('id'), 'dataset_tersedia', [
                    'judul' => $dataset->judul,
                    'periode' => $dataset->periode->format('Y-m'),
                    'berlaku_sampai' => $d->berlaku_sampai->toIso8601String(),
                ], '/data-saya', "distribusi:{$d->id}");
            }
        }

        return $distribusi;
    }

    /**
     * FR-070, BR-058: distribusi berstatus aktif yang masa berlakunya lewat → kedaluwarsa,
     * satu audit `distribusi_kedaluwarsa` per distribusi (aktor system). Dipakai scheduler
     * dan sebelum distribusi dibuat/dicabut, sehingga setiap transisi tercatat. Per batch;
     * baris yang sedang dikunci transaksi lain dilewati dan diproses pada putaran berikutnya.
     *
     * @param  Builder<Distribusi>|null  $cakupan  null = semua distribusi
     */
    public function kedaluwarsakan(?Builder $cakupan = null, int $batch = self::BATCH_KEDALUWARSA): int
    {
        $total = 0;
        do {
            $jumlah = DB::transaction(function () use ($cakupan, $batch) {
                $sekarang = now();
                $distribusi = ($cakupan ? clone $cakupan : Distribusi::query())
                    ->with('divisi:id,nama')
                    ->where('status', 'aktif')
                    ->where('berlaku_sampai', '<=', $sekarang)
                    ->orderBy('berlaku_sampai')
                    ->limit($batch)
                    ->lock('for update skip locked')
                    ->get();

                Distribusi::whereKey($distribusi->modelKeys())
                    ->update(['status' => 'kedaluwarsa', 'status_berubah_pada' => $sekarang, 'updated_at' => $sekarang]);
                foreach ($distribusi as $d) {
                    AuditLog::recordSystem('distribusi_kedaluwarsa', $d, [
                        'divisi_id' => $d->divisi_id,
                        'divisi' => $d->divisi->nama,
                        'dataset_id' => $d->dataset_id,
                        'berlaku_sampai' => $d->berlaku_sampai->toIso8601String(),
                    ]);
                }

                return $distribusi->count();
            });
            $total += $jumlah;
        } while ($jumlah === $batch);

        return $total;
    }

    // BR-058: pemberian sekali yang semua distribusinya sudah tidak aktif → selesai (aktor system)
    public function selesaikanPemberianSekali(): int
    {
        return DB::transaction(function () {
            $pemberian = PemberianAkses::with('divisi:id,nama')
                ->where('mode', 'sekali')
                ->where('status', 'aktif')
                ->whereHas('distribusi')
                ->whereDoesntHave('distribusi', fn ($q) => $q->where('status', 'aktif'))
                ->lock('for update skip locked')
                ->get();

            foreach ($pemberian as $p) {
                $p->status = 'selesai';
                $p->save();

                AuditLog::recordSystem('akses_selesai', $p, [
                    'divisi_id' => $p->divisi_id,
                    'divisi' => $p->divisi->nama,
                    'paket_kolom_id' => $p->paket_kolom_id,
                    'mode' => $p->mode,
                    'dataset_id' => $p->dataset_id,
                ]);
            }

            return $pemberian->count();
        });
    }

    // Distribusi yang masih berlaku → dicabut; yang sudah lewat waktu dicatat kedaluwarsa
    private function cabutDistribusi($query): int
    {
        $this->kedaluwarsakan($query);

        return (clone $query)->where('status', 'aktif')
            ->update(['status' => 'dicabut', 'status_berubah_pada' => now(), 'updated_at' => now()]);
    }
}
