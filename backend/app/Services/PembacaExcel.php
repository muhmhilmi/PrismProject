<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use Closure;
use DateInterval;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use Throwable;

/**
 * Membaca file Excel unggahan secara streaming (OpenSpout) — memori tetap kecil berapa pun jumlah
 * sheet & barisnya (v3, menggantikan pembacaan PhpSpreadsheet per potongan yang membaca ulang file).
 *
 * - struktur(): nama & header (baris 1) setiap sheet, tanpa membaca isi. Dipakai saat unggah.
 * - jelajahi(): baris data (baris 2 dst.) sheet yang dipilih, nomor baris sama dengan di Excel.
 *   Nilai sel rumus = hasil hitung yang tersimpan di file; sel tanggal = DateTimeImmutable.
 */
class PembacaExcel
{
    // Batas per sheet; jumlah tepat dihitung saat impor
    public const BARIS_DATA_MAKS = 20000;

    public const KOLOM_MAKS = 300;

    public const LEMBAR_MAKS = 100;

    // Galat dari callback pemanggil diteruskan apa adanya, bukan dianggap file rusak
    private ?Throwable $galatPemanggil = null;

    /**
     * @return array<int, array{posisi: int, nama: string, header: array<int, mixed>}> urut posisi sheet (mulai 1)
     */
    public function struktur(string $path): array
    {
        $sheet = [];
        $this->buka($path, function (Reader $reader) use (&$sheet) {
            foreach ($reader->getSheetIterator() as $posisi => $lembar) {
                if ($posisi > self::LEMBAR_MAKS) {
                    $this->melebihiBatas(__('pesan.MELEBIHI_BATAS_LEMBAR', ['maks' => self::LEMBAR_MAKS]));
                }
                $header = [];
                foreach ($lembar->getRowIterator() as $nomor => $baris) {
                    // Hanya baris 1; sisa sheet tidak dibaca
                    $header = $nomor === 1 ? $this->nilai($baris->getCells()) : [];
                    break;
                }
                $sheet[] = ['posisi' => $posisi, 'nama' => $lembar->getName(), 'header' => $header];
            }
        });

        // Nama sheet disebut di pesan hanya bila file berisi lebih dari satu sheet
        foreach ($sheet as $s) {
            $this->periksaHeader($s['header'], count($sheet) > 1 ? ' ('.$s['nama'].')' : '');
        }

        if (! collect($sheet)->contains(fn (array $s) => array_filter($s['header'], fn ($h) => HeaderMatcher::normalisasi((string) $h) !== '') !== [])) {
            throw new BusinessRuleException('FILE_KOSONG', status: 422);
        }

        return $sheet;
    }

    /**
     * Baca cuplikan workbook untuk ditampilkan kepada Admin HR sebelum/selama validasi.
     * Pembacaan tetap streaming dan dibatasi 30 baris per sheet.
     *
     * @return array<int, array{posisi:int,nama:string,header:array<int,mixed>,baris:array<int,array{nomor:int,nilai:array<int,mixed>}>}>
     */
    public function pratinjau(string $path, int $posisiTarget = 1, int $maksBaris = 30): array
    {
        $hasil = [];
        $this->buka($path, function (Reader $reader) use (&$hasil, $posisiTarget, $maksBaris) {
            foreach ($reader->getSheetIterator() as $posisi => $lembar) {
                if ($posisi > self::LEMBAR_MAKS) {
                    $this->melebihiBatas(__('pesan.MELEBIHI_BATAS_LEMBAR', ['maks' => self::LEMBAR_MAKS]));
                }
                if ($posisi !== $posisiTarget) {
                    continue;
                }

                $header = [];
                $barisData = [];
                foreach ($lembar->getRowIterator() as $nomor => $baris) {
                    $nilai = $this->nilai($baris->getCells());
                    if ($nomor === 1) {
                        $header = $nilai;
                        continue;
                    }
                    if (count($barisData) < $maksBaris) {
                        $barisData[] = ['nomor' => $nomor, 'nilai' => $nilai];
                    } else {
                        break;
                    }
                }

                $hasil[] = [
                    'posisi' => $posisi,
                    'nama' => $lembar->getName(),
                    'header' => $header,
                    'baris' => $barisData,
                ];
            }
        });

        return $hasil;
    }

