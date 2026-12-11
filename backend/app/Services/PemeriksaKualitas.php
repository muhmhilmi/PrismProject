<?php

namespace App\Services;

use App\Models\Dataset;
use App\Models\Lembar;
use App\Models\MasterKolom;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Gerbang kualitas data sebelum terbit (FR-110, BR-110…BR-113). Dijalankan di akhir impor,
 * dalam transaksi impor. Hasil HANYA berisi angka & kode kolom — tidak pernah nilai data pegawai
 * (NFR-PR04), sehingga aman disimpan di dataset.kualitas dan ditampilkan ke Admin/Pimpinan.
 *
 * Pemeriksaan:
 * 1. Perbandingan dengan dataset terbit sebelumnya: jumlah baris, NIP baru/hilang, keterisian kolom.
 * 2. Deteksi pola data sensitif dari ISI kolom (NIK/NPWP, nomor HP, email) pada kolom yang
 *    klasifikasinya umum/pribadi — mencegah data sensitif terkirim lewat kolom bernama polos.
 *
 * Tingkat: kritis (wajib dikonfirmasi sebelum terbit), peringatan, info.
 */
class PemeriksaKualitas
{
    private const SAMPEL_PER_KOLOM = 300;

    // Pola dicocokkan setelah spasi dibuang
    private const POLA = [
        'nik_npwp' => '/^\d{16}$/',
        'npwp' => '/^(\d{15}|\d{2}\.\d{3}\.\d{3}\.\d-\d{3}\.\d{3})$/',
        'telepon' => '/^(\+?62|0)8\d{7,11}$/',
        'email' => '/^[^@\s]+@[^@\s]+\.[a-z]{2,}$/i',
    ];

    /** @return array{diperiksa_pada: string, pembanding: ?array, ringkasan: array, temuan: array<int, array>} */
    public function periksa(Dataset $dataset): array
    {
        $cfg = config('prism.kualitas');
        $temuan = [];
        $jumlah = $dataset->jumlah_baris ?? $dataset->baris()->count();

        // v5: dibandingkan dengan file sejenis (jenis data acuan sama): LHKPN dengan LHKPN
        $pembanding = Dataset::where('status', 'terbit')
            ->whereKeyNot($dataset->id)
            ->where('lembar_acuan_id', $dataset->lembar_acuan_id ?? Lembar::utamaId())
            ->whereNull('data_dimusnahkan_pada')
            ->orderByRaw('periode < ? DESC', [$dataset->periode])
            ->orderByDesc('periode')
            ->first(['id', 'judul', 'periode', 'jumlah_baris']);

        $ringkasan = ['jumlah_baris' => $jumlah];

        if ($pembanding !== null && $pembanding->jumlah_baris > 0) {
            $ringkasan['jumlah_baris_pembanding'] = $pembanding->jumlah_baris;
            $persen = round(($jumlah - $pembanding->jumlah_baris) / $pembanding->jumlah_baris * 100, 1);
            if (abs($persen) >= $cfg['perubahan_baris_peringatan']) {
                $temuan[] = [
                    'kode' => 'JUMLAH_BARIS_BERUBAH',
                    'tingkat' => abs($persen) >= $cfg['perubahan_baris_kritis'] ? 'kritis' : 'peringatan',
                    'nilai' => ['sebelum' => $pembanding->jumlah_baris, 'sesudah' => $jumlah, 'persen' => $persen],
                ];
            }

            $temuan = [...$temuan, ...$this->bandingkanNip($dataset, $pembanding, $ringkasan), ...$this->bandingkanKeterisian($dataset, $pembanding)];
        }

        $temuan = [...$temuan, ...$this->polaSensitif($dataset)];

        return [
            'diperiksa_pada' => now()->toIso8601String(),
            'pembanding' => $pembanding ? [
                'id' => $pembanding->id, 'judul' => $pembanding->judul, 'periode' => $pembanding->periode->format('Y-m'),
            ] : null,
            'ringkasan' => $ringkasan,
            'temuan' => $temuan,
        ];
    }

