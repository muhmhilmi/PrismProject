<?php

namespace App\Services;

use App\Models\Dataset;
use App\Models\DatasetBaris;
use App\Models\Lembar;
use App\Models\MasterKolom;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Syarat baris (FR-131, BR-130…BR-133). Bentuk tersimpan (JSONB) — ATAU dari kelompok DAN:
 *
 *   {"atau": [
 *      {"label": "manager atas", "dan": [{"kolom": "jenjang_main_grp_text", "operator": "sama", "nilai": ["MANAJEMEN ATAS"]}]},
 *      {"label": "fungsional pengadaan", "dan": [
 *          {"kolom": "employee_subgroup", "operator": "sama", "nilai": ["FUNGSIONAL"]},
 *          {"kolom": "organizational_unit", "operator": "mengandung", "nilai": ["PENGADAAN"]}]}
 *   ]}
 *
 * null = semua baris. "sama" membandingkan tanpa beda huruf besar/kecil & spasi ujung; beberapa
 * nilai dalam satu syarat dibaca ATAU. Hanya kolom aktif yang ditandai dapat_difilter yang boleh
 * dipakai, sehingga syarat tidak pernah menyentuh kolom pribadi seperti nama atau NIK.
 *
 * v3 (banyak sheet): syarat selalu disusun dari kolom data pokok (lembar utama), lalu diteruskan ke
 * jenis data lain lewat NIP: baris riwayat diklat ikut bila NIP-nya lolos syarat di data pokok.
 * Jenis data tanpa NIP tidak dapat disaring, jadi tidak disertakan bila ada syarat.
 */
class FilterBaris
{
    public const MAKS_KELOMPOK = 20;

    public const MAKS_SYARAT = 10;

    public const MAKS_NILAI = 100;

    /**
     * Validasi & normalisasi. Melempar ValidationException pada $field bila tidak sah.
     *
     * @param  array<int, string>|null  $kolomBoleh  batasi lagi ke kode ini (mis. kolom paket PIC)
     * @return array{atau: array<int, array{label: ?string, dan: array<int, array{kolom: string, operator: string, nilai: array<int, string>}>}>}|null
     */
    public static function validasi(mixed $filter, string $field = 'filter_baris', ?array $kolomBoleh = null): ?array
    {
        if ($filter === null || $filter === [] || $filter === '') {
            return null;
        }

        $gagal = fn (string $kunci) => throw ValidationException::withMessages([$field => __("pesan.{$kunci}")]);

        if (! is_array($filter) || ! isset($filter['atau']) || ! is_array($filter['atau']) || ! array_is_list($filter['atau'])) {
            $gagal('FILTER_TIDAK_VALID');
        }
        if ($filter['atau'] === []) {
            return null;
        }
        if (count($filter['atau']) > self::MAKS_KELOMPOK) {
            $gagal('FILTER_TERLALU_BANYAK');
        }

        $kolomSah = self::kolomDapatDifilter()->flip();
        $hasil = [];
        foreach ($filter['atau'] as $kelompok) {
            $dan = is_array($kelompok) ? ($kelompok['dan'] ?? null) : null;
            if (! is_array($dan) || ! array_is_list($dan) || $dan === [] || count($dan) > self::MAKS_SYARAT) {
                $gagal('FILTER_TIDAK_VALID');
            }

            $syarat = [];
            foreach ($dan as $s) {
                $kolom = is_array($s) ? ($s['kolom'] ?? null) : null;
                $operator = is_array($s) ? ($s['operator'] ?? null) : null;
                $nilai = is_array($s) ? ($s['nilai'] ?? null) : null;

                if (! is_string($kolom) || ! isset($kolomSah[$kolom]) || ($kolomBoleh !== null && ! in_array($kolom, $kolomBoleh, true))) {
                    $gagal('FILTER_KOLOM_TIDAK_BOLEH');
                }
                if (! in_array($operator, ['sama', 'mengandung'], true) || ! is_array($nilai) || $nilai === [] || count($nilai) > self::MAKS_NILAI) {
                    $gagal('FILTER_TIDAK_VALID');
                }

                $nilaiBersih = [];
                foreach ($nilai as $n) {
                    if (! is_string($n) && ! is_numeric($n)) {
                        $gagal('FILTER_TIDAK_VALID');
                    }
                    $n = trim((string) $n);
                    if ($n === '' || mb_strlen($n) > 255) {
                        $gagal('FILTER_TIDAK_VALID');
                    }
                    $nilaiBersih[] = $n;
                }

                $syarat[] = ['kolom' => $kolom, 'operator' => $operator, 'nilai' => array_values(array_unique($nilaiBersih))];
            }

            $label = is_array($kelompok) && isset($kelompok['label']) && is_string($kelompok['label'])
                ? mb_substr(trim($kelompok['label']), 0, 200) : null;
            $hasil[] = ['label' => $label === '' ? null : $label, 'dan' => $syarat];
        }

        return ['atau' => $hasil];
    }

    /** @return Collection<int, string> */
    public static function kolomDapatDifilter(): Collection
    {
        return MasterKolom::where('is_active', true)->where('dapat_difilter', true)->where('lembar_id', Lembar::utamaId())->pluck('kode');
    }