    /**
     * Panggil $perBaris(posisiSheet, nomorBaris, nilaiSel[]) untuk setiap baris data sheet yang
     * $dipilih(posisiSheet) bernilai true. Baris kosong ikut diteruskan agar nomor baris tepat.
     *
     * @param  Closure(int): bool  $dipilih
     * @param  Closure(int, int, array<int, mixed>): void  $perBaris
     */
    public function jelajahi(string $path, Closure $dipilih, Closure $perBaris): void
    {
        $this->buka($path, function (Reader $reader) use ($dipilih, $perBaris) {
            foreach ($reader->getSheetIterator() as $posisi => $lembar) {
                if (! $dipilih($posisi)) {
                    continue;
                }
                foreach ($lembar->getRowIterator() as $nomor => $baris) {
                    if ($nomor > 1) {
                        try {
                            $perBaris($posisi, $nomor, $this->nilai($baris->getCells()));
                        } catch (Throwable $e) {
                            $this->galatPemanggil = $e;

                            throw $e;
                        }
                    }
                }
            }
        });
    }

    /** @param  Closure(Reader): void  $aksi */
    private function buka(string $path, Closure $aksi): void
    {
        $opsi = new Options;
        $opsi->SHOULD_PRESERVE_EMPTY_ROWS = true;
        $opsi->SHOULD_FORMAT_DATES = false;
        $reader = new Reader($opsi);

        try {
            $reader->open($path);
        } catch (Throwable) {
            throw new BusinessRuleException('FILE_TIDAK_VALID', status: 422);
        }

        try {
            $aksi($reader);
        } catch (BusinessRuleException $e) {
            throw $e;
        } catch (Throwable $e) {
            if ($e === $this->galatPemanggil) {
                throw $e;
            }
            // Pesan asli bisa memuat isi sel; cukup jenis galatnya
            report(new \RuntimeException('Membaca Excel gagal: '.$e::class));

            throw new BusinessRuleException('FILE_TIDAK_VALID', status: 422);
        } finally {
            $this->galatPemanggil = null;
            $reader->close();
        }
    }

    /**
     * @param  array<int, Cell>  $sel
     * @return array<int, mixed> indeks 0 = kolom A
     */
    private function nilai(array $sel): array
    {
        $hasil = [];
        foreach ($sel as $indeks => $cell) {
            $isi = $cell instanceof FormulaCell ? $cell->getComputedValue() : $cell->getValue();
            // Durasi (format jam) disimpan sebagai teks jj:mm:dd
            $hasil[$indeks] = $isi instanceof DateInterval ? $isi->format('%H:%I:%S') : $isi;
        }

        return $hasil;
    }

    private function periksaHeader(array $header, string $keteranganSheet): void
    {
        $terisi = array_filter($header, fn ($teks) => HeaderMatcher::normalisasi((string) $teks) !== '');
        if (count($terisi) > self::KOLOM_MAKS) {
            $this->melebihiBatas(__('pesan.MELEBIHI_BATAS_KOLOM', ['maks' => self::KOLOM_MAKS]).$keteranganSheet);
        }
        $terlaluPanjang = array_keys(array_filter($header, fn ($teks) => mb_strlen((string) $teks) > 255));
        if ($terlaluPanjang !== []) {
            $this->melebihiBatas(__('pesan.MELEBIHI_BATAS_HEADER', ['kolom' => implode(', ', array_map(
                fn (int $indeks) => Coordinate::stringFromColumnIndex($indeks + 1),
                $terlaluPanjang,
            ))]).$keteranganSheet);
        }
    }

    private function melebihiBatas(string $rincian): never
    {
        throw new BusinessRuleException('MELEBIHI_BATAS', status: 422, extra: ['errors' => ['file' => [$rincian]]]);
    }
}
