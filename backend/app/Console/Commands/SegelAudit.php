<?php

namespace App\Console\Commands;

use App\Services\RantaiAudit;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

// FR-160: jaring pengaman penyegelan (normalnya baris disegel segera setelah commit)
#[Signature('prism:segel-audit')]
#[Description('Segel baris audit log yang belum masuk rantai hash')]
class SegelAudit extends Command
{
    public function handle(): int
    {
        $this->info(RantaiAudit::segel().' baris disegel.');

        return self::SUCCESS;
    }
}
