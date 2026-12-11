<?php

namespace App\Console\Commands;

use App\Models\Dataset;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

// FR-070, A-25: salinan file berisi data pegawai tidak boleh tertinggal. Dijadwalkan harian.
// - unggahan/ milik dataset draft > 24 jam: dihapus, dataset tetap draft (impor → FILE_SEMENTARA_HILANG)
// - unggahan/ tanpa dataset (proses terhenti sebelum dataset tersimpan) > 24 jam
// - ekspor/ dan folder kerja Laravel Excel > 1 jam (normalnya sudah dihapus setelah dikirim/selesai)
// File dataset siap tidak disentuh: dihapus saat terbit atau dibatalkan.
#[Signature('prism:bersihkan-unggahan')]
#[Description('Hapus file sementara: unggahan dataset draft > 24 jam, file ekspor & file kerja Excel > 1 jam')]
class BersihkanUnggahan extends Command
{
    public function handle(): int
    {
        $unggahan = $this->bersihkanUnggahan(now()->subDay()->getTimestamp());
        $ekspor = $this->bersihkanEkspor(now()->subHour()->getTimestamp());
        $kerja = $this->bersihkanFileKerjaExcel(now()->subHour()->getTimestamp());

        Log::notice('prism:bersihkan-unggahan selesai', ['unggahan' => $unggahan, 'ekspor' => $ekspor, 'file_kerja_excel' => $kerja]);
        $this->info("{$unggahan} file unggahan, {$ekspor} file ekspor, {$kerja} file kerja Excel dihapus.");

        return self::SUCCESS;
    }

    private function bersihkanUnggahan(int $batas): int
    {
        $disk = Storage::disk('local');
        $pemilik = Dataset::whereNotNull('path_file_sementara')->pluck('status', 'path_file_sementara');

        $dihapus = 0;
        foreach ($disk->files('unggahan') as $path) {
            if ($disk->lastModified($path) > $batas) {
                continue;
            }

            if (! $pemilik->has($path)) {
                $disk->delete($path);
                $dihapus++;
            } elseif ($pemilik[$path] === 'draft' && $this->hapusUnggahanDraft($path)) {
                $dihapus++;
            }
        }

        return $dihapus;
    }

    // Dataset yang sedang diimpor (terkunci) dilewati dan dicoba lagi pada jadwal berikutnya
    private function hapusUnggahanDraft(string $path): bool
    {
        return DB::transaction(function () use ($path) {
            $dataset = Dataset::where('path_file_sementara', $path)->where('status', 'draft')
                ->lock('for update skip locked')->first();
            if ($dataset === null) {
                return false;
            }

            $dataset->path_file_sementara = null;
            $dataset->save();
            Storage::disk('local')->delete($path);

            return true;
        });
    }

    private function bersihkanEkspor(int $batas): int
    {
        $disk = Storage::disk('local');
        $lama = array_filter($disk->files('ekspor'), fn (string $path) => $disk->lastModified($path) <= $batas);
        $disk->delete($lama);

        return count($lama);
    }

    // Folder impor-{id}/ekspor-{id} dan file sementara Laravel Excel yang tertinggal
    private function bersihkanFileKerjaExcel(int $batas): int
    {
        $folder = config('excel.temporary_files.local_path');
        if (! File::isDirectory($folder)) {
            return 0;
        }

        $dihapus = 0;
        foreach ([...File::directories($folder), ...File::files($folder)] as $item) {
            $path = (string) $item;
            if (File::lastModified($path) > $batas) {
                continue;
            }
            File::isDirectory($path) ? File::deleteDirectory($path) : File::delete($path);
            $dihapus++;
        }

        return $dihapus;
    }
}
