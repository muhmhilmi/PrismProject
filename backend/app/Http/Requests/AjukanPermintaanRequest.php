<?php

namespace App\Http\Requests;

use App\Models\PermintaanData;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Permintaan PIC ke Admin HR (API-120, FR-120). Field yang wajib bergantung jenis:
// akses_baru → kebutuhan + (kriteria dan/atau data yang dibutuhkan), perpanjangan → distribusi_id,
// perubahan_cakupan / pencabutan → pemberian_akses_id. Tujuan selalu wajib (BR-120).
class AjukanPermintaanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'tujuan' => preg_replace('/\s+/u', ' ', trim((string) $this->input('tujuan'))),
            'kebutuhan' => trim((string) $this->input('kebutuhan')) ?: null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $jenis = $this->input('jenis');

        return [
            'jenis' => ['required', Rule::in(PermintaanData::JENIS)],
            'kebutuhan' => [Rule::requiredIf($jenis === 'akses_baru'), 'nullable', 'string', 'max:500'],
            'kriteria' => ['nullable', 'array', 'max:20'],
            'kriteria.*' => ['string', 'max:200'],
            // v4: PIC menulis data yang dibutuhkan dengan kata-kata sendiri. Kode kolom tidak diterima
            // dari PIC agar daftar kolom tidak bisa ditebak lewat pesan validasi.
            'data_diminta' => ['nullable', 'array', 'max:50'],
            'data_diminta.*' => ['string', 'max:200'],
            'mode' => ['nullable', Rule::in(['sekali', 'recurring'])],
            'dataset_id' => ['nullable', 'uuid', Rule::exists('dataset', 'id')->where('status', 'terbit')],
            'distribusi_id' => [Rule::requiredIf($jenis === 'perpanjangan'), 'nullable', 'uuid', Rule::exists('distribusi', 'id')],
            'pemberian_akses_id' => [Rule::requiredIf(in_array($jenis, ['perubahan_cakupan', 'pencabutan'], true)), 'nullable', 'uuid', Rule::exists('pemberian_akses', 'id')],
            'tujuan' => ['required', 'string', 'min:20', 'max:2000', $this->bermakna(...)],
        ];
    }

    // Sama dengan aturan tujuan unduhan: minimal 3 kata berhuruf, bukan isian asal
    private function bermakna(string $attribute, mixed $value, Closure $fail): void
    {
        $kata = array_filter(preg_split('/\s+/u', (string) $value, -1, PREG_SPLIT_NO_EMPTY), fn ($k) => preg_match('/\p{L}/u', $k));
        if (count(array_unique(array_map('mb_strtolower', $kata))) < 3) {
            $fail(__('pesan.TUJUAN_TIDAK_JELAS'));
        }
    }

    /**
     * @return array<int, Closure>
     */
    public function after(): array
    {
        return [function ($validator) {
            $isi = fn (string $kunci) => array_filter(array_map(fn ($t) => is_string($t) ? trim($t) : '', (array) $this->input($kunci)), 'strlen');
            if ($this->input('jenis') === 'akses_baru' && $isi('kriteria') === [] && $isi('data_diminta') === []) {
                $validator->errors()->add('data_diminta', __('pesan.PERMINTAAN_KOSONG'));
            }
        }];
    }
}
