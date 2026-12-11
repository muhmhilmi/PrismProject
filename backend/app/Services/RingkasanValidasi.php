<?php

namespace App\Services;

// Mengumpulkan ringkasan validasi selama impor (FR-042). Impor tetap berhasil
// walau ada temuan (A-08); Admin HR meninjaunya sebelum menerbitkan.
class RingkasanValidasi
{
    private const CONTOH_NIP = 50;

    private const CONTOH_TANGGAL = 20;

    private int $jumlahBaris = 0;

    // Nomor baris Excel terakhir yang berisi data
    private int $barisTerakhir = 1;

    private array $nipKosong = [];

    /** @var array<string, array<int, int>> NIP → nomor baris */
    private array $barisPerNip = [];

    private array $tanggalTidakValid = [];

    private array $angkaPresisiHilang = [];

    public function baris(int $nomorBaris, ?string $nip): void
    {
        $this->jumlahBaris++;
        $this->barisTerakhir = max($this->barisTerakhir, $nomorBaris);

        if ($nip === null) {
            $this->nipKosong[] = $nomorBaris;
        } else {
            $this->barisPerNip[$nip][] = $nomorBaris;
        }
    }

    public function masalah(string $masalah, string $kode, int $nomorBaris): void
    {
        if ($masalah === KonversiNilai::TANGGAL_TIDAK_VALID) {
            $this->tanggalTidakValid[$kode][] = $nomorBaris;
        } elseif ($masalah === KonversiNilai::ANGKA_PRESISI_HILANG) {
            $this->angkaPresisiHilang[$kode] = ($this->angkaPresisiHilang[$kode] ?? 0) + 1;
        }
    }

    public function jumlahBaris(): int
    {
        return $this->jumlahBaris;
    }

    // Disimpan di dataset.ringkasan_validasi; memuat contoh NIP agar Admin bisa memperbaiki sumbernya
    public function hasil(): array
    {
        $duplikat = array_filter($this->barisPerNip, fn (array $baris) => count($baris) > 1);

        return [
            'jumlah_baris' => $this->jumlahBaris,
            // Baris kosong di antara header dan baris data terakhir; baris kosong
            // berformat di bawah data (sisa format Excel) tidak dihitung
            'baris_kosong_dilewati' => $this->barisTerakhir - 1 - $this->jumlahBaris,
            'nip_kosong' => [
                'jumlah' => count($this->nipKosong),
                'baris' => array_slice($this->nipKosong, 0, self::CONTOH_NIP),
            ],
            'nip_duplikat' => [
                // Jumlah baris yang NIP-nya muncul lebih dari sekali
                'jumlah' => array_sum(array_map('count', $duplikat)),
                'contoh' => array_map(
                    fn (string $nip, array $baris) => ['nip' => $nip, 'baris' => $baris],
                    array_keys(array_slice($duplikat, 0, self::CONTOH_NIP, true)),
                    array_slice($duplikat, 0, self::CONTOH_NIP, true),
                ),
            ],
            'tanggal_tidak_valid' => array_map(fn (array $baris) => [
                'jumlah' => count($baris),
                'baris' => array_slice($baris, 0, self::CONTOH_TANGGAL),
            ], $this->tanggalTidakValid),
            'angka_presisi_hilang' => $this->angkaPresisiHilang,
        ];
    }

    // Untuk audit: hanya jumlah, tanpa NIP atau nilai data apa pun (NFR-PR04)
    public function untukAudit(): array
    {
        $hasil = $this->hasil();

        return [
            'jumlah_baris' => $hasil['jumlah_baris'],
            'baris_kosong_dilewati' => $hasil['baris_kosong_dilewati'],
            'nip_kosong' => $hasil['nip_kosong']['jumlah'],
            'nip_duplikat' => $hasil['nip_duplikat']['jumlah'],
            'tanggal_tidak_valid' => array_map(fn (array $kolom) => $kolom['jumlah'], $hasil['tanggal_tidak_valid']),
            'angka_presisi_hilang' => $hasil['angka_presisi_hilang'],
        ];
    }
}
