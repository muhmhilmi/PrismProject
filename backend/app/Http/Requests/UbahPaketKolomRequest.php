<?php

namespace App\Http\Requests;

use App\Models\MasterKolom;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

// Ubah paket kolom satu akses divisi; daftar kolom diganti seluruhnya. Divisi dan jenis
// akses tidak bisa diubah: nonaktifkan lalu buat akses baru.
class UbahPaketKolomRequest extends FormRequest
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
        // Kolom yang sudah ada di paket boleh dipertahankan walau kemudian dinonaktifkan
        $kolomSaatIni = $this->route('pemberian')->paketKolom->kolom()->pluck('master_kolom.id')->all();

        return [
            'kolom_ids' => ['required', 'array', 'min:1'],
            'kolom_ids.*' => ['integer', 'distinct', Rule::exists('master_kolom', 'id')->where(
                fn ($query) => $query->where('is_active', true)->orWhereIn('id', $kolomSaatIni)
            )],
            'catatan' => ['nullable', 'string', 'max:500'],
            // v2 (FR-131): penyamaran & filter baris. filter_baris tidak dikirim = tidak berubah.
            'samarkan_ids' => ['nullable', 'array'],
            'samarkan_ids.*' => ['integer', 'distinct', 'in_array:kolom_ids.*'],
            'filter_baris' => ['nullable', 'array'],
        ];
    }

    // BR-031: paket harus memuat minimal satu kolom aktif
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                if (! MasterKolom::whereIn('id', $this->input('kolom_ids'))->where('is_active', true)->exists()) {
                    $validator->errors()->add('kolom_ids', __('pesan.PAKET_KOLOM_TANPA_KOLOM_AKTIF'));
                }
            },
        ];
    }
}
