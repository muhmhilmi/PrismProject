<?php

namespace App\Jobs;

use App\Exceptions\BusinessRuleException;
use App\Models\Dataset;
use App\Models\User;
use App\Services\ImporDatasetService;
use App\Services\ProgresImpor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Impor dataset di latar belakang (v3) untuk file besar berisi banyak sheet: request unggah tidak
 * perlu menunggu puluhan detik, dan Admin HR melihat progres per sheet. Hasil & galatnya sama
 * persis dengan impor langsung (ImporDatasetService), termasuk jejak audit atas nama Admin HR
 * yang memulainya.
 */
class ImporDatasetJob implements ShouldQueue
{
    use Queueable;

    // Impor tidak diulang otomatis: Admin HR memutuskan sendiri setelah membaca galatnya
    public int $tries = 1;

    public int $timeout;

    public function __construct(
        public string $datasetId,
        public array $keputusan,
        public array $keputusanLembar,
        public int $userId,
        public ?string $ip,
    ) {
        $this->timeout = (int) config('prism.impor_batas_detik');
    }

    public function handle(ImporDatasetService $service, ProgresImpor $progres): void
    {
        $dataset = Dataset::find($this->datasetId);
        // Dibatalkan selagi antre
        if ($dataset === null || $dataset->status !== 'draft' || $dataset->impor_status === null) {
            $progres->hapus($this->datasetId);

            return;
        }

        $this->atasNamaPemulai();
        Dataset::whereKey($this->datasetId)->update(['impor_status' => 'berjalan', 'impor_galat' => null]);
        $progres->catat($this->datasetId, ['baris' => 0]);

        try {
            $service->impor($dataset, $this->keputusan, $this->keputusanLembar,
                fn (array $p) => $progres->catat($this->datasetId, $p));
        } catch (BusinessRuleException $e) {
            // Galat aturan bisnis (mis. NIP kosong di header, data di kolom tanpa header) ditampilkan
            // apa adanya di halaman dataset; job dianggap selesai, bukan gagal
            $this->catatGagal(['message' => $e->getMessage(), 'code' => $e->kode, ...$e->extra]);
        } finally {
            $progres->hapus($this->datasetId);
        }
    }

    // Galat tak terduga, kehabisan waktu, atau worker mati di tengah impor
    public function failed(?Throwable $e): void
    {
        $this->catatGagal(['message' => __('pesan.IMPOR_GAGAL', ['baris' => '-']), 'code' => 'IMPOR_GAGAL']);
        app(ProgresImpor::class)->hapus($this->datasetId);
    }

    private function catatGagal(array $galat): void
    {
        Dataset::whereKey($this->datasetId)->where('status', 'draft')
            ->update(['impor_status' => 'gagal', 'impor_galat' => json_encode($galat, JSON_UNESCAPED_UNICODE)]);
    }

    // AuditLog::record mencatat user & IP dari request; di worker keduanya diisi dari pemulai impor
    private function atasNamaPemulai(): void
    {
        $user = User::find($this->userId);
        $request = request();
        $request->setUserResolver(fn () => $user);
        if ($this->ip !== null) {
            $request->server->set('REMOTE_ADDR', $this->ip);
        }
    }
}
