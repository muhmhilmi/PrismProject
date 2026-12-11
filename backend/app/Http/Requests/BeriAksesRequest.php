<?php

namespace App\Http\Requests;

use App\Services\FilterBaris;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Beri akses ke banyak divisi sekaligus (API-051, FR-050). Konflik dengan akses yang
// sudah ada (409 AKSES_SUDAH_ADA) diperiksa DistribusiService di dalam transaksi.
class BeriAksesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $catatan = trim((string) $this->input('catatan'));
        $this->merge(['catatan' => $catatan === '' ? null : $catatan]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Setiap divisi mendapat salinan daftar kolom ini sebagai paket pribadinya
            'kolom_ids' => ['required', 'array', 'min:1'],
            // BR-044: hanya kolom & divisi aktif
            'kolom_ids.*' => ['integer', 'distinct', Rule::exists('master_kolom', 'id')->where('is_active', true)],
            'divisi_ids' => ['required', 'array', 'min:1', 'max:200'],
            'divisi_ids.*' => ['uuid', 'distinct', Rule::exists('divisi', 'id')->where('is_active', true)],
            'mode' => ['required', 'in:recurring,sekali'],
            // BR-041: sekali hanya untuk dataset yang sudah terbit
            'dataset_id' => ['required_if:mode,sekali', 'prohibited_if:mode,recurring', 'nullable', 'uuid',
                Rule::exists('dataset', 'id')->where('status', 'terbit')],
            'catatan' => ['nullable', 'string', 'max:500'],
            // v2 (FR-131): kolom tersamar ⊆ kolom paket; syarat baris divalidasi FilterBaris
            'samarkan_ids' => ['nullable', 'array'],
            'samarkan_ids.*' => ['integer', 'distinct', 'in_array:kolom_ids.*'],
            'filter_baris' => ['nullable', 'array'],
        ];
    }

    /** @return array<string, mixed> data tervalidasi dengan filter_baris yang sudah dinormalisasi */
    public function dataAkses(): array
    {
        return [...$this->validated(), 'filter_baris' => FilterBaris::validasi($this->input('filter_baris'))];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'divisi_ids.*.exists' => __('pesan.DIVISI_TIDAK_AKTIF'),
            'dataset_id.exists' => __('pesan.DATASET_BELUM_TERBIT'),
        ];
    }
}
