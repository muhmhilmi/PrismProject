<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// Unggah file dataset (API-040, BR-035). Isi file (header, jumlah baris/kolom)
// diperiksa setelah file tersimpan, oleh PembacaExcel & HeaderMatcher.
class UnggahDatasetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['judul' => trim((string) $this->input('judul'))]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'judul' => ['required', 'string', 'max:150'],
            'periode' => ['required', 'date_format:Y-m'],
            // Ekstensi nama file dan jenis isi file keduanya harus xlsx: .xls, .csv,
            // .xlsm (bermakro), dan file lain yang diganti namanya ditolak
            'file' => ['required', 'file', 'extensions:xlsx', 'mimes:xlsx', 'max:'.config('prism.maks_ukuran_unggah_kb')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'periode.date_format' => __('pesan.PERIODE_FORMAT'),
            'file.uploaded' => $this->pesanGagalUnggah(),
            'file.extensions' => __('pesan.FILE_BUKAN_XLSX'),
            'file.mimes' => __('pesan.FILE_BUKAN_XLSX'),
            'file.max' => __('pesan.FILE_TERLALU_BESAR', ['maks' => intdiv(config('prism.maks_ukuran_unggah_kb'), 1024)]),
        ];
    }

    // File tidak sampai ke aplikasi karena PHP menolaknya (batas ukuran, folder temp penuh,
    // koneksi putus). Sebutkan penyebabnya agar Admin tahu harus memperbaiki apa.
    private function pesanGagalUnggah(): string
    {
        return match ($this->file('file')?->getError()) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => __('pesan.UNGGAH_MELEBIHI_BATAS_SERVER', [
                'batas' => ini_get('upload_max_filesize'),
                // Batas aplikasi + ruang untuk overhead multipart
                'saran' => (intdiv(config('prism.maks_ukuran_unggah_kb'), 1024) + 10).'M',
            ]),
            UPLOAD_ERR_PARTIAL => __('pesan.UNGGAH_TERPUTUS'),
            UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE, UPLOAD_ERR_EXTENSION => __('pesan.UNGGAH_TEMP_GAGAL'),
            default => __('pesan.UNGGAH_GAGAL'),
        };
    }
}
