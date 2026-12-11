<?php

namespace App\Exports;

use Carbon\CarbonInterface;

// Identitas satu unduhan yang dicantumkan di file (FR-064): properti dokumen, sheet
// "Keterangan", dan header/footer cetak. $id = id bukti pernyataan_unduhan yang akan dibuat.
final readonly class PenandaUnduhan
{
    public function __construct(
        public string $id,
        public string $nama,
        public string $email,
        public ?string $divisi,
        public CarbonInterface $waktu,
        public string $tujuan,
        public int $versi,
        public string $bahasa,
        // v2: uraian filter baris yang diterapkan & nama kolom yang disamarkan (FR-131, FR-151)
        public ?string $cakupanBaris = null,
        public array $kolomDisamarkan = [],
    ) {}

    // Teks dalam bahasa pernyataan yang disetujui pengunduh
    public function teks(string $kunci, array $ganti = []): string
    {
        return __("ekspor.{$kunci}", $ganti, $this->bahasa);
    }

    public function waktuTampil(): string
    {
        return $this->waktu->copy()->setTimezone(config('prism.zona_waktu_tampilan'))->format('d-m-Y H:i').' WIB';
    }
}
