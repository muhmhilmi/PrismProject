<?php

namespace App\Services;

use App\Models\KamusSinonim;
use App\Models\Lembar;
use App\Models\MasterKolom;
use Illuminate\Support\Collection;

/**
 * Pencocokan permintaan PIC (v4, tanpa ML). PIC menulis kebutuhannya dengan kata-kata sendiri, tanpa
 * pernah melihat daftar kolom maupun isi data. Kelas ini menyarankan kepada Admin HR:
 *
 * - kolom: tiap frasa "data yang dibutuhkan" ("tgl lahir", "email kantor") dicocokkan dengan nama &
 *   alias kolom (Kemiripan: tahan salah ketik & singkatan);
 * - syarat pegawai: tiap kriteria ("manager atas", "fungsional pengadaan") dicocokkan dengan nilai
 *   kolom dapat-difilter di dataset acuan dan kamus istilah. Bila frasa utuh tidak cocok, tiap kata
 *   dicari sendiri lalu digabung dengan DAN ("FUNGSIONAL" DAN unit mengandung "PENGADAAN").
 *
 * Hasilnya hanya saran yang ditampilkan ke Admin HR; tidak pernah dikirim ke PIC.
 */
class PencocokPermintaan
{
    public const AMBANG_KOLOM = 0.6;

    public const AMBANG_FRASA = 0.75;

    public const AMBANG_KATA = 0.8;

    private const MAKS_KANDIDAT = 3;

    // Kata umum dalam kalimat permintaan yang bukan syarat
    private const KATA_UMUM = ['dan', 'atau', 'yang', 'di', 'ke', 'dari', 'untuk', 'pegawai', 'karyawan', 'semua', 'seluruh', 'bagian', 'data', 'para', 'dengan'];

    /** @var array<string, string>|null frasa_normal → ganti */
    private ?array $ganti = null;

    /** @var array<string, array<int, array{0: string, 1: string}>> kata nilai → [[kode kolom, nilai]] */
    private array $indeksKata = [];

    /** @var array<string, int> kode kolom → urutan (untuk memilih kolom saat sama kuat) */
    private array $urutan = [];

    /**
     * @param  array<int, string>  $frasa
     * @return array<int, array{teks: string, kandidat: array<int, array{id: int, kode: string, nama: string, lembar: ?string, klasifikasi: string, skor: int}>}>
     */
    public function kolom(array $frasa): array
    {
        if ($frasa === []) {
            return [];
        }
        $utama = Lembar::utamaId();
        $lembar = Lembar::pluck('nama', 'id');
        // Istilah kolom dari kamus Admin ("tgl lahir" → Birth date)
        $istilah = KamusSinonim::whereNotNull('master_kolom_id')->whereNull('nilai')->get(['master_kolom_id', 'frasa'])
            ->groupBy('master_kolom_id')->map(fn ($g) => $g->pluck('frasa')->all());
        $kolom = MasterKolom::with('alias:id,master_kolom_id,nama')->where('is_active', true)
            ->orderByRaw('lembar_id = ? DESC', [$utama])->orderBy('lembar_id')->orderBy('urutan')
            ->get(['id', 'kode', 'nama', 'klasifikasi', 'lembar_id']);

        return array_map(function (string $teks) use ($kolom, $lembar, $istilah) {
            $teksBaku = $this->baku($teks);
            $kandidat = $kolom->map(function (MasterKolom $k) use ($teks, $teksBaku, $istilah) {
                $nama = [$k->nama, str_replace('_', ' ', preg_replace('/^.*__/', '', $k->kode)), ...$k->alias->pluck('nama'), ...($istilah[$k->id] ?? [])];
                $skor = max(array_map(fn (string $n) => max(Kemiripan::skor($teks, $n), Kemiripan::skor($teksBaku, $n)), $nama));

                return ['kolom' => $k, 'skor' => $skor];
            })->filter(fn ($h) => $h['skor'] >= self::AMBANG_KOLOM)
                // Urutan awal (data pokok dulu, lalu urutan kolom) dipertahankan saat skor sama
                ->sortByDesc('skor')->take(self::MAKS_KANDIDAT)->values();

            return [
                'teks' => $teks,
                'kandidat' => $kandidat->map(fn ($h) => [
                    'id' => $h['kolom']->id, 'kode' => $h['kolom']->kode, 'nama' => $h['kolom']->nama,
                    'lembar' => $lembar[$h['kolom']->lembar_id] ?? null, 'klasifikasi' => $h['kolom']->klasifikasi,
                    'skor' => (int) round($h['skor'] * 100),
                ])->all(),
            ];
        }, $frasa);
    }

