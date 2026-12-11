<?php

namespace App\Exports;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\EmptyCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Color;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Options\HeaderFooter;
use OpenSpout\Writer\XLSX\Properties;
use OpenSpout\Writer\XLSX\Writer;

/**
 * File unduhan satu distribusi (BR-054, BR-055, FR-064), ditulis streaming dengan OpenSpout (v3):
 * satu sheet per jenis data, lalu sheet "Keterangan". Memori tetap kecil walau puluhan sheet.
 *
 * - Hanya kolom yang boleh diterima divisi yang diambil dari database (proyeksi di SQL), urut
 *   nomor baris Excel asal.
 * - Semua sel ditulis sebagai teks: "=HYPERLINK(...)" tidak pernah menjadi formula dan NIP
 *   "00123" tidak berubah menjadi angka (BR-055).
 * - Header/footer cetak & properti dokumen memuat penanda pengunduh dan id bukti.
 */
class BukuUnduhan
{
    private const BARIS_PER_AMBIL = 2000;

    /**
     * @param  array<int, array{nama_sheet: string, query: Builder, kolom: array<int, array{kode: string, nama: string}>}>  $lembar
     * @param  array<int, string>  $disamarkan  kode kolom
     * @param  array<int, string>  $tidakDisertakan  nama jenis data yang tidak bisa disaring (tanpa NIP)
     * @param  Closure(?string): ?string  $samarkan
     */
    public function __construct(
        private array $lembar,
        private string $periode,
        private PenandaUnduhan $penanda,
        private array $disamarkan,
        private Closure $samarkan,
        private array $tidakDisertakan = [],
    ) {}

    public function tulis(string $path, string $folderSementara): void
    {
        $opsi = new Options;
        $opsi->setTempFolder($folderSementara);
        // Shared strings (tipe "s") seperti file Excel biasa, bukan inline string
        $opsi->SHOULD_USE_INLINE_STRINGS = false;
        $opsi->setProperties($this->properti());
        $opsi->setHeaderFooter($this->headerFooter());

        $writer = new Writer($opsi);
        $writer->openToFile($path);
        try {
            foreach (array_values($this->lembar) as $i => $lembar) {
                $sheet = $i === 0 ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
                $sheet->setName($lembar['nama_sheet']);
                $this->tulisData($writer, $lembar);
            }
            $sheet = $writer->addNewSheetAndMakeItCurrent();
            $sheet->setName('Keterangan');
            $sheet->setColumnWidth(26, 1);
            $sheet->setColumnWidth(80, 2);
            $this->tulisKeterangan($writer);
            // Sheet data pertama yang terbuka saat file dibuka
            $writer->setCurrentSheet($writer->getSheets()[0]);
        } finally {
            $writer->close();
        }
    }

    /** @param  array{nama_sheet: string, query: Builder, kolom: array<int, array{kode: string, nama: string}>}  $lembar */
    private function tulisData(Writer $writer, array $lembar): void
    {
        $tebal = (new Style)->setFontBold();
        $writer->addRow(new Row(array_map(fn (array $k) => new StringCell($k['nama'], $tebal), $lembar['kolom'])));

        $kode = array_column($lembar['kolom'], 'kode');
        $samar = array_flip($this->disamarkan);
        foreach ($this->proyeksi($lembar['query'], $kode)->lazyById(self::BARIS_PER_AMBIL, 'dataset_baris.nomor_baris', 'nomor_baris') as $baris) {
            $writer->addRow(new Row(array_map(function (int $i, string $k) use ($baris, $samar) {
                $nilai = $baris->{"k{$i}"};
                if (isset($samar[$k])) {
                    $nilai = ($this->samarkan)($nilai);
                }

                return $this->sel($nilai);
            }, array_keys($kode), $kode)));
        }
    }

