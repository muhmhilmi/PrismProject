<?php

namespace App\Console\Commands;

use App\Services\RantaiAudit;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

// FR-160: verifikasi rantai hash audit. Exit code 1 bila rantai rusak. Hash terakhir dicatat ke
// log aplikasi (notice) sebagai "jangkar" — simpan di luar server untuk mendeteksi pemotongan ekor.
#[Signature('prism:verifikasi-audit')]
#[Description('Periksa keutuhan rantai hash audit log')]
class VerifikasiAudit extends Command
{
    public function handle(): int
    {
        RantaiAudit::segel();
        $hasil = RantaiAudit::verifikasi();

        $this->info("Baris disegel: {$hasil['baris_disegel']}; belum disegel: {$hasil['belum_disegel']}");
        $this->info('Hash terakhir: '.($hasil['hash_terakhir'] ?? '-'));
        Log::notice('prism:verifikasi-audit', ['disegel' => $hasil['baris_disegel'], 'rusak' => count($hasil['rusak']), 'hash_terakhir' => $hasil['hash_terakhir']]);

        if ($hasil['rusak'] !== []) {
            $this->table(['urutan', 'id', 'alasan'], $hasil['rusak']);
            $this->error('RANTAI AUDIT RUSAK');

            return self::FAILURE;
        }
        $this->info('Rantai utuh.');

        return self::SUCCESS;
    }
}
