<?php

namespace Database\Seeders;

use App\Models\PernyataanTemplate;
use Illuminate\Database\Seeder;

// Pernyataan kerahasiaan versi 1 (PRD Lampiran C; teks Indonesia dari mentor, apa adanya).
// Aman dijalankan berulang: hanya dibuat bila belum ada template sama sekali, sehingga
// versi yang dibuat Admin HR tidak pernah tertimpa.
//   php artisan db:seed --class=PernyataanTemplateSeeder
class PernyataanTemplateSeeder extends Seeder
{
    public const ISI_ID = 'Saya menyatakan bahwa data yang diunduh hanya akan digunakan sesuai keperluan yang telah disebutkan. '
        .'Saya berkomitmen menjaga kerahasiaan dan keamanan data, tidak menyalahgunakan atau menyebarluaskan data tanpa kewenangan '
        .'yang sah, serta mematuhi UU Nomor 27 Tahun 2022 tentang Pelindungan Data Pribadi (UU PDP) dan ketentuan yang berlaku '
        .'di PT PLN (Persero).';

    public const ISI_EN = 'I declare that the downloaded data will be used solely for the purpose I have stated. '
        .'I commit to maintaining the confidentiality and security of the data, to not misusing or disseminating the data '
        .'without lawful authority, and to complying with Law Number 27 of 2022 on Personal Data Protection (PDP Law) and '
        .'the regulations applicable at PT PLN (Persero).';

    public function run(): void
    {
        if (PernyataanTemplate::exists()) {
            $this->command?->info('Template pernyataan sudah ada, tidak ada yang diubah.');

            return;
        }

        PernyataanTemplate::create([
            'versi' => 1,
            'isi_id' => self::ISI_ID,
            'isi_en' => self::ISI_EN,
            'is_active' => true,
            'dibuat_oleh' => null,
        ]);

        $this->command?->info('Template pernyataan versi 1 dibuat.');
    }
}
