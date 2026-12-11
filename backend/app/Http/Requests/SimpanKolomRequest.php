<?php

namespace App\Http\Requests;

use App\Models\MasterKolom;
use App\Rules\NamaKolomUnik;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Tambah & ubah Master Kolom (API-021, API-022). Kode kolom dibuat otomatis dan
// tidak pernah bisa diubah lewat request (BR-020), jadi tidak divalidasi di sini.
class SimpanKolomRequest extends FormRequest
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
        // Saat ubah, nama/alias milik kolom itu sendiri tidak dianggap bentrok
        $kolomId = $this->route('kolom')?->id;
        // v3: kolom baru masuk ke jenis data tertentu (kosong = data pokok pegawai); jenis data kolom
        // yang sudah ada tidak bisa dipindah
        $lembarId = $kolomId === null ? $this->integer('lembar_id') ?: null : null;

        return [
            'lembar_id' => ['nullable', 'integer', Rule::exists('lembar', 'id')->where('is_active', true)],
            'nama' => ['required', 'string', 'max:255', new NamaKolomUnik($kolomId, $lembarId)],
            // Kosong saat tambah → default (sensitif, teks, urutan terakhir); saat ubah → tidak berubah
            'klasifikasi' => ['nullable', 'in:umum,pribadi,sensitif'],
            'tipe_data' => ['nullable', 'in:teks,tanggal,angka'],
            'kategori' => ['nullable', Rule::in(MasterKolom::KATEGORI)],
            'urutan' => ['nullable', 'integer', 'min:1'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
            // FR-130: nilai kolom boleh dipakai sebagai syarat baris & ringkasan
            'dapat_difilter' => ['nullable', 'boolean'],
        ];
    }
}