    // v3: NIP data pokok (sheet utama), dari kolom dataset_baris.nip yang terisi saat impor.
    // v5: NIP sheet acuan file (mis. LHKPN) bila file tidak berisi data pokok.
    private function bandingkanNip(Dataset $dataset, Dataset $pembanding, array &$ringkasan): array
    {
        $utama = Lembar::whereKey($dataset->lembar_acuan_id ?? Lembar::utamaId())->first(['id', 'kolom_kunci_id']);
        if ($utama?->kolom_kunci_id === null) {
            return [];
        }

        $nipDari = fn () => "SELECT DISTINCT btrim(nip) FROM dataset_baris WHERE dataset_id = ? AND lembar_id = ? AND coalesce(btrim(nip), '') <> ''";
        $hitung = fn (string $a, string $b) => (int) DB::selectOne(
            "SELECT count(*) AS n FROM ({$nipDari()} EXCEPT {$nipDari()}) x",
            [$a, $utama->id, $b, $utama->id],
        )->n;

        $baru = $hitung($dataset->id, $pembanding->id);
        $hilang = $hitung($pembanding->id, $dataset->id);
        $total = (int) DB::selectOne("SELECT count(*) AS n FROM ({$nipDari()}) x", [$pembanding->id, $utama->id])->n;
        $ringkasan += ['nip_baru' => $baru, 'nip_hilang' => $hilang];

        if ($hilang === 0 || $total === 0) {
            return $baru > 0 ? [['kode' => 'NIP_BARU', 'tingkat' => 'info', 'nilai' => ['jumlah' => $baru]]] : [];
        }

        $persen = round($hilang / $total * 100, 1);

        return array_values(array_filter([
            [
                'kode' => 'NIP_HILANG',
                'tingkat' => $persen >= config('prism.kualitas.nip_hilang_kritis') ? 'kritis' : 'info',
                'nilai' => ['jumlah' => $hilang, 'persen' => $persen],
            ],
            $baru > 0 ? ['kode' => 'NIP_BARU', 'tingkat' => 'info', 'nilai' => ['jumlah' => $baru]] : null,
        ]));
    }

    // v3: persentase keterisian dihitung per jenis data (sheet), terhadap jumlah baris sheet itu
    private function bandingkanKeterisian(Dataset $dataset, Dataset $pembanding): array
    {
        $cfg = config('prism.kualitas');
        $isi = fn (string $id) => collect(DB::select(
            "SELECT e.key, count(*) FILTER (WHERE btrim(e.value) <> '') AS isi
             FROM dataset_baris b, jsonb_each_text(b.data) e WHERE b.dataset_id = ? GROUP BY e.key",
            [$id],
        ))->pluck('isi', 'key');
        $barisPerLembar = fn (string $id) => DB::table('dataset_baris')->where('dataset_id', $id)
            ->groupBy('lembar_id')->selectRaw('lembar_id, count(*) AS n')->pluck('n', 'lembar_id');

        $sekarang = $isi($dataset->id);
        $sebelum = $isi($pembanding->id);
        $kolom = MasterKolom::whereIn('kode', $sekarang->keys())->get(['kode', 'nama', 'lembar_id'])->keyBy('kode');
        $jumlahSekarang = $barisPerLembar($dataset->id);
        $jumlahSebelum = $barisPerLembar($pembanding->id);

        $temuan = [];
        foreach ($sekarang as $kode => $n) {
            $lembar = $kolom[$kode]->lembar_id ?? null;
            $penyebut = (int) ($jumlahSekarang[$lembar] ?? 0);
            $penyebutSebelum = (int) ($jumlahSebelum[$lembar] ?? 0);
            if (! $sebelum->has($kode) || $penyebut === 0 || $penyebutSebelum === 0) {
                continue;
            }
            $persenSekarang = round($n / $penyebut * 100, 1);
            $persenSebelum = round($sebelum[$kode] / $penyebutSebelum * 100, 1);
            $turun = round($persenSebelum - $persenSekarang, 1);
            if ($turun >= $cfg['keterisian_turun_peringatan']) {
                $temuan[] = [
                    'kode' => 'KETERISIAN_TURUN',
                    'tingkat' => $turun >= $cfg['keterisian_turun_kritis'] ? 'kritis' : 'peringatan',
                    'kolom' => $kode,
                    'nama_kolom' => $kolom[$kode]->nama ?? $kode,
                    'nilai' => ['sebelum' => $persenSebelum, 'sesudah' => $persenSekarang],
                ];
            }
        }

        return $temuan;
    }

