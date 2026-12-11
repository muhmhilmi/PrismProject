<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Dataset;
use App\Models\Distribusi;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * FR-113: pemusnahan isi baris dataset lama sesuai PRISM_RETENSI_BULAN (0 = nonaktif).
 * Metadata dataset, audit log, dan bukti unduhan TIDAK dihapus — hanya baris pegawai.
 * Dataset yang masih punya distribusi berlaku dilewati. Notifikasi yang sudah dibaca dan
 * lebih tua dari PRISM_RETENSI_NOTIFIKASI_HARI juga dibersihkan.
 */
#[Signature('prism:retensi-data {--dry-run : hanya tampilkan yang akan dimusnahkan}')]
#[Description('Musnahkan isi baris dataset yang melewati masa retensi')]
class RetensiData extends Command
{
    public function handle(): int
    {
        $bulan = config('prism.retensi_bulan');
        $notifikasi = DB::table('notifikasi')->whereNotNull('dibaca_pada')
            ->where('created_at', '<', now()->subDays(config('prism.retensi_notifikasi_hari')));
        if (! $this->option('dry-run')) {
            $this->info($notifikasi->delete().' notifikasi lama dihapus.');
        }

        if ($bulan <= 0) {
            $this->info('Retensi dataset nonaktif (PRISM_RETENSI_BULAN=0).');

            return self::SUCCESS;
        }

        $batas = now()->startOfMonth()->subMonths($bulan);
        $dataset = Dataset::whereIn('status', ['terbit', 'ditarik'])
            ->whereNull('data_dimusnahkan_pada')
            ->where('periode', '<', $batas)
            ->whereDoesntHave('distribusi', fn ($q) => $q->aktifEfektif())
            ->get();

        foreach ($dataset as $d) {
            if ($this->option('dry-run')) {
                $this->line("akan dimusnahkan: {$d->judul} ({$d->periode->format('Y-m')})");

                continue;
            }

            DB::transaction(function () use ($d, $bulan) {
                // Distribusi yang lewat waktu tetapi masih berstatus aktif ditutup lebih dulu
                Distribusi::where('dataset_id', $d->id)->where('status', 'aktif')
                    ->update(['status' => 'kedaluwarsa', 'status_berubah_pada' => now(), 'updated_at' => now()]);
                $dihapus = DB::table('dataset_baris')->where('dataset_id', $d->id)->delete();
                $d->forceFill(['data_dimusnahkan_pada' => now()])->save();
                AuditLog::recordSystem('data_dataset_dimusnahkan', $d, ['periode' => $d->periode->format('Y-m'), 'baris_dihapus' => $dihapus, 'retensi_bulan' => $bulan]);
            });
            $this->info("Dimusnahkan: {$d->judul}");
        }

        return self::SUCCESS;
    }
}