    /**
     * @param  array<int, string>  $kriteria
     * @param  array<string, array<int, string>>  $nilai  nilai unik kolom dapat-difilter di dataset acuan
     * @return array<int, array{teks: string, syarat: array<int, array{kolom: string, operator: string, nilai: array<int, string>, skor: int}>, tak_terpetakan: array<int, string>}>
     */
    public function syarat(array $kriteria, array $nilai): array
    {
        if ($kriteria === []) {
            return [];
        }
        $kode = FilterBaris::kolomDapatDifilter()->all();
        $this->urutan = array_flip($kode);
        $nilai = array_intersect_key($nilai, $this->urutan);
        $this->indeksKata = [];
        foreach ($nilai as $k => $daftar) {
            foreach ($daftar as $v) {
                foreach (array_unique(explode(' ', KamusNormal::teks($v))) as $kata) {
                    if ($kata !== '') {
                        $this->indeksKata[$kata][] = [$k, $v];
                    }
                }
            }
        }
        $sinonim = KamusSinonim::whereNotNull('nilai')->whereIn('master_kolom_id', MasterKolom::whereIn('kode', $kode)->select('id'))
            ->with('kolom:id,kode')->get(['frasa_normal', 'master_kolom_id', 'nilai']);

        return array_map(fn (string $teks) => $this->satuKriteria($teks, $nilai, $sinonim), $kriteria);
    }

    /**
     * @param  array<string, array<int, string>>  $nilai
     * @param  Collection<int, KamusSinonim>  $sinonim
     */
    private function satuKriteria(string $teks, array $nilai, Collection $sinonim): array
    {
        $baku = $this->baku($teks);
        $hasil = fn (array $syarat, array $tak = []) => ['teks' => $teks, 'syarat' => $syarat, 'tak_terpetakan' => $tak];

        // 1. Kamus istilah Admin untuk frasa utuh ("pejabat" → MANAJEMEN ATAS)
        $kamus = $this->dariKamus($baku, $sinonim);
        if ($kamus !== null) {
            return $hasil([$kamus]);
        }

        // 2. Frasa utuh mirip satu nilai ("manager atas" ~ "MANAJEMEN ATAS")
        $frasa = $this->nilaiTerdekat($baku, $nilai);
        if ($frasa !== null && $frasa['skor'] >= self::AMBANG_FRASA && Kemiripan::mencakup($baku, $frasa['nilai'])) {
            return $hasil([['kolom' => $frasa['kolom'], 'operator' => 'sama', 'nilai' => [$frasa['nilai']], 'skor' => $this->persen($frasa['skor'])]]);
        }

        // 3. Per kata, digabung DAN
        $syarat = [];
        $tak = [];
        foreach ($this->kataBermakna($baku) as $kata) {
            $s = $this->dariKamus($kata, $sinonim) ?? $this->syaratKata($kata, $nilai);
            if ($s === null) {
                $tak[] = $kata;
            } elseif (! collect($syarat)->contains(fn ($x) => $x['kolom'] === $s['kolom'] && $x['nilai'] === $s['nilai'])) {
                $syarat[] = $s;
            }
        }

        return $hasil($syarat, $tak);
    }

    /** @return array{kolom: string, operator: string, nilai: array<int, string>, skor: int}|null */
    private function dariKamus(string $teks, Collection $sinonim): ?array
    {
        $terbaik = null;
        foreach ($sinonim as $s) {
            $skor = Kemiripan::skor($teks, $s->frasa_normal, true);
            if ($skor >= 0.85 && ($terbaik === null || $skor > $terbaik[1])) {
                $terbaik = [$s, $skor];
            }
        }

        return $terbaik === null ? null : [
            'kolom' => $terbaik[0]->kolom->kode, 'operator' => 'sama', 'nilai' => [$terbaik[0]->nilai], 'skor' => $this->persen($terbaik[1]),
        ];
    }

