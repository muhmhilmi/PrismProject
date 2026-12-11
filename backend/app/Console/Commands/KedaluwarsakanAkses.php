<?php

namespace App\Console\Commands;

use App\Services\DistribusiService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

// FR-070: dijadwalkan tiap jam (routes/console.php). Hanya menyelaraskan kolom status
// dengan waktu; penegakan unduh tetap memeriksa berlaku_sampai (BR-052) walau scheduler mati.
#[Signature('prism:kedaluwarsakan-akses')]
#[Description('Tandai distribusi yang lewat masa berlaku sebagai kedaluwarsa dan pemberian sekali sebagai selesai')]
class KedaluwarsakanAkses extends Command
{
    public function handle(DistribusiService $service): int
    {
        $kedaluwarsa = $service->kedaluwarsakan();
        $selesai = $service->selesaikanPemberianSekali();

        Log::notice('prism:kedaluwarsakan-akses selesai', ['distribusi_kedaluwarsa' => $kedaluwarsa, 'pemberian_selesai' => $selesai]);
        $this->info("{$kedaluwarsa} distribusi kedaluwarsa, {$selesai} pemberian sekali selesai.");

        return self::SUCCESS;
    }
}
