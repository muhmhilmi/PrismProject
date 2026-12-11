<?php

namespace Tests\Support;

use App\Models\Dataset;
use App\Models\DatasetBaris;
use App\Models\DatasetKolom;
use App\Models\Distribusi;
use App\Models\Divisi;
use App\Models\MasterKolom;
use App\Models\PaketKolom;
use App\Models\PemberianAkses;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Skenario data dummy untuk test addendum v2: 10 pegawai fiktif dengan kolom kategori
 * (jenjang, unit) yang dapat difilter, kolom pribadi, dan kolom sensitif (NIK).
 */
class DataV2
{
    /** @return Collection<string, MasterKolom> */
    public static function kolom(): Collection
    {
        $buat = function (string $kode, string $nama, string $klasifikasi, int $urutan, bool $filter = false, string $kategori = 'lainnya') {
            return MasterKolom::firstWhere('kode', $kode) ?? MasterKolom::factory()->create([
                'kode' => $kode, 'nama' => $nama, 'klasifikasi' => $klasifikasi, 'urutan' => $urutan,
                'dapat_difilter' => $filter, 'kategori' => $kategori,
            ]);
        };

        $nip = $buat('nip', 'NIP', 'pribadi', 1);
        $nip->forceFill(['is_kunci' => true])->save();

        return collect([
            'nip' => $nip,
            'nama_lengkap' => $buat('nama_lengkap', 'Nama Lengkap', 'pribadi', 2),
            'jenjang' => $buat('jenjang', 'Jenjang - Main Grp Text', 'umum', 3, true, 'jenjang_posisi'),
            'unit' => $buat('unit', 'Organizational Unit', 'umum', 4, true, 'identitas_organisasi'),
            'nik' => $buat('nik', 'Nomor KTP', 'sensitif', 5),
        ]);
    }

    /** 10 baris: 2 manajemen atas, 3 manajemen menengah, 5 fungsional (3 di unit pengadaan) */
    public static function baris(): array
    {
        $baris = [];
        $isi = [
            ['MANAJEMEN ATAS', 'DIVISI AKUNTANSI'], ['MANAJEMEN ATAS', 'DIVISI PENGADAAN'],
            ['MANAJEMEN MENENGAH', 'DIVISI AKUNTANSI'], ['MANAJEMEN MENENGAH', 'DIVISI ANGGARAN'], ['MANAJEMEN MENENGAH', 'DIVISI PENGADAAN'],
            ['FUNGSIONAL', 'DIVISI PENGADAAN'], ['FUNGSIONAL', 'DIVISI PENGADAAN PEMBANGKIT'], ['FUNGSIONAL', 'DIVISI PENGADAAN'],
            ['FUNGSIONAL', 'DIVISI AKUNTANSI'], ['FUNGSIONAL', 'DIVISI ANGGARAN'],
        ];
        foreach ($isi as $i => [$jenjang, $unit]) {
            $baris[$i + 2] = [
                'nip' => sprintf('9%03dZY', $i), 'nama_lengkap' => "Pegawai Fiktif {$i}",
                'jenjang' => $jenjang, 'unit' => $unit, 'nik' => sprintf('32010000000000%02d', $i),
            ];
        }

        return $baris;
    }

    public static function dataset(array $atribut = [], ?array $baris = null): Dataset
    {
        $kolom = self::kolom();
        $baris ??= self::baris();
        $dataset = Dataset::factory()->terbit(count($baris))->create($atribut);
        foreach ($kolom->values() as $i => $k) {
            DatasetKolom::create([
                'dataset_id' => $dataset->id, 'posisi' => $i + 1, 'header_asli' => $k->nama,
                'status_pemetaan' => 'dikenal', 'master_kolom_id' => $k->id,
            ]);
        }
        foreach ($baris as $nomor => $data) {
            DatasetBaris::create(['dataset_id' => $dataset->id, 'nomor_baris' => $nomor, 'data' => $data]);
        }

        return $dataset;
    }

    /**
     * Distribusi aktif ke divisi baru beserta PIC-nya.
     *
     * @return array{distribusi: Distribusi, pic: User, divisi: Divisi, pemberian: PemberianAkses, dataset: Dataset}
     */
    public static function distribusi(array $kodePaket = ['nip', 'nama_lengkap', 'jenjang', 'unit', 'nik'], array $samarkan = [], ?array $filter = null, ?Dataset $dataset = null): array
    {
        $dataset ??= self::dataset();
        $kolom = self::kolom();
        $paket = PaketKolom::buatPaket(
            collect($kodePaket)->map(fn ($k) => $kolom[$k]->id),
            null,
            collect($samarkan)->map(fn ($k) => $kolom[$k]->id),
        );
        $divisi = Divisi::factory()->create();
        $pic = User::factory()->create(['divisi_id' => $divisi->id]);
        $pemberian = PemberianAkses::factory()->create(['divisi_id' => $divisi->id, 'paket_kolom_id' => $paket->id, 'filter_baris' => $filter]);
        $distribusi = Distribusi::factory()->for($pemberian)->create(['dataset_id' => $dataset->id]);

        return compact('distribusi', 'pic', 'divisi', 'pemberian', 'dataset');
    }

    public static function filter(array ...$kelompok): array
    {
        return ['atau' => array_map(fn ($dan) => ['label' => null, 'dan' => $dan], $kelompok)];
    }

    public static function syarat(string $kolom, string|array $nilai, string $operator = 'sama'): array
    {
        return ['kolom' => $kolom, 'operator' => $operator, 'nilai' => (array) $nilai];
    }
}
