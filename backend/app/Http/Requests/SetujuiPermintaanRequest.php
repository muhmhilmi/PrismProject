<?php

namespace App\Http\Requests;

use App\Services\FilterBaris;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Keputusan Admin HR atas permintaan (API-125). Spesifikasi akhir boleh berbeda dari usulan ML.
class SetujuiPermintaanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $jenis = $this->route('permintaan')->jenis;
        $butuhKolom = in_array($jenis, ['akses_baru', 'perubahan_cakupan'], true);

        return [
            'kolom_ids' => [Rule::requiredIf($butuhKolom), 'array', 'min:1'],
            'kolom_ids.*' => ['integer', 'distinct', Rule::exists('master_kolom', 'id')->where('is_active', true)],
            'samarkan_ids' => ['nullable', 'array'],
            'samarkan_ids.*' => ['integer', 'distinct', 'in_array:kolom_ids.*'],
            'filter_baris' => ['nullable', 'array'],
            'mode' => [Rule::requiredIf($jenis === 'akses_baru'), 'nullable', Rule::in(['sekali', 'recurring'])],
            'dataset_id' => ['nullable', 'uuid', Rule::exists('dataset', 'id')->where('status', 'terbit')],
            'catatan' => ['nullable', 'string', 'max:300'],
        ];
    }

    /** @return array<string, mixed> */
    public function keputusan(): array
    {
        return [...$this->validated(), 'filter_baris' => FilterBaris::validasi($this->input('filter_baris'))];
    }
}
