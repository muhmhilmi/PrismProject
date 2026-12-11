<?php

namespace App\Console\Commands;

use App\Models\MasterKolom;
use App\Services\DummyExcel;
use App\Services\HeaderMatcher;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

// File Excel pegawai FIKTIF untuk dev, test manual, dan desainer (NFR-PR06, 15.7).
// Header = Master Kolom aktif, urut posisi di file. Opsi --tanpa & --kolom-tambahan
// meniru file bulan berikutnya yang kehilangan atau mendapat kolom baru.
#[Signature('prism:dummy-excel
    {--baris=3000 : Jumlah pegawai fiktif (1–20001; 20001 untuk menguji batas 20.000 baris)}
    {--kolom-tambahan= : Header baru yang belum ada di Master Kolom, pisahkan dengan koma}
    {--tanpa= : Kolom yang tidak disertakan (nama atau kode), pisahkan dengan koma}
    {--output= : Path file .xlsx (default storage/app/private/dummy/)}
    {--seed= : Angka seed agar isi file bisa dibuat ulang sama persis}')]
#[Description('Buat file Excel berisi data pegawai fiktif (bukan data asli)')]
class BuatDummyExcel extends Command
{
    private const BARIS_MAKS = 20001;

    public function handle(): int
    {
        $jumlahBaris = filter_var($this->option('baris'), FILTER_VALIDATE_INT);
        if ($jumlahBaris === false || $jumlahBaris < 1 || $jumlahBaris > self::BARIS_MAKS) {
            $this->error('--baris harus bilangan bulat 1–'.self::BARIS_MAKS.'.');

            return self::FAILURE;
        }

        $kolom = MasterKolom::where('is_active', true)->orderBy('urutan')->get(['kode', 'nama', 'tipe_data']);
        if ($kolom->isEmpty()) {
            $this->error('Master Kolom masih kosong. Jalankan dulu: php artisan db:seed --class=MasterKolomSeeder');

            return self::FAILURE;
        }

        // --tanpa dicocokkan ke nama (tanpa beda huruf besar/kecil & spasi) atau kode
        $tanpa = $this->daftarOpsi('tanpa');
        $tidakDikenal = [];
        foreach ($tanpa as $nama) {
            $cocok = fn (MasterKolom $k) => $k->kode === $nama || HeaderMatcher::normalisasi($k->nama) === HeaderMatcher::normalisasi($nama);
            if (! $kolom->contains($cocok)) {
                $tidakDikenal[] = $nama;
            }
            $kolom = $kolom->reject($cocok)->values();
        }
        if ($tidakDikenal !== []) {
            $this->error('Kolom di --tanpa tidak ada di Master Kolom aktif: '.implode(', ', $tidakDikenal));

            return self::FAILURE;
        }

        // Kolom tambahan tidak punya kode, jadi diisi teks acak
        $daftarKolom = [
            ...$kolom->map(fn (MasterKolom $k) => ['kode' => $k->kode, 'nama' => $k->nama, 'tipe_data' => $k->tipe_data])->all(),
            ...array_map(fn ($nama) => ['kode' => null, 'nama' => $nama, 'tipe_data' => 'teks'], $this->daftarOpsi('kolom-tambahan')),
        ];
        if ($daftarKolom === []) {
            $this->error('Tidak ada kolom tersisa untuk ditulis.');

            return self::FAILURE;
        }

        $path = $this->option('output') ?: storage_path('app/private/dummy/dummy-pegawai-'.now()->format('Ymd-His')
            ."-{$jumlahBaris}x".count($daftarKolom).'.xlsx');
        if (! Str::endsWith(Str::lower($path), '.xlsx')) {
            $this->error('--output harus berakhiran .xlsx.');

            return self::FAILURE;
        }
        File::ensureDirectoryExists(dirname($path));

        // PhpSpreadsheet menyimpan seluruh sel di memori (±1 KB per sel, 3.000×132 ≈ 330 MB).
        // Batas memori dinaikkan seperlunya, hanya untuk command developer ini.
        $perluMb = 128 + intdiv($jumlahBaris * count($daftarKolom), 1024);
        $batasBytes = ini_parse_quantity(ini_get('memory_limit'));
        if ($batasBytes !== -1 && $batasBytes < $perluMb * 1048576) {
            ini_set('memory_limit', "{$perluMb}M");
        }
        $mulai = microtime(true);

        $dummy = new DummyExcel($this->option('seed') === null ? null : (int) $this->option('seed'));
        $progress = $this->output->createProgressBar($jumlahBaris);
        $baris = function () use ($dummy, $daftarKolom, $jumlahBaris, $progress) {
            for ($nomor = 1; $nomor <= $jumlahBaris; $nomor++) {
                $progress->advance();

                yield $dummy->baris($daftarKolom, $nomor);
            }
        };

        DummyExcel::tulis($path, array_column($daftarKolom, 'nama'), $baris());
        $progress->finish();
        $this->newLine(2);

        $this->info("File dibuat: {$path}");
        $this->line(sprintf('%d baris × %d kolom, %.1f MB, %.1f detik.',
            $jumlahBaris, count($daftarKolom), filesize($path) / 1048576, microtime(true) - $mulai));
        $this->warn('Isi file FIKTIF. Tetap jangan commit file .xlsx ke Git.');

        return self::SUCCESS;
    }

    /** @return array<int, string> */
    private function daftarOpsi(string $nama): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) $this->option($nama))), 'strlen'));
    }
}