    /**
     * Baris data pokok satu dataset (tempat syarat berlaku).
     *
     * @return Builder<DatasetBaris>
     */
    public static function barisPokok(string $datasetId): Builder
    {
        return DatasetBaris::query()->where('dataset_baris.dataset_id', $datasetId)->where('dataset_baris.lembar_id', Lembar::utamaId());
    }

    /**
     * v5: dataset tempat syarat pegawai dinilai. File tanpa sheet data pokok (mis. hanya LHKPN)
     * memakai data pokok terbit untuk periode yang sama, atau yang terakhir sebelumnya.
     * null = belum ada data pokok sama sekali (syarat tidak bisa dinilai).
     */
    public static function datasetPokok(string $datasetId): ?string
    {
        $dataset = Dataset::find($datasetId, ['id', 'periode', 'lembar_acuan_id']);
        $utama = Lembar::utamaId();

        return match (true) {
            $dataset === null => null,
            $dataset->lembar_acuan_id === null || $dataset->lembar_acuan_id === $utama => $dataset->id,
            default => (Dataset::pokokTerbaru($dataset->periode->toDateString()) ?? Dataset::pokokTerbaru())?->id,
        };
    }

    /**
     * Baris satu jenis data yang lolos semua syarat. null = jenis data tanpa NIP padahal ada syarat
     * (tidak dapat dibatasi, jadi tidak boleh dikirim).
     *
     * @param  array<int, array|null>  $filters
     * @return Builder<DatasetBaris>|null
     */
    public static function barisLembar(string $datasetId, Lembar $lembar, array $filters): ?Builder
    {
        $query = DatasetBaris::query()->where('dataset_baris.dataset_id', $datasetId)->where('dataset_baris.lembar_id', $lembar->id);
        $adaSyarat = collect($filters)->contains(fn ($f) => ! empty($f['atau']));

        if (! $adaSyarat || $lembar->is_utama) {
            return self::terapkan($query, $filters);
        }
        $pokok = self::datasetPokok($datasetId);
        if ($lembar->kolom_kunci_id === null || $pokok === null) {
            return null;
        }

        // v5: NIP yang lolos syarat diambil dari data pokok dataset ini, atau dari file data pokok lain
        return $query->whereIn('dataset_baris.nip', self::terapkan(self::barisPokok($pokok), $filters)
            ->whereNotNull('dataset_baris.nip')->select('dataset_baris.nip'));
    }

    /**
     * Terapkan ke query dataset_baris. Beberapa filter = DAN (mis. filter akses divisi DAN pilihan PIC).
     *
     * @param  Builder<DatasetBaris>  $query
     * @param  array<int, array|null>  $filters
     */
    public static function terapkan(Builder $query, array $filters): Builder
    {
        foreach ($filters as $filter) {
            if (empty($filter['atau'])) {
                continue;
            }

            $query->where(function (Builder $atau) use ($filter) {
                foreach ($filter['atau'] as $kelompok) {
                    $atau->orWhere(function (Builder $dan) use ($kelompok) {
                        foreach ($kelompok['dan'] as $s) {
                            self::syarat($dan, $s);
                        }
                    });
                }
            });
        }

        return $query;
    }

    private static function syarat(Builder $query, array $s): void
    {
        // Kode kolom dikirim sebagai parameter (data ->> ?), bukan disisipkan ke SQL
        if ($s['operator'] === 'sama') {
            $nilai = array_map(fn ($n) => mb_strtoupper(trim($n)), $s['nilai']);
            $tanda = implode(', ', array_fill(0, count($nilai), '?'));
            $query->whereRaw("upper(btrim(dataset_baris.data ->> ?)) IN ({$tanda})", [$s['kolom'], ...$nilai]);

            return;
        }

        $query->where(function (Builder $q) use ($s) {
            foreach ($s['nilai'] as $n) {
                $pola = '%'.addcslashes(mb_strtoupper($n), '\\%_').'%';
                $q->orWhereRaw("upper(dataset_baris.data ->> ?) LIKE ? ESCAPE '\\'", [$s['kolom'], $pola]);
            }
        });
    }

    /** Kode kolom yang dipakai filter */
    public static function kolomDipakai(?array $filter): array
    {
        return collect($filter['atau'] ?? [])->flatMap(fn ($k) => array_column($k['dan'], 'kolom'))->unique()->values()->all();
    }

    /**
     * Uraian untuk manusia, mis. untuk sheet Keterangan & bukti: "(Jenjang = MANAJEMEN ATAS) ATAU (…)".
     *
     * @param  array<string, string>  $namaKolom  kode → nama
     */
    public static function uraian(?array $filter, array $namaKolom, string $bahasa = 'id'): ?string
    {
        if (empty($filter['atau'])) {
            return null;
        }

        $kata = $bahasa === 'en'
            ? ['atau' => ' OR ', 'dan' => ' AND ', 'sama' => '=', 'mengandung' => 'contains']
            : ['atau' => ' ATAU ', 'dan' => ' DAN ', 'sama' => '=', 'mengandung' => 'mengandung'];

        return collect($filter['atau'])->map(fn ($k) => '('.collect($k['dan'])->map(
            fn ($s) => ($namaKolom[$s['kolom']] ?? $s['kolom']).' '.$kata[$s['operator']].' '.implode(' / ', $s['nilai'])
        )->implode($kata['dan']).')')->implode($kata['atau']);
    }
}
