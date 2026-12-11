<?php

namespace Database\Seeders;

use App\Models\MasterKolom;
use App\Models\MasterKolomAlias;
use App\Services\HeaderMatcher;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// Mengisi Master Kolom dengan 132 kolom awal (FR-022, Lampiran B).
// Aman dijalankan berulang: kolom yang sudah ada TIDAK diubah, sehingga perubahan
// Admin HR (nama, klasifikasi, tipe, urutan, status, alias) tetap terjaga.
// Jalankan sendiri: php artisan db:seed --class=MasterKolomSeeder
class MasterKolomSeeder extends Seeder
{
    // Kolom yang maknanya belum dikonfirmasi; diklasifikasikan konservatif (OQ-06)
    private const BELUM_DIKONFIRMASI = [
        'TD', 'Res.', 'ZZSKRELATED', 'no_it0007', 'Kode ADT', 'Text ADT',
        'Tgl Mulai ADT', 'Tgl Selesai ADT', 'tx_no', 'tdk_dihit',
    ];

    public function run(): void
    {
        $dibuat = 0;
        $dilewati = 0;

        DB::transaction(function () use (&$dibuat, &$dilewati) {
            // Sudah ada = kode sama, atau namanya sudah dikenali sebagai kolom/alias lain.
            // Dimuat sekali di awal, lalu semua kolom baru disisipkan sekaligus.
            $kodeAda = MasterKolom::pluck('kode')->flip()->all();
            $namaAda = MasterKolomAlias::pluck('nama_normal')->flip()->all();
            $sekarang = now();
            $kolomBaru = [];
            $aliasBaru = [];

            // Bukan di folder "data/": folder dengan nama itu di-.gitignore (aturan data pegawai)
            foreach (require __DIR__.'/daftar/kolom_awal.php' as $indeks => [$nama, $klasifikasi, $tipeData, $kategori]) {
                $kode = Str::slug($nama, '_');
                $namaNormal = HeaderMatcher::normalisasi($nama);

                if (isset($kodeAda[$kode]) || isset($namaAda[$namaNormal])) {
                    $dilewati++;

                    continue;
                }
                $kodeAda[$kode] = true;
                $namaAda[$namaNormal] = true;

                $kolomBaru[] = [
                    'kode' => $kode,
                    'nama' => $nama,
                    'klasifikasi' => $klasifikasi,
                    'tipe_data' => $tipeData,
                    'kategori' => $kategori,
                    'urutan' => $indeks + 1,
                    'is_kunci' => $kode === 'nip', // kolom kunci pegawai (BR-037)
                    'is_active' => true,
                    'klasifikasi_ditinjau' => true,
                    // FR-130: kolom kategori "umum" organisasi/jenjang dapat dipakai sebagai syarat baris
                    'dapat_difilter' => $klasifikasi === 'umum' && in_array($kategori, ['jenjang_posisi', 'identitas_organisasi', 'struktur_organisasi'], true),
                    'keterangan' => in_array($nama, self::BELUM_DIKONFIRMASI, true)
                        ? 'Makna kolom belum dikonfirmasi; sementara diklasifikasikan sensitif/konservatif (OQ-06).'
                        : null,
                    'created_at' => $sekarang,
                    'updated_at' => $sekarang,
                ];
                // nama_normal diisi langsung (insert massal tidak memicu model event)
                $aliasBaru[$kode] = ['nama' => $nama, 'nama_normal' => $namaNormal, 'sumber' => 'seed', 'created_at' => $sekarang];
            }

            if ($kolomBaru !== []) {
                DB::table('master_kolom')->insert($kolomBaru);
                $idPerKode = MasterKolom::whereIn('kode', array_keys($aliasBaru))->pluck('id', 'kode');
                DB::table('master_kolom_alias')->insert(array_map(
                    fn (string $kode, array $alias) => ['master_kolom_id' => $idPerKode[$kode], ...$alias],
                    array_keys($aliasBaru),
                    $aliasBaru,
                ));
                // v3: NIP adalah kunci pegawai jenis data pokok (lembar utama)
                if (isset($idPerKode['nip'])) {
                    DB::table('lembar')->where('is_utama', true)->whereNull('kolom_kunci_id')->update(['kolom_kunci_id' => $idPerKode['nip']]);
                }
            }

            $dibuat = count($kolomBaru);
        });

        $this->command?->info("Master Kolom: {$dibuat} kolom dibuat, {$dilewati} sudah ada (tidak diubah).");
    }
}
