<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\AuditLog;
use App\Models\Dataset;
use App\Models\DatasetKolom;
use App\Models\DatasetLembar;
use App\Models\Lembar;
use App\Models\LembarAlias;
use App\Models\MasterKolom;
use App\Models\MasterKolomAlias;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use RuntimeException;
use Throwable;

/**
 * Impor baris dataset draft (FR-041, FR-042; v3 banyak sheet). Keputusan sheet & kolom baru, insert
 * baris, dan perubahan status ada dalam SATU transaksi: gagal di tengah → tidak ada jenis data, kolom,
 * alias, maupun baris yang tertinggal, dan dataset tetap draft (AC-042-5).
 *
 * Keputusan sheet yang belum dikenal ($keputusanLembar, per posisi sheet):
 *  - lembar_baru: jenis data baru; semua headernya menjadi kolom baru (default sensitif, belum ditinjau)
 *  - alias: sheet ini adalah jenis data yang sudah ada dengan nama sheet lain; header yang belum dikenal
 *    di jenis data itu otomatis menjadi kolom baru
 *  - abaikan: isi sheet tidak disimpan
 * Header baru di sheet yang sudah dikenal tetap wajib diputuskan satu per satu (BR-038), $keputusan
 * per (lembar = posisi sheet, posisi kolom). Tanpa "lembar" berarti sheet data pokok (kompatibel v2).
 */
class ImporDatasetService
{
    protected int $ukuranChunk = 500;

    // Lokasi baris yang sedang diproses, untuk pesan IMPOR_GAGAL
    private ?int $barisSaatIni = null;

    private ?string $sheetSaatIni = null;

    private bool $banyakSheet = false;

    public function __construct(private PembacaExcel $pembaca, private HeaderMatcher $matcher) {}

    /**
     * @param  array<int, array{posisi: int, aksi: string, lembar?: ?int, nama?: ?string, klasifikasi?: ?string, tipe_data?: ?string, kategori?: ?string, master_kolom_id?: ?int}>  $keputusan
     * @param  array<int, array{posisi: int, aksi: string, nama?: ?string, lembar_id?: ?int}>  $keputusanLembar
     * @param  ?Closure(array): void  $progres  dipanggil berkala (impor latar)
     */
    public function impor(Dataset $dataset, array $keputusan, array $keputusanLembar = [], ?Closure $progres = null): Dataset
    {
        $mulai = microtime(true);

        try {
            return DB::transaction(function () use ($dataset, $keputusan, $keputusanLembar, $progres, $mulai) {
                $dataset = $this->kunci($dataset);
                $sheet = $dataset->lembar()->with(['lembar', 'kolom.masterKolom'])->get();

                $lembarDiterapkan = $this->terapkanKeputusanLembar($dataset, $sheet, collect($keputusanLembar)->keyBy('posisi')->all());
                $utama = $this->tentukanAcuan($sheet);
                $diterapkan = $this->terapkanKeputusanKolom($dataset, $sheet, $keputusan, $utama);
                $this->tetapkanKunciLembarBaru($sheet);

                $ringkasan = $this->bacaBaris($dataset, $sheet, $progres);

                foreach ($sheet->filter->diimpor() as $s) {
                    $s->jumlah_baris = $ringkasan[$s->posisi]->jumlahBaris();
                    $s->ringkasan_validasi = $ringkasan[$s->posisi]->hasil();
                    $s->save();
                }

                $pokok = $ringkasan[$utama->posisi];
                $dataset->status = 'siap';
                $dataset->jumlah_baris = $pokok->jumlahBaris();
                // v5: jenis data yang mewakili file (data pokok bila ada)
                $dataset->lembar_acuan_id = $utama->lembar_id;
                $dataset->ringkasan_validasi = $pokok->hasil();
                $dataset->kolom_hilang = $utama->kolom_hilang ?? [];
                $dataset->diimpor_pada = now();
                $dataset->impor_status = null;
                $dataset->impor_galat = null;
                // FR-110: gerbang kualitas — baris sudah ada di transaksi ini, jadi bisa diperiksa
                $dataset->kualitas = app(PemeriksaKualitas::class)->periksa($dataset);
                $dataset->kualitas_dikonfirmasi_oleh = null;
                $dataset->kualitas_dikonfirmasi_pada = null;
                $dataset->alasan_konfirmasi_kualitas = null;
                $dataset->save();

                AuditLog::record('dataset_diimpor', $dataset, [
                    'jumlah_baris' => $pokok->jumlahBaris(),
                    'keputusan' => $diterapkan,
                    'keputusan_sheet' => $lembarDiterapkan,
                    'sheet_diimpor' => $sheet->filter->diimpor()->map(fn (DatasetLembar $s) => [
                        'sheet' => $s->nama_sheet, 'lembar' => $s->lembar?->kode, 'baris' => $s->jumlah_baris,
                    ])->values()->all(),
                    'ringkasan_validasi' => $pokok->untukAudit(),
                    'temuan_kualitas' => collect($dataset->kualitas['temuan'])->countBy('tingkat')->all(),
                    'durasi_detik' => round(microtime(true) - $mulai, 1),
                ]);

                return $dataset;
            });
        } catch (QueryException $e) {
            // Dua sheet dipetakan ke jenis data yang sama (index unik dataset_lembar)
            if (str_contains($e->getMessage(), 'dataset_lembar_unik')) {
                throw new BusinessRuleException('LEMBAR_GANDA', status: 422);
            }

            throw $e;
        }
    }

