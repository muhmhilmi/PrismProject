<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// Alasan wajib untuk aksi yang mencabut hak unduh: cabut pemberian akses (BR-047)
// dan tarik dataset (FR-046). Disimpan dan tercatat di audit.
class AlasanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['alasan' => trim((string) $this->input('alasan'))]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['alasan' => ['required', 'string', 'min:10', 'max:500']];
    }
}
