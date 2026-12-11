<?php

namespace App\Rules;

use App\Models\Lembar;
use App\Models\MasterKolom;
use App\Models\MasterKolomAlias;
use App\Services\HeaderMatcher;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

// Nama kolom/alias harus unik setelah dinormalisasi (BR-021): " e-mail " bentrok
// dengan "E-mail". Rule unique bawaan Laravel membandingkan teks mentah, jadi tidak cukup.
// v3: unik per jenis data (lembar) — "NIP" boleh ada di Data Pegawai dan di Riwayat Diklat.
class NamaKolomUnik implements ValidationRule
{
    // $abaikanKolomId: nama/alias milik kolom ini boleh dipakai lagi (mis. saat ubah
    // nama kembali ke nama lama yang sudah menjadi aliasnya sendiri)
    // $lembarId: jenis data tempat nama ini dipakai; null = jenis data kolom $abaikanKolomId,
    // atau data pokok pegawai
    public function __construct(private ?int $abaikanKolomId = null, private ?int $lembarId = null) {}

    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $lembarId = $this->lembarId
            ?? ($this->abaikanKolomId ? MasterKolom::whereKey($this->abaikanKolomId)->value('lembar_id') : null)
            ?? Lembar::utamaId();

        $sudahDipakai = MasterKolomAlias::where('lembar_id', $lembarId)
            ->where('nama_normal', HeaderMatcher::normalisasi((string) $value))
            ->when($this->abaikanKolomId, fn ($query, $id) => $query->where('master_kolom_id', '!=', $id))
            ->exists();

        if ($sudahDipakai) {
            $fail('validation.unique')->translate();
        }
    }
}
