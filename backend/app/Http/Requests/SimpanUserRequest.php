<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

// Tambah akun pengguna (FR-010, API-011). Otorisasi peran sudah dicek middleware route.
class SimpanUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    // Email disimpan huruf kecil agar unik tanpa membedakan kapital (BR-010)
    protected function prepareForValidation(): void
    {
        $this->merge(['email' => mb_strtolower(trim((string) $this->input('email')))]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            ...self::aturanPeranDanDivisi(),
            // BR-014: aturan di AppServiceProvider (min 12, huruf & angka)
            'password' => ['required', 'confirmed', Password::defaults()],
        ];
    }

    // BR-011: PIC wajib punya divisi aktif; Admin HR & Pimpinan tidak terikat divisi.
    // Dipakai juga oleh UbahUserRequest.
    public static function aturanPeranDanDivisi(): array
    {
        return [
            'role' => ['required', Rule::in(['admin_hr', 'pic_divisi', 'pimpinan'])],
            'divisi_id' => [
                'nullable',
                'required_if:role,pic_divisi',
                'prohibited_unless:role,pic_divisi',
                Rule::exists('divisi', 'id')->where('is_active', true),
            ],
        ];
    }
}