    // AC-042-6: impor kedua yang datang bersamaan langsung ditolak, tidak menunggu
    private function kunci(Dataset $dataset): Dataset
    {
        $dataset = Dataset::kunci($dataset->id, ['draft']);

        if ($dataset->path_file_sementara === null || ! Storage::disk('local')->exists($dataset->path_file_sementara)) {
            throw new BusinessRuleException('FILE_SEMENTARA_HILANG');
        }

        return $dataset;
    }

    /**
     * @param  Collection<int, DatasetLembar>  $sheet
     * @return array<int, array> ringkasan keputusan untuk audit
     */
    private function terapkanKeputusanLembar(Dataset $dataset, Collection $sheet, array $keputusan): array
    {
        $belum = $sheet->where('status_pemetaan', 'baru')->reject(fn (DatasetLembar $s) => isset($keputusan[$s->posisi]));
        if ($belum->isNotEmpty()) {
            throw new BusinessRuleException('PEMETAAN_LEMBAR_BELUM_LENGKAP', status: 422, extra: [
                'sheet' => $belum->map(fn (DatasetLembar $s) => ['posisi' => $s->posisi, 'nama_sheet' => $s->nama_sheet])->values(),
            ]);
        }

        $diterapkan = [];
        foreach ($sheet->where('status_pemetaan', 'baru') as $s) {
            $pilihan = $keputusan[$s->posisi];
            $lembar = match ($pilihan['aksi']) {
                'lembar_baru' => $this->buatLembarBaru($dataset, $s, $pilihan),
                'alias' => $this->jadikanAliasLembar($s, Lembar::where('is_active', true)->findOrFail($pilihan['lembar_id'])),
                default => null,
            };

            $s->status_pemetaan = $pilihan['aksi'];
            $s->lembar_id = $lembar?->id;
            $s->setRelation('lembar', $lembar);
            $s->save();

            if ($lembar !== null) {
                $this->cocokkanUlangHeader($s, $lembar);
            }

            $diterapkan[] = ['sheet' => $s->nama_sheet, 'aksi' => $pilihan['aksi'], 'lembar' => $lembar?->kode];
        }

        return $diterapkan;
    }

    private function buatLembarBaru(Dataset $dataset, DatasetLembar $sheet, array $pilihan): Lembar
    {
        $nama = trim($pilihan['nama'] ?? '') ?: trim($sheet->nama_sheet);
        $lembar = new Lembar(['nama' => $nama, 'urutan' => (Lembar::max('urutan') ?? 0) + 1]);
        $lembar->kode = Lembar::kodeUnikDari($nama);
        $lembar->is_utama = false;
        $lembar->is_active = true;
        $lembar->dibuat_dari_dataset_id = $dataset->id;
        $lembar->save();

        $this->tambahAliasLembar($lembar, $nama);
        $this->tambahAliasLembar($lembar, $sheet->nama_sheet);

        AuditLog::record('lembar_dibuat', $lembar, ['kode' => $lembar->kode, 'nama' => $lembar->nama, 'dari_dataset' => $dataset->id]);

        return $lembar;
    }

    private function jadikanAliasLembar(DatasetLembar $sheet, Lembar $lembar): Lembar
    {
        $this->tambahAliasLembar($lembar, $sheet->nama_sheet);
        AuditLog::record('lembar_alias_ditambah', $lembar, ['kode' => $lembar->kode, 'alias' => $sheet->nama_sheet]);

        return $lembar;
    }