    /**
     * jsonb_to_record membongkar JSONB sekali per baris lalu hanya mengambil kolom paket. Nama kolom
     * aman sebagai identifier: kode dijaga CHECK ^[a-z0-9_]+$ di master_kolom.
     *
     * @param  array<int, string>  $kode
     */
    private function proyeksi(Builder $query, array $kode): Builder
    {
        foreach ($kode as $k) {
            if (! preg_match('/^[a-z0-9_]+$/', $k)) {
                throw new InvalidArgumentException("Kode kolom tidak sah: {$k}");
            }
        }
        $definisi = implode(', ', array_map(fn (string $k) => "\"{$k}\" text", $kode));
        $pilih = implode(', ', array_map(fn (int $i, string $k) => "x.\"{$k}\" as k{$i}", array_keys($kode), $kode));

        // Urut nomor baris Excel asal, diambil per keyset (unik dalam satu sheet), bukan OFFSET
        return $query->select('dataset_baris.nomor_baris')
            ->selectRaw($pilih)
            ->crossJoin(DB::raw("LATERAL jsonb_to_record(dataset_baris.data) AS x({$definisi})"));
    }

    private function tulisKeterangan(Writer $writer): void
    {
        $p = $this->penanda;
        $tebal = (new Style)->setFontBold();
        $bungkus = (new Style)->setShouldWrapText();
        $larangan = (new Style)->setFontBold()->setFontColor(Color::rgb(0xB9, 0x1C, 0x1C));

        $baris = [
            [$p->teks('diunduh_oleh'), "{$p->nama} ({$p->email})"],
            [$p->teks('divisi'), $p->divisi ?? '—'],
            [$p->teks('waktu'), $p->waktuTampil()],
            [$p->teks('tujuan'), $p->tujuan],
            [$p->teks('versi'), (string) $p->versi],
            [$p->teks('id_bukti'), $p->id],
            [$p->teks('cakupan_baris'), $p->cakupanBaris ?? $p->teks('semua_baris')],
            [$p->teks('kolom_disamarkan'), $p->kolomDisamarkan === [] ? '—' : implode(', ', $p->kolomDisamarkan)],
        ];
        // v3: jenis data tanpa NIP tidak dapat dibatasi ke pegawai yang boleh diterima divisi
        if ($this->tidakDisertakan !== []) {
            $baris[] = [$p->teks('sheet_tidak_disertakan'), implode(', ', $this->tidakDisertakan)];
        }

        foreach ($baris as [$label, $isi]) {
            // Tujuan diketik pengguna: tetap teks walau diawali "=" (BR-055)
            $writer->addRow(new Row([new StringCell($label, $tebal), new StringCell($isi, $bungkus)]));
        }
        $writer->addRow(new Row([new StringCell($p->teks('larangan'), $larangan)]));
    }

    private function sel(?string $nilai): Cell
    {
        return $nilai === null || $nilai === '' ? new EmptyCell(null, null) : new StringCell($nilai, null);
    }

    // OpenSpout menulis properti & header/footer apa adanya ke XML, jadi di-escape di sini
    private function properti(): Properties
    {
        $p = $this->penanda;
        $x = fn (string $s) => htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        return new Properties(
            title: $x($p->teks('judul_dokumen', ['periode' => $this->periode, 'id' => $p->id])),
            subject: $x($p->teks('subjek', ['id' => $p->id])),
            application: 'PRISM',
            creator: 'PRISM',
            lastModifiedBy: 'PRISM',
            keywords: $x("PRISM, {$p->id}"),
            description: $x($p->teks('larangan')),
        );
    }

    private function headerFooter(): HeaderFooter
    {
        $p = $this->penanda;
        // "&" adalah kode format header/footer Excel; "&&" = karakter & biasa
        $teks = fn (string $s) => str_replace('&', '&&', $s);
        $x = fn (string $s) => htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        return new HeaderFooter(
            oddHeader: $x('&L'.$teks($p->teks('header_cetak', ['nama' => "{$p->nama} ({$p->email})"])).'&R'.$teks($p->waktuTampil())),
            oddFooter: $x('&L'.$teks($p->teks('footer_cetak', ['id' => $p->id])).'&R&P / &N'),
        );
    }
}
