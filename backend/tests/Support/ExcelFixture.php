<?php

namespace Tests\Support;

use App\Models\MasterKolom;
use App\Services\DummyExcel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

// File .xlsx sementara untuk test (NFR-PR05): dibangkitkan saat test berjalan, berisi
// data dummy, dan dihapus otomatis setelah setiap test (lihat tests/Pest.php).
class ExcelFixture
{
    /** @var array<int, string> */
    private static array $file = [];

    /**
     * Tulis file dengan header & baris persis seperti diberikan, termasuk kasus
     * yang sengaja salah (header duplikat, tanpa NIP, serial tanggal, NIP "00123").
     *
     * @param  array<int, string>  $header
     * @param  array<int, array<int, mixed>>  $baris
     */
    public static function buat(array $header, array $baris = []): string
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'prism-fixture-'.Str::random(12).'.xlsx';
        DummyExcel::tulis($path, $header, $baris);
        self::$file[] = $path;

        return $path;
    }

    /**
     * v3: file banyak sheet seperti hasil unggah browser.
     *
     * @param  array<string, array{0: array<int, string>, 1?: array<int, array<int, mixed>>}>  $sheet  nama sheet → [header, baris]
     */
    public static function banyakSheet(array $sheet, string $namaFile = 'data-pegawai.xlsx'): UploadedFile
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'prism-fixture-'.Str::random(12).'.xlsx';
        DummyExcel::tulisBanyakSheet($path, array_map(
            fn (string $nama, array $isi) => ['nama' => $nama, 'header' => $isi[0], 'baris' => $isi[1] ?? []],
            array_keys($sheet),
            $sheet,
        ));
        self::$file[] = $path;

        return new UploadedFile($path, $namaFile, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    /**
     * File seperti hasil unggah browser, untuk test endpoint unggah.
     *
     * @param  array<int, string>  $header
     * @param  array<int, array<int, mixed>>  $baris
     */
    public static function unggahan(array $header, array $baris = [], string $namaFile = 'data-pegawai.xlsx'): UploadedFile
    {
        return new UploadedFile(
            self::buat($header, $baris),
            $namaFile,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true,
        );
    }

    /**
     * File sungguhan berisi byte apa adanya (mis. CSV yang diganti nama .xlsx), agar
     * deteksi jenis file dari isinya ikut teruji. UploadedFile::fake() melaporkan
     * jenis file dari namanya saja.
     */
    public static function fileMentah(string $isi, string $namaFile): UploadedFile
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'prism-fixture-'.Str::random(12);
        file_put_contents($path, $isi);
        self::$file[] = $path;

        return new UploadedFile($path, $namaFile, null, null, true);
    }

    /**
     * Header & baris pegawai fiktif dari Master Kolom aktif (urut posisi di file).
     *
     * @param  array<int, string>  $tanpaKode  kode kolom yang tidak disertakan
     * @return array{0: array<int, string>, 1: array<int, array<int, mixed>>}
     */
    public static function pegawai(int $jumlah = 5, array $tanpaKode = [], ?int $seed = 1): array
    {
        $kolom = MasterKolom::where('is_active', true)
            ->whereNotIn('kode', $tanpaKode)
            ->orderBy('urutan')
            ->get(['kode', 'nama', 'tipe_data']);

        $dummy = new DummyExcel($seed);
        $daftarKolom = $kolom->toArray();
        $baris = [];
        foreach (range(1, $jumlah) as $nomor) {
            $baris[] = $dummy->baris($daftarKolom, $nomor);
        }

        return [$kolom->pluck('nama')->all(), $baris];
    }

    public static function hapusSemua(): void
    {
        foreach (self::$file as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        self::$file = [];
    }
}