    /**
     * Nilai paling mirip dengan frasa. Hanya nilai yang berbagi kata (atau kata mirip) dengan frasa
     * yang dibandingkan, agar tidak membandingkan ribuan nilai satu per satu.
     *
     * @param  array<string, array<int, string>>  $nilai
     * @return array{kolom: string, nilai: string, skor: float}|null
     */
    private function nilaiTerdekat(string $teks, array $nilai): ?array
    {
        $kandidat = [];
        foreach ($this->kataBermakna($teks) as $kata) {
            foreach ($this->kataMirip($kata, 0.6) as $w) {
                foreach ($this->indeksKata[$w] as [$k, $v]) {
                    $kandidat["{$k}\0{$v}"] = [$k, $v];
                }
            }
        }

        $terbaik = null;
        foreach ($kandidat as [$k, $v]) {
            $skor = Kemiripan::skor($teks, $v, true);
            if ($terbaik === null || $skor > $terbaik['skor'] || ($skor === $terbaik['skor'] && $this->urutan[$k] < $this->urutan[$terbaik['kolom']])) {
                $terbaik = ['kolom' => $k, 'nilai' => $v, 'skor' => $skor];
            }
        }

        return $terbaik;
    }

    /**
     * Satu kata: sama persis dengan sebuah nilai → "sama dengan"; muncul di dalam nilai → "mengandung"
     * pada kolom yang paling banyak memuatnya. Salah ketik ditoleransi lewat kemiripan kata.
     *
     * @return array{kolom: string, operator: string, nilai: array<int, string>, skor: int}|null
     */
    private function syaratKata(string $kata, array $nilai): ?array
    {
        $mirip = $this->kataMirip($kata, self::AMBANG_KATA);
        if ($mirip === []) {
            return null;
        }
        $w = $mirip[0];
        $skor = $this->persen(Kemiripan::skor($kata, $w, true));

        // Nilai yang seluruhnya satu kata ini (mis. jenjang "FUNGSIONAL")
        $persis = collect($this->indeksKata[$w])->first(fn ($p) => KamusNormal::teks($p[1]) === $w);
        if ($persis !== null) {
            $kolom = collect($this->indeksKata[$w])->filter(fn ($p) => KamusNormal::teks($p[1]) === $w)
                ->sortBy(fn ($p) => $this->urutan[$p[0]])->first()[0];

            return ['kolom' => $kolom, 'operator' => 'sama', 'nilai' => [$persis[1]], 'skor' => $skor];
        }

        $kolom = collect($this->indeksKata[$w])->countBy(fn ($p) => $p[0])
            ->sortKeysUsing(fn ($a, $b) => $this->urutan[$a] <=> $this->urutan[$b])->sortDesc()->keys()->first();

        return ['kolom' => $kolom, 'operator' => 'mengandung', 'nilai' => [mb_strtoupper($w)], 'skor' => $skor];
    }

    /** @return array<int, string> kata di data yang mirip, terbaik dulu */
    private function kataMirip(string $kata, float $ambang): array
    {
        if (isset($this->indeksKata[$kata])) {
            return [$kata];
        }
        $hasil = [];
        foreach (array_keys($this->indeksKata) as $w) {
            $w = (string) $w;
            $skor = Kemiripan::skor($kata, $w, true);
            if ($skor >= $ambang) {
                $hasil[$w] = $skor;
            }
        }
        arsort($hasil);

        return array_map('strval', array_keys($hasil));
    }

    /** @return array<int, string> */
    private function kataBermakna(string $teks): array
    {
        return array_values(array_filter(explode(' ', $teks), fn ($k) => mb_strlen($k) >= 2 && ! ctype_digit($k) && ! in_array($k, self::KATA_UMUM, true)));
    }

    // Teks dinormalkan dengan penggantian kata dari kamus (mis. "mgr" → "manajer")
    private function baku(string $teks): string
    {
        $this->ganti ??= KamusSinonim::whereNotNull('ganti')->pluck('ganti', 'frasa_normal')->map(fn ($g) => KamusNormal::teks($g))->all();
        $kata = explode(' ', KamusNormal::teks($teks));

        return implode(' ', array_map(fn ($k) => $this->ganti[$k] ?? $k, $kata));
    }

    private function persen(float $skor): int
    {
        return (int) round(min(1, $skor) * 100);
    }
}