    private function tambahAliasLembar(Lembar $lembar, string $nama): void
    {
        $ada = LembarAlias::where('nama_normal', HeaderMatcher::normalisasi($nama))->first();
        if ($ada === null) {
            LembarAlias::create(['lembar_id' => $lembar->id, 'nama' => $nama, 'sumber' => 'unggahan']);
        } elseif ($ada->lembar_id !== $lembar->id) {
            throw new BusinessRuleException('PEMETAAN_BERUBAH', extra: ['header' => $nama]);
        }
    }

    // Sheet yang baru diputuskan jenis datanya: cocokkan headernya dengan kolom jenis data itu
    private function cocokkanUlangHeader(DatasetLembar $sheet, Lembar $lembar): void
    {
        $kolom = $sheet->kolom;
        // Susun ulang baris header sesuai posisi aslinya (header kosong tidak disimpan di dataset_kolom)
        $header = array_fill(0, (int) $kolom->max('posisi'), '');
        foreach ($kolom as $k) {
            $header[$k->posisi - 1] = $k->header_asli;
        }
        $hasil = $this->matcher->cocokkan($header, $lembar);
        $hasil->pastikanSah(wajibNip: $lembar->is_utama, sheet: $sheet->nama_sheet);
        $perPosisi = collect($hasil->pemetaan)->keyBy('posisi');

        foreach ($kolom as $k) {
            $p = $perPosisi[$k->posisi];
            $k->status_pemetaan = $p['status_pemetaan'];
            $k->master_kolom_id = $p['master_kolom']?->id;
            $k->setRelation('masterKolom', $p['master_kolom']);
            $k->save();
        }
        $sheet->kolom_hilang = $hasil->kolomHilang->map(fn ($m) => ['master_kolom_id' => $m->id, 'kode' => $m->kode, 'nama' => $m->nama])->values()->all();
        $sheet->save();
    }

    /**
     * Sheet acuan dataset: sheet data pokok bila ada (paling banyak satu), selain itu sheet pertama
     * yang diimpor. v5: file tidak wajib berisi data pokok (mis. file LHKPN saja).
     *
     * @param  Collection<int, DatasetLembar>  $sheet
     */
    private function tentukanAcuan(Collection $sheet): DatasetLembar
    {
        $diimpor = $sheet->filter(fn (DatasetLembar $s) => $s->diimpor());
        if ($diimpor->isEmpty()) {
            throw new BusinessRuleException('TIDAK_ADA_SHEET_DIIMPOR', status: 422);
        }
        $utama = $diimpor->filter(fn (DatasetLembar $s) => $s->lembar->is_utama);
        if ($utama->count() > 1) {
            throw new BusinessRuleException('LEMBAR_GANDA', status: 422);
        }

        return $utama->first() ?? $diimpor->sortBy('posisi')->first();
    }

    /**
     * BR-038: header baru di sheet yang dikenal wajib diputuskan. Di sheet yang baru diputuskan
     * (lembar_baru / alias), header yang belum dikenal otomatis menjadi kolom baru.
     *
     * @param  Collection<int, DatasetLembar>  $sheet
     */
    private function terapkanKeputusanKolom(Dataset $dataset, Collection $sheet, array $keputusan, DatasetLembar $utama): array
    {
        $perSheet = collect($keputusan)->groupBy(fn (array $k) => $k['lembar'] ?? $utama->posisi);
        $diterapkan = [];

        foreach ($sheet->filter->diimpor() as $s) {
            $pilihan = $perSheet->get($s->posisi, collect())->keyBy('posisi')->all();
            $baru = $s->kolom->where('status_pemetaan', 'baru');
            $otomatis = in_array($s->status_pemetaan, ['lembar_baru', 'alias'], true);

            $belum = $baru->reject(fn (DatasetKolom $k) => isset($pilihan[$k->posisi]));
            if (! $otomatis && $belum->isNotEmpty()) {
                throw new BusinessRuleException('PEMETAAN_BELUM_LENGKAP', status: 422, extra: [
                    'sheet' => $s->nama_sheet,
                    'header' => $belum->map(fn (DatasetKolom $k) => ['posisi' => $k->posisi, 'header_asli' => $k->header_asli])->values(),
                ]);
            }

            foreach ($baru as $header) {
                $p = $pilihan[$header->posisi] ?? ['aksi' => 'kolom_baru'];
                $master = match ($p['aksi']) {
                    'kolom_baru' => $this->buatKolomBaru($dataset, $s->lembar, $header, $p),
                    'alias' => $this->jadikanAlias($dataset, $header, MasterKolom::where('lembar_id', $s->lembar_id)->findOrFail($p['master_kolom_id'])),
                    default => null,
                };

                $header->status_pemetaan = $p['aksi'];
                $header->master_kolom_id = $master?->id;
                $header->setRelation('masterKolom', $master);
                $header->save();

                // Nama sheet hanya dicatat bila file berisi lebih dari satu sheet (bentuk audit v2 tetap)
                $diterapkan[] = [...($sheet->count() > 1 ? ['sheet' => $s->nama_sheet] : []), 'posisi' => $header->posisi, 'header' => $header->header_asli, 'aksi' => $p['aksi'], 'kode' => $master?->kode];
            }

            // Kolom yang kini terpetakan lewat alias tidak lagi dianggap hilang
            $terpetakan = $s->kolom->pluck('master_kolom_id')->filter()->all();
            $s->kolom_hilang = array_values(array_filter(
                $s->kolom_hilang ?? [],
                fn (array $hilang) => ! in_array($hilang['master_kolom_id'], $terpetakan, true),
            ));
            $s->save();
        }

        return $diterapkan;
    }