    private function polaSensitif(Dataset $dataset): array
    {
        /** @var Collection<string, MasterKolom> $kolom */
        $kolom = MasterKolom::whereIn('id', $dataset->kolom()->whereNotNull('master_kolom_id')->pluck('master_kolom_id'))
            ->whereIn('klasifikasi', ['umum', 'pribadi'])
            ->get(['kode', 'nama', 'klasifikasi'])->keyBy('kode');
        if ($kolom->isEmpty()) {
            return [];
        }

        $tanda = implode(', ', array_fill(0, $kolom->count(), '?'));
        $sampel = collect(DB::select(
            "SELECT key, value FROM (
                SELECT e.key, e.value, row_number() OVER (PARTITION BY e.key ORDER BY b.nomor_baris) AS rn
                FROM dataset_baris b, jsonb_each_text(b.data) e
                WHERE b.dataset_id = ? AND b.nomor_baris <= ? AND e.key IN ({$tanda}) AND btrim(e.value) <> ''
             ) t WHERE rn <= ?",
            // Hanya baris awal tiap sheet yang dibaca, agar file puluhan sheet tetap cepat diperiksa
            [$dataset->id, self::SAMPEL_PER_KOLOM * 4 + 1, ...$kolom->keys(), self::SAMPEL_PER_KOLOM],
        ))->groupBy('key');

        $minimal = config('prism.kualitas.pola_sensitif_minimal');
        $temuan = [];
        foreach ($sampel as $kode => $nilai) {
            $n = $nilai->count();
            foreach (self::POLA as $pola => $regex) {
                $cocok = $nilai->filter(fn ($v) => preg_match($regex, preg_replace('/\s+/', '', $v->value)))->count();
                $persen = round($cocok / $n * 100, 1);
                if ($persen < $minimal) {
                    continue;
                }

                $k = $kolom[$kode];
                // Nomor HP & email wajar di kolom "pribadi"; NIK/NPWP seharusnya "sensitif"
                $tingkat = match (true) {
                    $k->klasifikasi === 'umum' => 'kritis',
                    in_array($pola, ['nik_npwp', 'npwp'], true) => 'peringatan',
                    default => null,
                };
                if ($tingkat !== null) {
                    $temuan[] = [
                        'kode' => 'POLA_SENSITIF',
                        'tingkat' => $tingkat,
                        'kolom' => $kode,
                        'nama_kolom' => $k->nama,
                        'nilai' => ['pola' => $pola, 'persen' => $persen, 'klasifikasi' => $k->klasifikasi, 'sampel' => $n],
                    ];
                }
                break;
            }
        }

        return $temuan;
    }

    /**
     * Saran klasifikasi dari nama header kolom baru (FR-110 #3). Hanya saran: kolom baru tetap
     * default sensitif (BR-023) sampai Admin memutuskan.
     */
    public static function saranKlasifikasi(string $header): string
    {
        $h = ' '.KamusNormal::teks($header).' ';
        $ada = fn (array $kata) => collect($kata)->contains(fn ($k) => str_contains($h, " {$k} ") || str_contains($h, " {$k}"));

        return match (true) {
            $ada(['ktp', 'nik', 'npwp', 'rekening', 'bank', 'gaji', 'pajak', 'darah', 'agama', 'sanksi', 'hukuman', 'bpjs', 'kesehatan', 'dplk', 'salary', 'tax', 'religion', 'blood', 'account']) => 'sensitif',
            $ada(['lahir', 'alamat', 'telp', 'telepon', 'hp', 'email', 'nikah', 'kelamin', 'nama', 'birth', 'address', 'phone', 'gender', 'marital']) => 'pribadi',
            $ada(['unit', 'jabatan', 'posisi', 'grade', 'jenjang', 'organisasi', 'divisi', 'bidang', 'job', 'position', 'org', 'cost', 'area', 'group', 'grp']) => 'umum',
            default => 'sensitif',
        };
    }
}
