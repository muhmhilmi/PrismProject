<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;

// Pelanggaran aturan bisnis yang wajar terjadi (PRD bagian 23), mis. dataset
// periode yang sama sudah terbit. Dikirim ke frontend sebagai
// {"message": "...", "code": "KODE", ...extra} dan tidak ditulis ke log error.
// Contoh: throw new BusinessRuleException('PERIODE_SUDAH_TERBIT', extra: ['dataset_id' => $id]);
class BusinessRuleException extends Exception implements ShouldntReport
{
    public function __construct(
        public readonly string $kode,
        ?string $pesan = null,
        public readonly int $status = 409,
        public readonly array $extra = [],
    ) {
        // Tanpa pesan eksplisit, ambil dari lang/{locale}/pesan.php berdasarkan kode
        parent::__construct($pesan ?? __("pesan.{$kode}"));
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code' => $this->kode,
            ...$this->extra,
        ], $this->status);
    }
}
