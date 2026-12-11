<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\AuditLog;
use App\Models\Dataset;
use App\Models\Distribusi;
use App\Models\KamusSinonim;
use App\Models\MasterKolom;
use App\Models\Notifikasi;
use App\Models\PemberianAkses;
use App\Models\PermintaanData;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Permintaan data PIC → keputusan Admin HR (FR-120…FR-125).
 *
 * v4 (tanpa ML): PIC menulis kriteria pegawai & data yang dibutuhkan dengan kata-kata sendiri, tanpa
 * melihat daftar kolom (struktur data rahasia perusahaan). PencocokPermintaan menyarankan kolom &
 * syarat baris kepada Admin HR, yang memeriksa, mengubah bila perlu, lalu menyetujui atau menolak. Persetujuan memakai mekanisme yang sudah ada (pemberian
 * akses sekali/recurring, ubah paket, cabut), sehingga unduhan tetap wajib pernyataan + audit.
 */
class PermintaanService
{
    public const MAKS_NILAI_PER_KOLOM = 2000;

    public function __construct(private DistribusiService $distribusi) {}

    public function ajukan(User $pic, array $data): PermintaanData
    {
        return DB::transaction(function () use ($pic, $data) {
            $this->pastikanTargetMilikDivisi($pic, $data);

            $permintaan = PermintaanData::create([
                'jenis' => $data['jenis'],
                'user_id' => $pic->id,
                'divisi_id' => $pic->divisi_id,
                'kebutuhan' => $data['kebutuhan'] ?? null,
                'kriteria' => array_values(array_filter(array_map('trim', $data['kriteria'] ?? []), 'strlen')) ?: null,
                'data_diminta' => array_values(array_filter(array_map('trim', $data['data_diminta'] ?? []), 'strlen')) ?: null,
                'mode' => $data['jenis'] === 'akses_baru' ? ($data['mode'] ?? 'sekali') : null,
                'dataset_id' => $data['dataset_id'] ?? null,
                'distribusi_id' => $data['distribusi_id'] ?? null,
                'pemberian_akses_id' => $data['pemberian_akses_id'] ?? null,
                'tujuan' => $data['tujuan'],
            ]);
            // nomor diisi sequence database
            $permintaan->refresh();

            AuditLog::record('permintaan_diajukan', $permintaan, [
                'nomor' => $permintaan->nomor,
                'jenis' => $permintaan->jenis,
                'divisi_id' => $pic->divisi_id,
                'kriteria' => $permintaan->kriteria,
                'data_diminta' => $permintaan->data_diminta,
            ]);

            Notifikasi::kirim(Notifikasi::peran(['admin_hr']), 'permintaan_baru', [
                'nomor' => $permintaan->nomor,
                'jenis' => $permintaan->jenis,
                'divisi' => $pic->divisi?->nama,
            ], "/permintaan/{$permintaan->id}");

            return $permintaan;
        });
    }

    // Target perpanjangan/perubahan/pencabutan wajib milik divisi PIC sendiri (BR-122)
    private function pastikanTargetMilikDivisi(User $pic, array $data): void
    {
        if (! empty($data['distribusi_id']) && Distribusi::whereKey($data['distribusi_id'])->value('divisi_id') !== $pic->divisi_id) {
            throw new BusinessRuleException('BUKAN_DIVISI_ANDA', status: 403);
        }
        if (! empty($data['pemberian_akses_id'])) {
            $akses = PemberianAkses::find($data['pemberian_akses_id']);
            if ($akses?->divisi_id !== $pic->divisi_id) {
                throw new BusinessRuleException('BUKAN_DIVISI_ANDA', status: 403);
            }
            if ($akses->status !== 'aktif') {
                throw new BusinessRuleException('STATUS_TIDAK_SESUAI');
            }
        }
    }

    // Dataset acuan untuk nilai & pratinjau: dataset yang diminta, atau terbit terbaru
    public function datasetAcuan(PermintaanData $permintaan): ?Dataset
    {
        $id = $permintaan->dataset_id ?? $permintaan->distribusi?->dataset_id;

        return $id
            ? Dataset::whereKey($id)->whereNull('data_dimusnahkan_pada')->first()
            : Dataset::pokokTerbaru();
    }

