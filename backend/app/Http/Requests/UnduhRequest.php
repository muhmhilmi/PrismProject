<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

// Pernyataan & tujuan penggunaan untuk satu unduhan (API-062, BR-053). Setiap unduhan,
// termasuk unduh ulang, wajib mengisi ulang keduanya.
class UnduhRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // Spasi berlebih dirapikan agar batas 20–500 karakter dihitung dari isi sebenarnya
        $tujuan = preg_replace('/\s+/u', ' ', trim((string) $this->input('tujuan_penggunaan')));
        $this->merge(['tujuan_penggunaan' => $tujuan]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'pernyataan_template_id' => ['required', 'uuid'],
            'setuju' => ['required', 'accepted'],
            'tujuan_penggunaan' => ['required', 'string', 'min:20', 'max:500', $this->tujuanBermakna(...)],
            'bahasa' => ['required', 'in:id,en'],
            // v2 (FR-151): persempit kolom/baris. (Enkripsi password FR-154 dihapus di v4.)
            // Kewenangan kolom & filter diperiksa ulang di controller terhadap paket saat ini (BR-152).
            'kolom' => ['nullable', 'array', 'min:1'],
            'kolom.*' => ['string', 'distinct'],
            'filter' => ['nullable', 'array'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['setuju.accepted' => __('pesan.PERNYATAAN_WAJIB_DISETUJUI')];
    }

    // Minimal 3 kata (mengandung huruf), bukan isian asal seperti "aaaaaaaaaaaaaaaaaaaa"
    private function tujuanBermakna(string $attribute, mixed $value, Closure $fail): void
    {
        $kata = preg_split('/\s+/u', (string) $value, -1, PREG_SPLIT_NO_EMPTY);
        $kataBerhuruf = array_filter($kata, fn (string $k) => preg_match('/\p{L}/u', $k));
        $hurufBerbeda = count(array_unique(mb_str_split(mb_strtolower(preg_replace('/\s+/u', '', (string) $value)))));

        if (count(array_unique(array_map('mb_strtolower', $kataBerhuruf))) < 3 || $hurufBerbeda < 4) {
            $fail(__('pesan.TUJUAN_TIDAK_JELAS'));
        }
    }
}
