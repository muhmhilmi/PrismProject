<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\MasterKolom;
use Illuminate\Database\Eloquent\Collection;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

// Hasil HeaderMatcher::cocokkan() untuk satu file (FR-040). Posisi = nomor kolom
// di file, mulai 1 (kolom A).
final readonly class HasilPencocokanHeader
{
    /**
     * $pemetaan: header terisi urut posisi, status dikenal / baru / nonaktif.
     * $headerKosong: boleh diabaikan atau tidak (BR-035) diputuskan pembaca file, yang melihat isi selnya.
     *
     * @param  array<int, array{posisi: int, header_asli: string, status_pemetaan: string, master_kolom: ?MasterKolom}>  $pemetaan
     * @param  array<int, int>  $headerKosong  posisi kolom berheader kosong
     * @param  array<int, array<int, array{posisi: int, header_asli: string}>>  $duplikat  kelompok header yang sama (BR-036)
     * @param  Collection<int, MasterKolom>  $kolomHilang  kolom aktif Master Kolom yang tidak ada di file
     */
    public function __construct(
        public array $pemetaan,
        public array $headerKosong,
        public array $duplikat,
        public bool $adaNip,
        public Collection $kolomHilang,
    ) {}

    // Tolak file yang tidak bisa diimpor: header duplikat (BR-036), lalu tanpa NIP (BR-037).
    // v3: NIP wajib hanya di sheet data pokok (lembar utama); $sheet disebut bila file punya banyak sheet.
    public function pastikanSah(bool $wajibNip = true, ?string $sheet = null): void
    {
        if ($this->duplikat !== []) {
            throw new BusinessRuleException('HEADER_DUPLIKAT', status: 422, extra: [
                'errors' => ['file' => array_map(fn (array $k) => ($sheet ? "{$sheet}: " : '').$this->rincianDuplikat($k), $this->duplikat)],
                'sheet' => $sheet,
            ]);
        }

        if ($wajibNip && ! $this->adaNip) {
            throw new BusinessRuleException('KOLOM_NIP_TIDAK_ADA', status: 422, extra: ['sheet' => $sheet]);
        }
    }

    /** @return array<string, int> jumlah header per status pemetaan */
    public function jumlahPerStatus(): array
    {
        return array_count_values(array_column($this->pemetaan, 'status_pemetaan')) + ['dikenal' => 0, 'baru' => 0, 'nonaktif' => 0];
    }

    // Mis. "Header duplikat: NIP, nip (kolom B, G)" — huruf kolom seperti di Excel
    private function rincianDuplikat(array $kelompok): string
    {
        return __('pesan.HEADER_DUPLIKAT_RINCIAN', [
            'header' => implode(', ', array_unique(array_map('trim', array_column($kelompok, 'header_asli')))),
            'kolom' => implode(', ', array_map(
                fn (array $header) => Coordinate::stringFromColumnIndex($header['posisi']),
                $kelompok,
            )),
        ]);
    }
}