    // BR-023/026: kolom dari unggahan selalu sensitif secara default, belum ditinjau,
    // dan tidak masuk paket mana pun
    private function buatKolomBaru(Dataset $dataset, Lembar $lembar, DatasetKolom $header, array $pilihan): MasterKolom
    {
        $nama = trim($pilihan['nama'] ?? '') ?: trim($header->header_asli);

        $kolom = new MasterKolom([
            'nama' => $nama,
            'klasifikasi' => $pilihan['klasifikasi'] ?? 'sensitif',
            'tipe_data' => $pilihan['tipe_data'] ?? 'teks',
            'kategori' => $pilihan['kategori'] ?? 'lainnya',
            'urutan' => (MasterKolom::max('urutan') ?? 0) + 1,
            'klasifikasi_ditinjau' => false,
        ]);
        $kolom->lembar_id = $lembar->id;
        $kolom->kode = MasterKolom::kodeUnikDari($nama, $lembar);
        $kolom->dibuat_dari_dataset_id = $dataset->id;
        $kolom->save();

        $this->tambahAlias($kolom, $nama);
        $this->tambahAlias($kolom, $header->header_asli);

        AuditLog::record('kolom_dibuat', $kolom, [
            'kode' => $kolom->kode,
            'nama' => $kolom->nama,
            'lembar' => $lembar->kode,
            'klasifikasi' => $kolom->klasifikasi,
            'tipe_data' => $kolom->tipe_data,
            'kategori' => $kolom->kategori,
            'dari_dataset' => $dataset->id,
        ]);

        return $kolom;
    }

    private function jadikanAlias(Dataset $dataset, DatasetKolom $header, MasterKolom $kolom): MasterKolom
    {
        $this->tambahAlias($kolom, $header->header_asli);

        AuditLog::record('kolom_alias_ditambah', $kolom, [
            'kode' => $kolom->kode,
            'alias' => $header->header_asli,
            'dari_dataset' => $dataset->id,
        ]);

        return $kolom;
    }

    // Header yang sudah menjadi alias kolom ini tidak ditambah lagi. Bila sejak unggah
    // header itu sudah menjadi alias kolom LAIN di jenis data yang sama, pemetaan file sudah tidak berlaku.
    private function tambahAlias(MasterKolom $kolom, string $nama): void
    {
        $ada = MasterKolomAlias::where('lembar_id', $kolom->lembar_id)->where('nama_normal', HeaderMatcher::normalisasi($nama))->first();

        if ($ada === null) {
            MasterKolomAlias::create(['master_kolom_id' => $kolom->id, 'lembar_id' => $kolom->lembar_id, 'nama' => $nama, 'sumber' => 'unggahan']);
        } elseif ($ada->master_kolom_id !== $kolom->id) {
            throw new BusinessRuleException('PEMETAAN_BERUBAH', extra: ['header' => $nama]);
        }
    }