    /**
     * Nilai unik per kolom dalam satu dataset (satu query). Hanya untuk kolom dapat_difilter.
     *
     * @param  array<int, string>  $kode
     * @return array<string, array<int, string>>
     */
    public function nilaiUnik(Dataset $dataset, array $kode, int $batas = self::MAKS_NILAI_PER_KOLOM): array
    {
        if ($kode === []) {
            return [];
        }

        $tanda = implode(', ', array_fill(0, count($kode), '?'));

        return collect(DB::select(
            "SELECT key, value FROM (
                SELECT key, value, row_number() OVER (PARTITION BY key ORDER BY value) AS rn FROM (
                    SELECT DISTINCT e.key, btrim(e.value) AS value
                    FROM dataset_baris b, jsonb_each_text(b.data) e
                    WHERE b.dataset_id = ? AND e.key IN ({$tanda}) AND btrim(e.value) <> ''
                ) d
             ) t WHERE rn <= ? ORDER BY key, value",
            // v5: nilai kolom data pokok dibaca dari file data pokok (file LHKPN saja memakai data pokok terkait)
            [FilterBaris::datasetPokok($dataset->id) ?? $dataset->id, ...$kode, $batas],
        ))->groupBy('key')->map(fn ($v) => $v->pluck('value')->all())->all();
    }

    /**
     * Pilihan syarat pegawai untuk satu kolom (v4): nilai yang ada di dataset acuan + kamus istilah
     * Admin (mis. "magister" → S2), untuk pencarian toleran salah ketik di formulir.
     *
     * @return array{dataset: ?array, nilai: array<int, string>, sinonim: array<int, array{frasa: string, nilai: string}>}
     */
    public function pilihanNilai(MasterKolom $kolom, ?Dataset $dataset, int $batas = 500): array
    {
        return [
            'dataset' => $dataset ? ['id' => $dataset->id, 'judul' => $dataset->judul, 'periode' => $dataset->periode->format('Y-m')] : null,
            'nilai' => $dataset ? ($this->nilaiUnik($dataset, [$kolom->kode], $batas)[$kolom->kode] ?? []) : [],
            'sinonim' => KamusSinonim::where('master_kolom_id', $kolom->id)->whereNotNull('nilai')->orderBy('frasa')->limit(500)->get(['frasa', 'nilai'])
                ->map(fn (KamusSinonim $k) => ['frasa' => $k->frasa, 'nilai' => $k->nilai])->all(),
        ];
    }

    /**
     * Saran pencocokan untuk Admin HR (v4): kolom dari "data yang dibutuhkan" dan syarat pegawai
     * dari kriteria, dicocokkan dengan nama kolom & nilai di dataset acuan.
     *
     * @return array{kolom: array<int, array>, syarat: array<int, array>}
     */
    public function saran(PermintaanData $permintaan, ?Dataset $dataset): array
    {
        $pencocok = new PencocokPermintaan;
        $kriteria = $permintaan->kriteria ?? [];
        $nilai = $kriteria !== [] && $dataset ? $this->nilaiUnik($dataset, FilterBaris::kolomDapatDifilter()->all()) : [];

        return [
            'kolom' => $pencocok->kolom($permintaan->data_diminta ?? []),
            'syarat' => $pencocok->syarat($kriteria, $nilai),
        ];
    }

    /**
     * Rancangan keputusan untuk formulir Admin: kolom & syarat terbaik dari saran (+ kolom kunci).
     * Kriteria yang hanya cocok sebagian tidak dimasukkan ke syarat baris.
     * Perubahan cakupan memakai paket & syarat akses yang sedang berlaku sebagai dasar.
     *
     * @param  array{kolom: array<int, array>, syarat: array<int, array>}  $saran
     * @return array{kolom: array<int, string>, samarkan: array<int, string>, filter_baris: ?array}
     */
    public function rancangan(PermintaanData $permintaan, array $saran): array
    {
        // kolom_diminta: pilihan kolom langsung pada permintaan sebelum v4
        $kolom = collect($permintaan->kolom_diminta ?? [])
            ->merge(collect($saran['kolom'])->map(fn ($f) => $f['kandidat'][0]['kode'] ?? null)->filter());
        // Hanya kriteria yang seluruh katanya ditemukan; yang sebagian saja tetap tampil sebagai saran
        // tetapi tidak dimasukkan otomatis, agar syarat yang keliru tidak mempersempit data diam-diam
        $kelompok = collect($saran['syarat'])->filter(fn ($k) => $k['syarat'] !== [] && $k['tak_terpetakan'] === [])
            ->map(fn ($k) => ['label' => mb_substr($k['teks'], 0, 200), 'dan' => array_map(fn ($s) => ['kolom' => $s['kolom'], 'operator' => $s['operator'], 'nilai' => $s['nilai']], array_slice($k['syarat'], 0, FilterBaris::MAKS_SYARAT))])
            ->values()->take(FilterBaris::MAKS_KELOMPOK)->all();
        $filter = $kelompok === [] ? null : ['atau' => $kelompok];
        $samarkan = [];
        if ($permintaan->jenis === 'perubahan_cakupan' && $permintaan->pemberianAkses) {
            $paket = $permintaan->pemberianAkses->paketKolom->kolom()->get(['kode']);
            $kolom = $paket->pluck('kode')->merge($kolom);
            $samarkan = $paket->filter(fn ($k) => $k->pivot->samarkan)->pluck('kode')->all();
            $filter ??= $permintaan->pemberianAkses->filter_baris;
        }
        $kolom = $kolom->merge(MasterKolom::where('is_kunci', true)->pluck('kode'))->unique()->values();

        return [
            'kolom' => MasterKolom::whereIn('kode', $kolom)->where('is_active', true)->orderBy('lembar_id')->orderBy('urutan')->pluck('kode')->all(),
            'samarkan' => $samarkan,
            'filter_baris' => $filter,
        ];
    }

    /**
     * @param  array{kolom_ids?: array<int, int>, samarkan_ids?: array<int, int>, filter_baris?: ?array, mode?: string, dataset_id?: ?string, catatan?: ?string}  $data
     */
    public function setujui(PermintaanData $permintaan, User $admin, array $data): PermintaanData
    {
        return DB::transaction(function () use ($permintaan, $admin, $data) {
            $permintaan = $this->kunciMenunggu($permintaan);
            $catatan = trim("Permintaan #{$permintaan->nomor}. ".($data['catatan'] ?? ''));
            $hasilPemberian = null;
            $keputusan = [];

            switch ($permintaan->jenis) {
                case 'akses_baru':
                    $dataset = $data['mode'] === 'sekali' ? ($data['dataset_id'] ?? $this->datasetAcuan($permintaan)?->id) : null;
                    if ($data['mode'] === 'sekali' && $dataset === null) {
                        throw new BusinessRuleException('DATASET_BELUM_TERBIT');
                    }
                    $hasilPemberian = $this->distribusi->beriAkses([
                        'kolom_ids' => $data['kolom_ids'],
                        'samarkan_ids' => $data['samarkan_ids'] ?? [],
                        'divisi_ids' => [$permintaan->divisi_id],
                        'mode' => $data['mode'],
                        'dataset_id' => $dataset,
                        'catatan' => mb_substr($catatan, 0, 500),
                        'filter_baris' => $data['filter_baris'] ?? null,
                        'permintaan_data_id' => $permintaan->id,
                    ], $admin)->sole();
                    $keputusan = $this->ringkasKeputusan($data) + ['mode' => $data['mode'], 'dataset_id' => $dataset];
                    break;

                case 'perpanjangan':
                    $asal = $permintaan->distribusi()->with(['pemberianAkses.paketKolom', 'dataset'])->firstOrFail();
                    if ($asal->dataset->status !== 'terbit' || $asal->dataset->data_dimusnahkan_pada !== null) {
                        throw new BusinessRuleException('DATASET_BELUM_TERBIT');
                    }
                    $paket = $asal->pemberianAkses->paketKolom->kolom()->where('is_active', true)->get(['master_kolom.id']);
                    $hasilPemberian = $this->distribusi->beriAkses([
                        'kolom_ids' => $paket->pluck('id')->all(),
                        'samarkan_ids' => $paket->filter(fn ($k) => $k->pivot->samarkan)->pluck('id')->all(),
                        'divisi_ids' => [$permintaan->divisi_id],
                        'mode' => 'sekali',
                        'dataset_id' => $asal->dataset_id,
                        'catatan' => mb_substr($catatan, 0, 500),
                        'filter_baris' => $asal->pemberianAkses->filter_baris,
                        'permintaan_data_id' => $permintaan->id,
                    ], $admin)->sole();
                    $keputusan = ['dataset_id' => $asal->dataset_id, 'asal_pemberian_id' => $asal->pemberian_akses_id];
                    break;

                case 'perubahan_cakupan':
                    $this->distribusi->ubahPaket(
                        $permintaan->pemberianAkses, $data['kolom_ids'], mb_substr($catatan, 0, 500),
                        $data['samarkan_ids'] ?? [], $data['filter_baris'] ?? null, true,
                    );
                    $hasilPemberian = $permintaan->pemberianAkses;
                    $keputusan = $this->ringkasKeputusan($data);
                    break;

                case 'pencabutan':
                    $this->distribusi->cabut($permintaan->pemberianAkses, mb_substr("Permintaan PIC #{$permintaan->nomor}: {$permintaan->tujuan}", 0, 500), $admin);
                    $hasilPemberian = $permintaan->pemberianAkses;
                    break;
            }

            $permintaan->forceFill([
                'status' => 'disetujui',
                'keputusan' => $keputusan + ['catatan' => $data['catatan'] ?? null],
                'diputuskan_oleh' => $admin->id,
                'diputuskan_pada' => now(),
                'hasil_pemberian_akses_id' => $hasilPemberian?->id,
            ])->save();

            AuditLog::record('permintaan_disetujui', $permintaan, [
                'nomor' => $permintaan->nomor,
                'jenis' => $permintaan->jenis,
                'pemberian_akses_id' => $hasilPemberian?->id,
                'kolom' => $keputusan['kolom'] ?? null,
                'filter_baris' => $keputusan['filter_baris'] ?? null,
            ]);

            Notifikasi::kirim([$permintaan->user_id], 'permintaan_disetujui', [
                'nomor' => $permintaan->nomor, 'jenis' => $permintaan->jenis,
            ], '/permintaan-saya');

            return $permintaan;
        });
    }

    public function tolak(PermintaanData $permintaan, User $admin, string $alasan): PermintaanData
    {
        return DB::transaction(function () use ($permintaan, $admin, $alasan) {
            $permintaan = $this->kunciMenunggu($permintaan);
            $permintaan->forceFill([
                'status' => 'ditolak',
                'alasan_keputusan' => $alasan,
                'diputuskan_oleh' => $admin->id,
                'diputuskan_pada' => now(),
            ])->save();

            AuditLog::record('permintaan_ditolak', $permintaan, ['nomor' => $permintaan->nomor, 'alasan' => $alasan]);
            Notifikasi::kirim([$permintaan->user_id], 'permintaan_ditolak', ['nomor' => $permintaan->nomor, 'jenis' => $permintaan->jenis], '/permintaan-saya');

            return $permintaan;
        });
    }

    public function batalkan(PermintaanData $permintaan, User $pic): PermintaanData
    {
        return DB::transaction(function () use ($permintaan, $pic) {
            $permintaan = $this->kunciMenunggu($permintaan);
            if ($permintaan->user_id !== $pic->id) {
                throw new BusinessRuleException('TIDAK_BERWENANG', status: 403);
            }
            $permintaan->forceFill(['status' => 'dibatalkan'])->save();
            AuditLog::record('permintaan_dibatalkan', $permintaan, ['nomor' => $permintaan->nomor]);

            return $permintaan;
        });
    }

    private function kunciMenunggu(PermintaanData $permintaan): PermintaanData
    {
        $permintaan = PermintaanData::whereKey($permintaan->id)->lockForUpdate()->firstOrFail();
        if ($permintaan->status !== 'menunggu') {
            throw new BusinessRuleException('STATUS_TIDAK_SESUAI');
        }

        return $permintaan;
    }

    private function ringkasKeputusan(array $data): array
    {
        $kode = MasterKolom::whereIn('id', $data['kolom_ids'] ?? [])->orderBy('urutan')->pluck('kode', 'id');

        return [
            'kolom' => $kode->values()->all(),
            'samarkan' => collect($data['samarkan_ids'] ?? [])->map(fn ($id) => $kode[$id] ?? null)->filter()->values()->all(),
            'filter_baris' => $data['filter_baris'] ?? null,
        ];
    }
}
