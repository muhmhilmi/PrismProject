<?php

namespace Database\Seeders;

use App\Services\KamusNormal;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

// Kamus istilah awal pencocok permintaan (FR-122, v4): singkatan & ejaan yang umum di PLN, serta
// istilah sehari-hari untuk kolom yang judulnya berbahasa Inggris/SAP. Aman dijalankan berulang
// (entri yang sudah ada dilewati; istilah untuk kolom yang tidak ada dilewati). Admin HR menambah
// sisanya lewat menu Kamus.
class KamusSinonimSeeder extends Seeder
{
    // Bentuk baku mengikuti nilai di data SAP (mis. "MANAJER SENIOR", "ASISTEN MANAJER");
    // jenjang "MANAJEMEN ATAS" tetap dikenali lewat kemiripan teks
    private const SINONIM = [
        'manager' => 'manajer',
        'mgr' => 'manajer',
        'asman' => 'asisten manajer',
        'spv' => 'supervisori',
        'supervisor' => 'supervisori',
        'staf' => 'pelaksana',
        'staff' => 'pelaksana',
    ];

    // Istilah PIC → kode kolom data pokok
    private const ISTILAH_KOLOM = [
        'tanggal lahir' => 'birth_date', 'tgl lahir' => 'birth_date', 'tempat lahir' => 'birthplace',
        'email' => 'e_mail', 'surel' => 'e_mail', 'email kantor' => 'e_mail',
        'nama' => 'nama_lengkap', 'nama pegawai' => 'nama_lengkap',
        'jabatan' => 'posisi', 'nama jabatan' => 'nama_panjang_posisi', 'atasan' => 'posisi_atasan',
        'unit kerja' => 'organizational_unit', 'unit' => 'organizational_unit', 'bidang' => 'organizational_unit',
        'jenjang jabatan' => 'jenjang_main_grp_text', 'grade' => 'peg',
        'ktp' => 'no_ktp', 'nik' => 'no_ktp', 'nomor ktp' => 'no_ktp',
        'pendidikan' => 'pendidikan_terakhir', 'umur' => 'thn_umur', 'usia' => 'thn_umur',
        'alamat' => 'nama_jalan_dan_nomor_rumah', 'telepon' => 'no_telepon', 'nomor hp' => 'no_telepon', 'no hp' => 'no_telepon',
        'gender' => 'jenis_kelamin', 'rekening' => 'no_rekening_bank_payroll', 'status nikah' => 'status_pernikahan',
        'tanggal bergabung' => 'tanggal_masuk', 'lokasi kerja' => 'personnel_area',
    ];

    public function run(): void
    {
        DB::table('kamus_sinonim')->insertOrIgnore(collect(self::SINONIM)
            ->map(fn ($ganti, $frasa) => [
                'frasa' => $frasa, 'frasa_normal' => KamusNormal::teks($frasa), 'ganti' => $ganti,
                'sumber' => 'awal', 'created_at' => now(), 'updated_at' => now(),
            ])->values()->all());

        $kolom = DB::table('master_kolom')->whereIn('kode', array_unique(self::ISTILAH_KOLOM))->pluck('id', 'kode');
        DB::table('kamus_sinonim')->insertOrIgnore(collect(self::ISTILAH_KOLOM)
            ->filter(fn ($kode) => isset($kolom[$kode]))
            ->map(fn ($kode, $frasa) => [
                'frasa' => $frasa, 'frasa_normal' => KamusNormal::teks($frasa), 'master_kolom_id' => $kolom[$kode],
                'sumber' => 'awal', 'created_at' => now(), 'updated_at' => now(),
            ])->values()->all());
    }
}