    /**
     * Jenis data baru: kolom NIP dikenali dari nama header yang sama dengan nama/alias NIP data pokok,
     * agar syarat pegawai bisa diteruskan ke sheet ini.
     *
     * @param  Collection<int, DatasetLembar>  $sheet
     */
    private function tetapkanKunciLembarBaru(Collection $sheet): void
    {
        $utama = Lembar::utama();
        $namaNip = MasterKolomAlias::where('master_kolom_id', $utama->kolom_kunci_id)->pluck('nama_normal')->all();

        foreach ($sheet->where('status_pemetaan', 'lembar_baru') as $s) {
            $kunci = $s->kolom->first(fn (DatasetKolom $k) => $k->master_kolom_id && in_array(HeaderMatcher::normalisasi($k->header_asli), $namaNip, true));
            if ($kunci !== null) {
                $s->lembar->kolom_kunci_id = $kunci->master_kolom_id;
                $s->lembar->save();
            }
        }
    }

    /**
     * @param  Collection<int, DatasetLembar>  $sheet  pemetaan final
     * @return array<int, RingkasanValidasi> per posisi sheet
     */
    private function bacaBaris(Dataset $dataset, Collection $sheet, ?Closure $progres): array
    {
        // EC-19: impor ulang setelah gagal mulai dari bersih
        DB::table('dataset_baris')->where('dataset_id', $dataset->id)->delete();

        $diimpor = $sheet->filter->diimpor()->keyBy('posisi');
        $this->banyakSheet = $sheet->count() > 1;
        $peta = [];
        $ringkasan = [];
        foreach ($diimpor as $posisi => $s) {
            // Hanya kolom yang diimpor; nonaktif & abaikan tidak disimpan (BR-024, AC-041-4)
            $peta[$posisi] = [
                'lembar' => $s->lembar_id,
                'kunci' => $s->lembar->kolom_kunci_id,
                'kolom' => $s->kolom->whereIn('status_pemetaan', ['dikenal', 'kolom_baru', 'alias'])
                    ->mapWithKeys(fn (DatasetKolom $k) => [$k->posisi - 1 => [
                        'kode' => $k->masterKolom->kode,
                        'tipe' => $k->masterKolom->tipe_data,
                        'kunci' => $k->master_kolom_id === $s->lembar->kolom_kunci_id,
                    ]])->all(),
                // BR-035: kolom tanpa header boleh ada asal seluruh selnya kosong
                'tanpa_header' => $this->posisiTanpaHeader($s),
                'indeks_header_terakhir' => (int) $s->kolom->max('posisi') - 1,
                'nama' => $s->nama_sheet,
            ];
            $ringkasan[$posisi] = new RingkasanValidasi;
        }

        $simpan = [];
        $diproses = 0;
        $selesai = 0;
        $posisiSebelum = null;
        $lapor = function (int $posisi, bool $paksa = false) use ($progres, $diimpor, &$diproses, &$selesai) {
            if ($progres !== null && ($paksa || $diproses % 2000 === 0)) {
                $progres([
                    'sheet' => $diimpor[$posisi]->nama_sheet, 'sheet_ke' => $selesai + 1, 'total_sheet' => $diimpor->count(), 'baris' => $diproses,
                ]);
            }
        };

        try {
            $this->pembaca->jelajahi(
                Storage::disk('local')->path($dataset->path_file_sementara),
                fn (int $posisi) => isset($peta[$posisi]),
                function (int $posisi, int $nomor, array $sel) use ($dataset, $peta, $ringkasan, &$simpan, &$diproses, &$selesai, &$posisiSebelum, $lapor) {
                    if ($posisiSebelum !== null && $posisiSebelum !== $posisi) {
                        $selesai++;
                        $lapor($posisi, true);
                    }
                    $posisiSebelum = $posisi;
                    $this->sheetSaatIni = $peta[$posisi]['nama'];
                    $this->barisSaatIni = $nomor;

                    $baris = $this->barisData($dataset, $peta[$posisi], $ringkasan[$posisi], $nomor, $sel);
                    if ($baris !== null) {
                        $simpan[] = $baris;
                        $diproses++;
                        $lapor($posisi);
                    }
                    if (count($simpan) >= $this->ukuranChunk) {
                        $this->simpanChunk($simpan);
                        $simpan = [];
                    }
                },
            );
            if ($simpan !== []) {
                $this->simpanChunk($simpan);
            }
        } catch (BusinessRuleException $e) {
            throw $e;
        } catch (Throwable $e) {
            // Pesan asli bisa memuat nilai data (mis. query insert), jadi yang dicatat
            // hanya jenis error & lokasi (NFR-PR04)
            report(new RuntimeException('Impor dataset '.$dataset->id.' gagal: '.$e::class.' di sheet '.($this->sheetSaatIni ?? '-').' baris '.($this->barisSaatIni ?? '-')));

            throw new BusinessRuleException('IMPOR_GAGAL', __('pesan.IMPOR_GAGAL', ['baris' => $this->lokasi()]), 422, [
                'baris' => $this->barisSaatIni, 'sheet' => $this->sheetSaatIni,
            ]);
        }

        // Jumlah baris saat unggah tidak diketahui; di sini dihitung tepat. Data pokok wajib berisi;
        // v5: file tanpa data pokok wajib berisi minimal satu baris di salah satu sheet.
        $adaUtama = $diimpor->contains(fn ($s) => $s->lembar->is_utama);
        foreach ($diimpor as $posisi => $s) {
            if ($s->lembar->is_utama && $ringkasan[$posisi]->jumlahBaris() === 0) {
                throw new BusinessRuleException('FILE_KOSONG', status: 422);
            }
        }
        if (! $adaUtama && collect($ringkasan)->sum(fn ($r) => $r->jumlahBaris()) === 0) {
            throw new BusinessRuleException('FILE_KOSONG', status: 422);
        }

        return $ringkasan;
    }

