<?php

namespace App\Console\Commands;

use App\Models\Distribusi;
use App\Models\Notifikasi;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

// FR-141: ingatkan PIC bila distribusi berakhir dalam N jam dan divisinya belum pernah mengunduh.
// Satu kali per distribusi per user (kunci unik), aman dijalankan berulang.
#[Signature('prism:pengingat-akses')]
#[Description('Kirim notifikasi in-app untuk akses yang segera berakhir')]
class PengingatAkses extends Command
{
    public function handle(): int
    {
        $terkirim = 0;
        Distribusi::with('dataset:id,judul,periode')
            ->aktifEfektif()
            ->where('berlaku_sampai', '<=', now()->addHours(config('prism.pengingat_berakhir_jam')))
            ->whereDoesntHave('unduhan')
            ->each(function (Distribusi $d) use (&$terkirim) {
                $terkirim += Notifikasi::kirim(Notifikasi::picDivisi($d->divisi_id), 'akses_segera_berakhir', [
                    'judul' => $d->dataset->judul,
                    'berlaku_sampai' => $d->berlaku_sampai->toIso8601String(),
                ], '/data-saya', "berakhir:{$d->id}");
            });

        $this->info("{$terkirim} pengingat dikirim.");

        return self::SUCCESS;
    }
}
