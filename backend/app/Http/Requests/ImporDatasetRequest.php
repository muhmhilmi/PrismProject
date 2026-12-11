<?php

namespace App\Http\Requests;

use App\Models\Dataset;
use App\Models\DatasetLembar;
use App\Models\LembarAlias;
use App\Models\MasterKolom;
use App\Models\MasterKolomAlias;
use App\Services\HeaderMatcher;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Keputusan sebelum impor (API-043, FR-041; v3 banyak sheet):
 *  - keputusan_lembar: untuk sheet yang jenis datanya belum dikenal (posisi = urutan sheet)
 *  - keputusan: untuk header berstatus "baru" di sheet yang dikenal (lembar = posisi sheet; tanpa
 *    lembar = sheet data pokok, kompatibel dengan v2)
 * Kelengkapan keputusan (BR-038) diperiksa service di dalam lock, bukan di sini.
 */
class ImporDatasetRequest extends FormRequest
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
        return [
            'keputusan' => ['present', 'array'],
            'keputusan.*.lembar' => ['nullable', 'integer'],
            'keputusan.*.posisi' => ['required', 'integer'],
            'keputusan.*.aksi' => ['required', 'in:kolom_baru,alias,abaikan'],
            // kolom_baru: nama kosong = memakai teks header
            'keputusan.*.nama' => ['exclude_unless:keputusan.*.aksi,kolom_baru', 'nullable', 'string', 'max:255'],
            'keputusan.*.klasifikasi' => ['exclude_unless:keputusan.*.aksi,kolom_baru', 'nullable', 'in:umum,pribadi,sensitif'],
            'keputusan.*.kategori' => ['exclude_unless:keputusan.*.aksi,kolom_baru', 'nullable', Rule::in(MasterKolom::KATEGORI)],
            'keputusan.*.tipe_data' => ['exclude_unless:keputusan.*.aksi,kolom_baru', 'nullable', 'in:teks,tanggal,angka'],
            // alias: hanya ke kolom aktif (BR-024)
            'keputusan.*.master_kolom_id' => ['exclude_unless:keputusan.*.aksi,alias', 'required', 'integer',
                Rule::exists('master_kolom', 'id')->where('is_active', true)],

            'keputusan_lembar' => ['sometimes', 'array'],
            'keputusan_lembar.*.posisi' => ['required', 'integer', 'distinct'],
            'keputusan_lembar.*.aksi' => ['required', 'in:lembar_baru,alias,abaikan'],
            'keputusan_lembar.*.nama' => ['exclude_unless:keputusan_lembar.*.aksi,lembar_baru', 'nullable', 'string', 'max:150'],
            'keputusan_lembar.*.lembar_id' => ['exclude_unless:keputusan_lembar.*.aksi,alias', 'required', 'integer',
                Rule::exists('lembar', 'id')->where('is_active', true)],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                /** @var Dataset $dataset */
                $dataset = $this->route('dataset');
                // Status yang tidak sesuai dijawab service dengan 409, bukan galat isian
                if ($validator->errors()->isNotEmpty() || $dataset->status !== 'draft') {
                    return;
                }

                $sheet = $dataset->lembar()->with('kolom:id,dataset_lembar_id,posisi,header_asli,status_pemetaan,master_kolom_id')->get()->keyBy('posisi');
                $this->periksaKeputusanLembar($validator, $sheet);
                $this->periksaKeputusanKolom($validator, $sheet);
            },
        ];
    }

    private function periksaKeputusanLembar(Validator $validator, $sheet): void
    {
        $lembarTerpakai = $sheet->pluck('lembar_id')->filter()->all();
        $namaBaru = [];

        foreach ($this->input('keputusan_lembar', []) as $i => $pilihan) {
            /** @var ?DatasetLembar $s */
            $s = $sheet->get($pilihan['posisi']);
            if ($s === null || $s->status_pemetaan !== 'baru') {
                $validator->errors()->add("keputusan_lembar.{$i}.posisi", __('pesan.KEPUTUSAN_BUKAN_SHEET_BARU', ['posisi' => $pilihan['posisi']]));

                continue;
            }

            if ($pilihan['aksi'] === 'alias') {
                // Satu jenis data hanya boleh muncul sekali di satu file
                if (in_array((int) $pilihan['lembar_id'], $lembarTerpakai, true)) {
                    $validator->errors()->add("keputusan_lembar.{$i}.lembar_id", __('pesan.LEMBAR_SUDAH_ADA_DI_FILE', ['sheet' => $s->nama_sheet]));
                }
                $lembarTerpakai[] = (int) $pilihan['lembar_id'];
            }

            if ($pilihan['aksi'] === 'lembar_baru') {
                $nama = trim($pilihan['nama'] ?? '') ?: trim($s->nama_sheet);
                $normal = HeaderMatcher::normalisasi($nama);
                if (in_array($normal, $namaBaru, true) || LembarAlias::where('nama_normal', $normal)->exists()) {
                    $validator->errors()->add("keputusan_lembar.{$i}.nama", __('pesan.NAMA_LEMBAR_DIPAKAI', ['nama' => $nama]));
                }
                $namaBaru[] = $normal;
            }
        }
    }

    private function periksaKeputusanKolom(Validator $validator, $sheet): void
    {
        $utama = $sheet->first(fn (DatasetLembar $s) => $s->status_pemetaan === 'dikenal' && $s->lembar?->is_utama);
        $kolomTerpakai = [];
        $namaBaru = [];
        $sudah = [];

        foreach ($this->input('keputusan') as $i => $pilihan) {
            $posisiSheet = $pilihan['lembar'] ?? $utama?->posisi;
            /** @var ?DatasetLembar $s */
            $s = $posisiSheet === null ? null : $sheet->get($posisiSheet);
            $header = $s?->kolom->where('status_pemetaan', 'baru')->firstWhere('posisi', $pilihan['posisi']);
            if ($header === null || $s->status_pemetaan !== 'dikenal' || isset($sudah[$posisiSheet][$pilihan['posisi']])) {
                $validator->errors()->add("keputusan.{$i}.posisi", __('pesan.KEPUTUSAN_BUKAN_HEADER_BARU', ['posisi' => $pilihan['posisi']]));

                continue;
            }
            $sudah[$posisiSheet][$pilihan['posisi']] = true;
            // Kolom yang sudah dikenali dari header lain di sheet ini
            $kolomTerpakai[$posisiSheet] ??= $s->kolom->pluck('master_kolom_id')->filter()->all();

            if ($pilihan['aksi'] === 'alias') {
                $kolom = MasterKolom::find($pilihan['master_kolom_id']);
                // v3: alias hanya ke kolom di jenis data sheet ini
                if ($kolom->lembar_id !== $s->lembar_id) {
                    $validator->errors()->add("keputusan.{$i}.master_kolom_id", __('pesan.ALIAS_BEDA_LEMBAR', ['header' => $header->header_asli]));
                } elseif (in_array($kolom->id, $kolomTerpakai[$posisiSheet], true)) {
                    // AC-041-3: kolom yang sudah ada di sheet, atau dipilih dua kali
                    $validator->errors()->add("keputusan.{$i}.master_kolom_id", __('pesan.ALIAS_KOLOM_SUDAH_ADA_DI_FILE', ['header' => $header->header_asli]));
                }
                $kolomTerpakai[$posisiSheet][] = $kolom->id;
            }

            if ($pilihan['aksi'] === 'kolom_baru') {
                $nama = trim($pilihan['nama'] ?? '') ?: trim($header->header_asli);
                $normal = HeaderMatcher::normalisasi($nama);
                // Dua kolom baru di satu jenis data tidak boleh bernama sama; nama juga harus belum dipakai
                $sudahDipakai = MasterKolomAlias::where('lembar_id', $s->lembar_id)->where('nama_normal', $normal)->exists();
                if (in_array($normal, $namaBaru[$posisiSheet] ?? [], true) || $sudahDipakai) {
                    $validator->errors()->add("keputusan.{$i}.nama", __('pesan.NAMA_KOLOM_BARU_DIPAKAI', ['nama' => $nama]));
                }
                $namaBaru[$posisiSheet][] = $normal;
            }
        }
    }
}