    /** @return array<int, int> indeks kolom (0 = A) yang headernya kosong */
    private function posisiTanpaHeader(DatasetLembar $sheet): array
    {
        $ada = $sheet->kolom->pluck('posisi')->all();
        $maks = $ada === [] ? 0 : max($ada);

        return array_values(array_diff(range(0, max(0, $maks - 1)), array_map(fn (int $p) => $p - 1, $ada)));
    }

    private function barisData(Dataset $dataset, array $peta, RingkasanValidasi $ringkasan, int $nomorBaris, array $sel): ?array
    {
        // BR-035: baris yang semua selnya kosong dilewati
        if (collect($sel)->every(fn ($isi) => $isi === null || trim(is_scalar($isi) ? (string) $isi : 'x') === '')) {
            return null;
        }

        // Kolom berheader kosong (di dalam rentang header atau sesudahnya) harus kosong
        foreach ($sel as $indeks => $isi) {
            $tanpaHeader = $indeks > $peta['indeks_header_terakhir'] || in_array($indeks, $peta['tanpa_header'], true);
            if ($tanpaHeader && $isi !== null && trim(is_scalar($isi) ? (string) $isi : 'x') !== '') {
                throw new BusinessRuleException('HEADER_KOSONG', status: 422, extra: [
                    'errors' => ['file' => [__('pesan.HEADER_KOSONG_RINCIAN', ['kolom' => Coordinate::stringFromColumnIndex($indeks + 1)]).$this->keteranganSheet($peta)]],
                ]);
            }
        }

        $data = [];
        $nip = null;
        foreach ($peta['kolom'] as $kolomKe => $kolom) {
            [$nilai, $masalah] = KonversiNilai::konversi($sel[$kolomKe] ?? null, $kolom['tipe']);
            $data[$kolom['kode']] = $nilai;
            if ($masalah !== null) {
                $ringkasan->masalah($masalah, $kolom['kode'], $nomorBaris);
            }
            if ($kolom['kunci']) {
                $nip = $nilai;
            }
        }

        $ringkasan->baris($nomorBaris, $peta['kunci'] !== null ? $nip : null);
        if ($ringkasan->jumlahBaris() > PembacaExcel::BARIS_DATA_MAKS) {
            throw new BusinessRuleException('MELEBIHI_BATAS', status: 422, extra: ['errors' => ['file' => [
                __('pesan.MELEBIHI_BATAS_BARIS', ['maks' => number_format(PembacaExcel::BARIS_DATA_MAKS, 0, ',', '.')]).$this->keteranganSheet($peta),
            ]]]);
        }

        return [
            'dataset_id' => $dataset->id,
            'lembar_id' => $peta['lembar'],
            'nomor_baris' => $nomorBaris,
            'nip' => $nip === null ? null : mb_substr($nip, 0, 50),
            'data' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ];
    }

    private function keteranganSheet(array $peta): string
    {
        return $this->banyakSheet ? ' ('.$peta['nama'].')' : '';
    }

    private function lokasi(): string
    {
        return ($this->barisSaatIni ?? '-').($this->banyakSheet && $this->sheetSaatIni !== null ? ' (sheet '.$this->sheetSaatIni.')' : '');
    }

    // Satu insert per chunk (maks. 500 baris)
    protected function simpanChunk(array $baris): void
    {
        DB::table('dataset_baris')->insert($baris);
    }
}
