<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Database\Seeders\DivisiSeeder;
use DateTimeInterface;
use Faker\Factory;
use Faker\Generator;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

// File Excel berisi data pegawai FIKTIF untuk pengembangan, test, dan desainer
// (NFR-PR06). Tidak pernah membaca data pegawai asli. Dipakai prism:dummy-excel
// dan fixture test (tests/Support/ExcelFixture.php).
class DummyExcel
{
    // Struktur organisasi FIKTIF bergaya PLN Pusat: divisi diambil dari daftar 89 divisi (DivisiSeeder),
    // direktorat dipetakan dari kata kunci nama divisi. Bukan struktur resmi.
    private const DIREKTORAT = [
        'HUMAN CAPITAL|TALENTA|HCM|SDM' => 'DIREKTORAT MANAJEMEN SUMBER DAYA MANUSIA',
        'KEUANGAN|AKUNTANSI|ANGGARAN|PERBENDAHARAAN|PORTOFOLIO' => 'DIREKTORAT KEUANGAN',
        'RISIKO|KEPATUHAN|AUDIT' => 'DIREKTORAT MANAJEMEN RISIKO',
        'PENGADAAN|RANTAI PASOK|KONTRAK|LOGISTIK' => 'DIREKTORAT MANAJEMEN PENGADAAN',
        'DISTRIBUSI|PELANGGAN|NIAGA|PEMASARAN|PENJUALAN|LISTRIK DESA' => 'DIREKTORAT DISTRIBUSI DAN NIAGA',
        'TRANSMISI|SISTEM KETENAGALISTRIKAN|GARDU' => 'DIREKTORAT TRANSMISI DAN PERENCANAAN SISTEM',
        'PEMBANGKIT|PANAS BUMI|ENERGI|IPP|BATUBARA|LNG|GAS' => 'DIREKTORAT MANAJEMEN PEMBANGKITAN',
        'LEGAL|LITIGASI|REGULASI|UMUM|ASET|KOMUNIKASI|STAKEHOLDER' => 'DIREKTORAT LEGAL DAN MANAJEMEN ASET',
        'TEKNOLOGI|DIGITAL|INFORMASI|ENJINIRING|ENJINERING' => 'DIREKTORAT TEKNOLOGI',
    ];

    private const BIDANG = ['PERENCANAAN', 'PENGENDALIAN', 'OPERASIONAL', 'EVALUASI KINERJA', 'KEBIJAKAN',
        'PENGEMBANGAN', 'ADMINISTRASI', 'MONITORING', 'ANALISIS DATA', 'TATA KELOLA'];

    // Jenjang: kode, teks, keluarga grade, grup SPPD, rentang umur
    private const JENJANG = [
        'MA' => ['01', 'MANAJEMEN ATAS', 'INT', 'GRUP I', [50, 57]],
        'MM' => ['02', 'MANAJEMEN MENENGAH', 'ADV', 'GRUP II', [44, 56]],
        'MD' => ['03', 'MANAJEMEN DASAR', 'OPT', 'GRUP III', [36, 55]],
        'SA' => ['04', 'SUPERVISORI ATAS', 'SYS', 'GRUP IV', [32, 52]],
        'SD' => ['05', 'SUPERVISORI DASAR', 'SPE', 'GRUP IV', [28, 50]],
        'FU' => ['06', 'FUNGSIONAL', 'SPE', 'GRUP IV', [22, 50]],
    ];

    private const JABATAN_FUNGSIONAL = ['OFFICER', 'JUNIOR OFFICER', 'ANALYST', 'SENIOR ANALYST', 'ENGINEER', 'SENIOR ENGINEER', 'SPECIALIST'];

    // Jurusan => profesi
    private const JURUSAN = [
        'Teknik Elektro' => 'ENGINEER KELISTRIKAN', 'Teknik Mesin' => 'ENGINEER MEKANIKAL', 'Teknik Sipil' => 'ENGINEER SIPIL',
        'Teknik Informatika' => 'ANALIS SISTEM INFORMASI', 'Sistem Informasi' => 'ANALIS SISTEM INFORMASI', 'Akuntansi' => 'AKUNTAN',
        'Manajemen' => 'ANALIS BISNIS', 'Ekonomi Pembangunan' => 'ANALIS KEUANGAN', 'Ilmu Hukum' => 'LEGAL OFFICER',
        'Psikologi' => 'ANALIS SDM', 'Ilmu Komunikasi' => 'KOMUNIKASI KORPORAT', 'Teknik Industri' => 'ANALIS PROSES BISNIS',
        'Statistika' => 'ANALIS DATA', 'Teknik Lingkungan' => 'AHLI K3L',
    ];

    // Kota domisili => [provinsi, awalan kode pos]
    private const KOTA = [
        'JAKARTA SELATAN' => ['DKI JAKARTA', '12'], 'JAKARTA TIMUR' => ['DKI JAKARTA', '13'], 'JAKARTA BARAT' => ['DKI JAKARTA', '11'],
        'JAKARTA PUSAT' => ['DKI JAKARTA', '10'], 'DEPOK' => ['JAWA BARAT', '16'], 'BOGOR' => ['JAWA BARAT', '16'],
        'BEKASI' => ['JAWA BARAT', '17'], 'TANGERANG SELATAN' => ['BANTEN', '15'], 'TANGERANG' => ['BANTEN', '15'],
    ];

    // Kolom yang di file asli hampir selalu kosong (hukuman disiplin, ADT)
    private const JARANG_TERISI = ['sanksi_disiplin', 'nomor_sk_hukuman', 'tanggal_sk_hukuman', 'pasal_yang_dilanggar',
        'hukuman_yang_diberikan', 'keterangan', 'zzskrelated', 'res', 'kode_adt', 'text_adt', 'tgl_mulai_adt', 'tgl_selesai_adt',
        '2nd_address_line', 'street_2', 'street_3', 'co_name', 'house'];

    /**
     * v3: sheet lain di file bulanan (fiktif), seperti ekspor SAP HCM per infotype. Kunci = jenis,
     * nilai = header. Semua ber-NIP kecuali referensi_unit (tabel acuan tanpa data pegawai).
     */
    public const LEMBAR_TAMBAHAN = [
        'riwayat_jabatan' => ['NIP', 'Jabatan', 'Unit Kerja', 'Nomor SK', 'TMT Jabatan'],
        'riwayat_pendidikan' => ['NIP', 'Jenjang Pendidikan', 'Jurusan', 'Institusi', 'Tahun Lulus'],
        'riwayat_diklat' => ['NIP', 'Nama Diklat', 'Penyelenggara', 'Tanggal Mulai', 'Tanggal Selesai', 'Jumlah Jam'],
        'keluarga' => ['NIP', 'Hubungan Keluarga', 'Nama Anggota Keluarga', 'Tanggal Lahir Anggota', 'Ditanggung Perusahaan'],
        'penilaian_kinerja' => ['NIP', 'Periode Penilaian', 'Nilai Kinerja', 'Predikat', 'Nama Penilai'],
        'cuti' => ['NIP', 'Jenis Cuti', 'Tanggal Mulai Cuti', 'Tanggal Selesai Cuti', 'Jumlah Hari Cuti'],
        'penghargaan' => ['NIP', 'Nama Penghargaan', 'Pemberi Penghargaan', 'Tahun Penghargaan'],
        'sertifikasi' => ['NIP', 'Nama Sertifikasi', 'Lembaga Sertifikasi', 'Nomor Sertifikat', 'Berlaku Sampai'],
        'referensi_unit' => ['Kode Unit', 'Nama Unit', 'Direktorat'],
    ];

    private const DIKLAT = [
        ['K3 Dasar Ketenagalistrikan', 'PLN CORPORATE UNIVERSITY', 24], ['Manajemen Risiko Korporat', 'PLN CORPORATE UNIVERSITY', 16],
        ['Kepemimpinan Tingkat Menengah', 'PLN CORPORATE UNIVERSITY', 40], ['Analisis Data dengan Python', 'LEMBAGA PELATIHAN DIGITAL', 32],
        ['Pengadaan Barang dan Jasa', 'LKPP', 24], ['Etika dan Kepatuhan', 'PLN CORPORATE UNIVERSITY', 8],
        ['Keuangan untuk Non-Keuangan', 'LEMBAGA MANAJEMEN', 16], ['Penulisan Naskah Dinas', 'PLN CORPORATE UNIVERSITY', 8],
    ];

    private const SERTIFIKASI = [
        ['Ahli K3 Umum', 'KEMNAKER'], ['Certified Risk Management Officer', 'LSP MKS'], ['Project Management Professional', 'PMI'],
        ['Sertifikat Kompetensi Ketenagalistrikan', 'LSK GATRIK'], ['Certified Internal Auditor', 'IIA'], ['Ahli Pengadaan Barang/Jasa', 'LKPP'],
    ];

    private Generator $faker;

    /** @var array<int, array> data dasar pegawai untuk sheet tambahan */
    private array $pegawaiTersimpan = [];

    // Patokan tanggal tetap selama satu file, agar --seed menghasilkan isi yang sama
    private CarbonImmutable $hariIni;

    /** @var array<int, string> */
    private array $divisi;

    /**
     * @param  bool  $tetapPerPegawai  bila true (dan seed diisi), pegawai nomor N selalu sama di setiap file —
     *                                 dipakai prism:data-demo agar data bulan ke bulan konsisten
     * @param  CarbonImmutable|null  $hariIni  tanggal data (umur & tgl_proses dihitung dari tanggal ini)
     */
    public function __construct(private ?int $seed = null, private bool $tetapPerPegawai = false, ?CarbonImmutable $hariIni = null)
    {
        $this->faker = Factory::create('id_ID');
        if ($seed !== null) {
            // Faker memakai mt_rand global, dan destructor Faker\Generator me-reseed acak.
            // Generator lama yang tinggal sampah siklus bisa dibuang GC di tengah pembuatan
            // baris dan menggeser urutan; buang sekarang sebelum seed dipasang.
            gc_collect_cycles();
            $this->faker->seed($seed);
        }
        $this->hariIni = $hariIni ?? CarbonImmutable::today();
        $this->divisi = array_keys(DivisiSeeder::DIVISI);
    }

    /**
     * Nilai satu pegawai fiktif (nomor mulai 1) untuk kolom yang diminta. Kolom dikenali
     * lewat kode Master Kolom; kolom tanpa kode (header tambahan) diisi sesuai tipe.
     *
     * @param  array<int, array{kode: ?string, tipe_data: string}>  $kolom
     * @return array<int, string|int|DateTimeInterface|null>
     */
    public function baris(array $kolom, int $nomor): array
    {
        if ($this->tetapPerPegawai && $this->seed !== null) {
            $this->faker->seed($this->seed * 100003 + $nomor);
        }
        $pegawai = $this->pegawai($nomor);

        return array_map(fn (array $k) => $this->nilai($k['kode'], $k['tipe_data'], $pegawai), $kolom);
    }

    /**
     * Tulis .xlsx: header di baris 1 sheet pertama, lalu baris data. Teks selalu disimpan
     * sebagai teks (NIP "00123" tetap "00123"), angka sebagai angka, tanggal sebagai
     * serial Excel berformat tanggal, null sebagai sel kosong.
     *
     * @param  array<int, string>  $header
     * @param  iterable<array<int, string|int|float|DateTimeInterface|null>>  $baris
     */
    /**
     * v3: file bulanan berisi banyak sheet, ditulis streaming (OpenSpout) agar puluhan sheet × ribuan
     * baris tetap hemat memori. Sel DateTimeInterface ditulis sebagai tanggal Excel asli.
     *
     * @param  array<int, array{nama: string, header: array<int, string>, baris: iterable<array<int, mixed>>}>  $sheet
     */
    public static function tulisBanyakSheet(string $path, array $sheet): void
    {
        $writer = new XlsxWriter;
        $writer->openToFile($path);
        $tanggal = (new Style)->setFormat('dd/mm/yyyy');

        try {
            foreach (array_values($sheet) as $i => $isi) {
                $lembar = $i === 0 ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
                $lembar->setName($isi['nama']);
                $writer->addRow(Row::fromValues(array_map('strval', array_values($isi['header']))));

                foreach ($isi['baris'] as $nilai) {
                    $writer->addRow(new Row(array_map(
                        fn ($v) => $v instanceof DateTimeInterface ? Cell::fromValue($v, $tanggal) : Cell::fromValue($v),
                        array_values($nilai),
                    )));
                }
            }
        } finally {
            $writer->close();
        }
    }

    public static function tulis(string $path, array $header, iterable $baris): void
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Data Pegawai');

        foreach (array_values($header) as $i => $nama) {
            $sheet->getCell([$i + 1, 1])->setValueExplicit($nama, DataType::TYPE_STRING);
        }

        $nomorBaris = 1;
        $kolomTanggal = [];
        foreach ($baris as $nilai) {
            $nomorBaris++;
            foreach (array_values($nilai) as $i => $isi) {
                if ($isi === null) {
                    continue;
                }

                $sel = $sheet->getCell([$i + 1, $nomorBaris]);
                if ($isi instanceof DateTimeInterface) {
                    $sel->setValueExplicit(Date::PHPToExcel($isi), DataType::TYPE_NUMERIC);
                    $kolomTanggal[$i + 1] = true;
                } elseif (is_int($isi) || is_float($isi)) {
                    $sel->setValueExplicit($isi, DataType::TYPE_NUMERIC);
                } else {
                    $sel->setValueExplicit((string) $isi, DataType::TYPE_STRING);
                }
            }
        }

        foreach (array_keys($kolomTanggal) as $kolom) {
            $huruf = Coordinate::stringFromColumnIndex($kolom);
            $sheet->getStyle("{$huruf}2:{$huruf}{$nomorBaris}")->getNumberFormat()
                ->setFormatCode(NumberFormat::FORMAT_DATE_DDMMYYYY);
        }

        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();
    }

    /**
     * Baris sheet tambahan untuk satu pegawai (0 sampai beberapa baris), konsisten per pegawai bila
     * $tetapPerPegawai. Sel tanggal berupa DateTimeInterface.
     *
     * @return array<int, array<int, string|int|DateTimeInterface|null>>
     */
    public function barisLembar(string $jenis, int $nomor): array
    {
        // Data dasar pegawai sama untuk semua sheet; dihitung sekali per pegawai
        if (! isset($this->pegawaiTersimpan[$nomor])) {
            if ($this->tetapPerPegawai && $this->seed !== null) {
                $this->faker->seed($this->seed * 100003 + $nomor);
            }
            $this->pegawaiTersimpan[$nomor] = $this->pegawai($nomor);
        }
        $p = $this->pegawaiTersimpan[$nomor];
        // Sumbu acak terpisah per jenis, agar jumlah baris antar-sheet tidak seragam
        $this->faker->seed(crc32($jenis) + $nomor * 7919 + ($this->seed ?? 0));
        $nip = sprintf('9X%05dZZ', $nomor);
        $f = $this->faker;
        $tanggal = fn (CarbonImmutable $dari, CarbonImmutable $sampai) => CarbonImmutable::createFromTimestamp($f->numberBetween($dari->getTimestamp(), max($dari->getTimestamp(), $sampai->getTimestamp())))->startOfDay();

        return match ($jenis) {
            'riwayat_jabatan' => array_map(fn (int $i) => [
                $nip, $i === 0 ? $p['posisi'] : $f->randomElement(self::JABATAN_FUNGSIONAL).' '.$f->randomElement(self::BIDANG),
                $i === 0 ? $p['divisi'] : $f->randomElement($this->divisi),
                sprintf('%04d.K/DIR/%d', $f->numberBetween(1, 2999), $i === 0 ? $p['mulai_posisi']->year : $p['masuk']->addYears($i)->year),
                $i === 0 ? $p['mulai_posisi'] : $tanggal($p['masuk'], $p['mulai_posisi']),
            ], range(0, $f->numberBetween(0, 2))),
            'riwayat_pendidikan' => array_map(fn (int $i) => [
                $nip, $i === 0 ? $p['pendidikan'] : 'S1', $p['jurusan'],
                $f->randomElement(['UNIVERSITAS INDONESIA', 'INSTITUT TEKNOLOGI BANDUNG', 'UNIVERSITAS GADJAH MADA', 'INSTITUT TEKNOLOGI SEPULUH NOPEMBER', 'UNIVERSITAS BRAWIJAYA', 'UNIVERSITAS DIPONEGORO', 'POLITEKNIK NEGERI JAKARTA']),
                $p['lahir']->year + ($i === 0 ? 22 : 30),
            ], range(0, in_array($p['pendidikan'], ['S2', 'S3'], true) ? 1 : 0)),
            'riwayat_diklat' => array_map(function () use ($f, $nip, $tanggal) {
                [$nama, $penyelenggara, $jam] = $f->randomElement(self::DIKLAT);
                $mulai = $tanggal($this->hariIni->subYears(3), $this->hariIni->subDays(7));

                return [$nip, $nama, $penyelenggara, $mulai, $mulai->addDays(intdiv($jam, 8)), $jam];
            }, $f->boolean(85) ? range(1, $f->numberBetween(1, 4)) : []),
            'keluarga' => [
                ...($p['menikah'] ? [[$nip, $p['laki'] ? 'ISTRI' : 'SUAMI', $f->name($p['laki'] ? 'female' : 'male'), $p['lahir']->addYears($f->numberBetween(-3, 3)), 'YA']] : []),
                ...array_map(fn () => [$nip, 'ANAK', $f->firstName().' '.explode(' ', $p['nama'])[0], $tanggal($p['masuk'], $this->hariIni->subYears(1)), $f->boolean(85) ? 'YA' : 'TIDAK'],
                    $p['menikah'] ? range(1, $f->numberBetween(0, 3)) : []),
            ],
            'penilaian_kinerja' => array_map(function (int $semester) use ($f, $nip) {
                $nilai = $f->randomFloat(1, 2.6, 4.9);

                return [$nip, $this->hariIni->year - ($semester === 2 ? 1 : 0).' SEMESTER '.($semester === 2 ? 'II' : 'I'), $nilai,
                    match (true) {
                        $nilai >= 4.5 => 'ISTIMEWA', $nilai >= 3.8 => 'SANGAT BAIK', $nilai >= 3.2 => 'BAIK', default => 'CUKUP'
                    },
                    $f->name()];
            }, [1, 2]),
            'cuti' => array_map(function () use ($f, $nip, $tanggal) {
                $mulai = $tanggal($this->hariIni->startOfMonth(), $this->hariIni);
                $hari = $f->numberBetween(1, 5);

                return [$nip, $f->randomElement(['CUTI TAHUNAN', 'CUTI TAHUNAN', 'CUTI TAHUNAN', 'CUTI SAKIT', 'CUTI ALASAN PENTING']), $mulai, $mulai->addWeekdays($hari - 1), $hari];
            }, $f->boolean(35) ? [1] : []),
            'penghargaan' => $f->boolean(15) ? [[$nip, $f->randomElement(['PEGAWAI TELADAN', 'INOVASI TERBAIK', 'SATYALANCANA KARYA SATYA 10 TAHUN', 'PENGHARGAAN KESELAMATAN KERJA']),
                $f->randomElement(['DIREKSI PT PLN (PERSERO)', 'KEMENTERIAN BUMN', 'EVP '.mb_substr($p['divisi'], 7)]), $this->hariIni->year - $f->numberBetween(0, 4)]] : [],
            'sertifikasi' => array_map(function () use ($f, $nip) {
                [$nama, $lembaga] = $f->randomElement(self::SERTIFIKASI);

                return [$nip, $nama, $lembaga, strtoupper($f->bothify('??-####-####')), $this->hariIni->addMonths($f->numberBetween(-2, 36))->startOfMonth()];
            }, $f->boolean(30) ? range(1, $f->numberBetween(1, 2)) : []),
            default => [],
        };
    }

    /** @return array<int, array<int, string>> tabel acuan unit (tanpa data pegawai) */
    public function barisReferensiUnit(): array
    {
        return array_map(function (string $divisi) {
            $direktorat = 'DIREKTORAT UTAMA';
            foreach (self::DIREKTORAT as $pola => $nama) {
                if (preg_match("/{$pola}/", $divisi)) {
                    $direktorat = $nama;
                    break;
                }
            }

            return [self::kodeUnit($divisi), $divisi, $direktorat];
        }, $this->divisi);
    }

    // Data dasar satu pegawai, supaya kolom yang saling terkait tetap konsisten. Divisi dari nomor
    // (merata ke 89 divisi); peringkat di dalam divisi menentukan jenjang: 1 EVP, 2 VP, 3 manajer, dst.
    private function pegawai(int $nomor): array
    {
        $divisi = $this->divisi[($nomor - 1) % count($this->divisi)];
        $peringkat = intdiv($nomor - 1, count($this->divisi));
        $jenjang = match (true) {
            $peringkat === 0 => 'MA',
            $peringkat <= 2 => 'MM',
            $peringkat <= 5 => 'MD',
            $peringkat === 6 => 'SA',
            $peringkat === 7 => 'SD',
            default => 'FU',
        };
        [, , , , [$umurMin, $umurMaks]] = self::JENJANG[$jenjang];

        $laki = $this->faker->boolean(68);
        $lahir = $this->hariIni->subYears($this->faker->numberBetween($umurMin, $umurMaks))->subDays($this->faker->numberBetween(0, 364));
        $masuk = $lahir->addYears($this->faker->numberBetween(22, 26))->addDays($this->faker->numberBetween(0, 364));
        if ($masuk->greaterThan($this->hariIni)) {
            $masuk = $this->hariIni->subMonths($this->faker->numberBetween(1, 11));
        }

        $bidang = $this->faker->randomElement(self::BIDANG);
        $posisi = match ($jenjang) {
            'MA' => 'EXECUTIVE VICE PRESIDENT '.mb_substr($divisi, 7),
            'MM' => "VICE PRESIDENT {$bidang}",
            'MD' => "MANAJER {$bidang}",
            'SA' => "ASISTEN MANAJER {$bidang}",
            'SD' => "SUPERVISOR {$bidang}",
            default => $this->faker->randomElement(self::JABATAN_FUNGSIONAL)." {$bidang}",
        };
        $direktorat = 'DIREKTORAT UTAMA';
        foreach (self::DIREKTORAT as $pola => $nama) {
            if (preg_match("/{$pola}/", $divisi)) {
                $direktorat = $nama;
                break;
            }
        }
        $organisasi = ['PT PLN (PERSERO)', 'KANTOR PUSAT', $direktorat, $divisi];
        if ($jenjang !== 'MA') {
            $organisasi[] = "BIDANG {$bidang}";
        }

        $pendidikan = in_array($jenjang, ['MA', 'MM'], true)
            ? $this->faker->randomElement(['S2', 'S2', 'S2', 'S1', 'S3'])
            : $this->faker->randomElement(['S1', 'S1', 'S1', 'S1', 'S2', 'D3', 'D3', 'SMA/SMK']);
        $jurusan = $this->faker->randomElement(array_keys(self::JURUSAN));
        $kota = $this->faker->randomElement(array_keys(self::KOTA));
        $umur = (int) $lahir->diffInYears($this->hariIni);

        return [
            'nomor' => $nomor,
            'laki' => $laki,
            'nama' => $this->faker->name($laki ? 'male' : 'female'),
            'lahir' => $lahir,
            'masuk' => $masuk,
            'menikah' => $this->faker->boolean($umur < 27 ? 30 : 85),
            'kota' => $kota,
            'organisasi' => $organisasi,
            'divisi' => $divisi,
            'kode_divisi' => DivisiSeeder::DIVISI[$divisi],
            'jenjang' => $jenjang,
            'posisi' => $posisi,
            'grade' => $jenjang === 'FU' ? $this->faker->randomElement(['BAS', 'SPE', 'SPE', 'SYS']) : self::JENJANG[$jenjang][2],
            'level' => $this->faker->numberBetween(1, 4),
            'pendidikan' => $pendidikan,
            'jurusan' => $pendidikan === 'SMA/SMK' ? 'IPA' : $jurusan,
            'profesi' => $pendidikan === 'SMA/SMK' ? 'TEKNISI' : self::JURUSAN[$jurusan],
            'agama' => $this->faker->randomElement([...array_fill(0, 85, 'Islam'), ...array_fill(0, 7, 'Kristen'), ...array_fill(0, 4, 'Katolik'), 'Hindu', 'Hindu', 'Buddha', 'Konghucu']),
            'mulai_posisi' => CarbonImmutable::createFromTimestamp(max($masuk->getTimestamp(), $this->hariIni->subYears(4)->getTimestamp()))
                ->addDays($this->faker->numberBetween(0, 700))->min($this->hariIni)->startOfDay(),
        ];
    }

    // Kode angka tetap untuk satu nama unit (sama di setiap baris & setiap file)
    private static function kodeUnit(string $nama): string
    {
        return sprintf('%08d', crc32($nama) % 100000000);
    }

    private function nilai(?string $kode, string $tipe, array $p): string|int|DateTimeInterface|null
    {
        if (in_array($kode, self::JARANG_TERISI, true) && ! $this->faker->boolean(5)) {
            return null;
        }

        if ($kode !== null && preg_match('/^(kode_)?organisasi_(\d+)$/', $kode, $cocok)) {
            $nama = $p['organisasi'][(int) $cocok[2] - 1] ?? null;

            return $nama === null ? null : ($cocok[1] === '' ? $nama : self::kodeUnit($nama));
        }

        $umur = $p['lahir']->diff($this->hariIni);
        [$idJenjang, $teksJenjang, , $sppd] = self::JENJANG[$p['jenjang']];
        $struktural = $p['jenjang'] !== 'FU';
        $agama = ['Islam' => '01', 'Kristen' => '02', 'Katolik' => '03', 'Hindu' => '04', 'Buddha' => '05', 'Konghucu' => '06'];
        $evp = 'EXECUTIVE VICE PRESIDENT '.mb_substr($p['divisi'], 7);
        $namaJabatan = $struktural ? preg_replace('/ (PERENCANAAN|PENGENDALIAN|OPERASIONAL|EVALUASI KINERJA|KEBIJAKAN|PENGEMBANGAN|ADMINISTRASI|MONITORING|ANALISIS DATA|TATA KELOLA)$/', '', $p['posisi']) : explode(' ', $p['posisi'])[0];
        $namaJabatan = $p['jenjang'] === 'MA' ? 'EXECUTIVE VICE PRESIDENT' : $namaJabatan;
        $namaJabatan = ! $struktural && str_starts_with($p['posisi'], 'SENIOR ') ? 'SENIOR '.explode(' ', $p['posisi'])[1] : $namaJabatan;
        $namaJabatan = ! $struktural && str_starts_with($p['posisi'], 'JUNIOR ') ? 'JUNIOR OFFICER' : $namaJabatan;

        return match ($kode) {
            'personel_number' => sprintf('9%07d', $p['nomor']),
            // Format fiktif: tidak pernah sama dengan NIP pegawai asli
            'nip' => sprintf('9X%05dZZ', $p['nomor']),
            'nama_lengkap' => $p['nama'],
            'cocd' => '1000',
            'company_code' => 'PT PLN (PERSERO)',
            'busa' => '1101',
            'business_area' => 'KANTOR PUSAT',
            'eegrp' => '1',
            'employee_group' => 'PEGAWAI TETAP',
            'esgrp' => $struktural ? 'S1' : 'F1',
            'employee_subgroup' => $struktural ? 'STRUKTURAL' : 'FUNGSIONAL',
            'peg' => $p['grade'].sprintf('%02d', $p['level']),
            'level' => (string) $p['level'],
            'skala_gaji_dasar' => "SGD-{$p['grade']}-{$p['level']}",
            'jenjang_main_grp_id' => $idJenjang,
            'jenjang_main_grp_text' => $teksJenjang,
            'pog' => $p['grade'],
            'jenjang_sub_grp_text' => $struktural ? "{$teksJenjang} {$p['level']}" : 'FUNGSIONAL '.['I', 'II', 'III', 'IV'][$p['level'] - 1],
            'travel_priviledge_grup_sppd' => $sppd,
            'kode_posisi' => sprintf('5%07d', $p['nomor']),
            'posisi' => $p['posisi'],
            'start_date_posisi' => $p['mulai_posisi'],
            // Posisi yang masih dijabat tidak punya tanggal akhir
            'end_date_posisi' => null,
            'nama_panjang_posisi', 'nama_panjang_posisi_simkp' => "{$p['posisi']} {$p['divisi']}",
            'pendidikan_terakhir' => $p['pendidikan'],
            'jurusan_pendidikan' => $p['jurusan'],
            'birthplace' => $this->faker->city(),
            'birth_date' => $p['lahir'],
            'tanggal_grade_terakhir' => $p['mulai_posisi']->subMonths($this->faker->numberBetween(0, 24))->max($p['masuk']),
            'tanggal_masuk', 'tanggal_capeg' => $p['masuk'],
            'tanggal_pegawai_tetap' => $p['masuk']->addYear(),
            'gen' => $p['laki'] ? '1' : '2',
            'jenis_kelamin' => $p['laki'] ? 'Laki-laki' : 'Perempuan',
            'marst' => $p['menikah'] ? '1' : '0',
            'status_pernikahan', 'marital_status_of_the_employee' => $p['menikah'] ? 'Kawin' : 'Belum Kawin',
            'married_for_tax_purposes' => $p['menikah'] ? 'K' : 'TK',
            'rel' => $agama[$p['agama']],
            'agama' => $p['agama'],
            'golongan_darah' => $this->faker->randomElement(['O', 'O', 'O', 'O', 'A', 'A', 'A', 'B', 'B', 'B', 'AB']),
            'parea' => 'P1',
            'payroll_area' => 'PLN PUSAT',
            'bank_payroll' => $this->faker->randomElement(['BANK MANDIRI', 'BANK MANDIRI', 'BRI', 'BNI', 'BSI']),
            'e_mail' => 'pegawai'.$p['nomor'].'@contoh.test',
            'pa' => '1100',
            'personnel_area' => 'KANTOR PUSAT',
            'psubarea' => '0001',
            'personnel_subarea' => 'JAKARTA',
            'orgunit' => self::kodeUnit($p['divisi']),
            'organizational_unit' => $p['divisi'],
            'cost_ctr' => '1101'.substr(self::kodeUnit($p['divisi']), -4),
            'cost_center' => "CC {$p['kode_divisi']} KANTOR PUSAT",
            'kode_posisi_atasan' => sprintf('4%07d', crc32($p['divisi']) % 10000000),
            'posisi_atasan' => $p['jenjang'] === 'MA' ? 'DIREKTUR' : $evp,
            'jobcode' => 'J'.$idJenjang.sprintf('%03d', crc32($namaJabatan) % 1000),
            'job', 'job_name' => $namaJabatan,
            'kode_jabatan' => $p['jenjang'].sprintf('%02d', $p['level']),
            'kelompok_jabatan' => $struktural ? 'STRUKTURAL' : 'FUNGSIONAL',
            'keterangan_jabatan' => $this->faker->boolean(92) ? 'DEFINITIF' : 'PELAKSANA TUGAS (PLT)',
            'nomor_sk_basic_pay', 'no_sk_penugasan' => $this->faker->numerify('####.K/DIR/').$p['mulai_posisi']->format('Y'),
            'tanggal_sk_for_basic_pay', 'tanggal_sk_penugasan' => $p['mulai_posisi'],
            'tipe_alamat' => 'ALAMAT DOMISILI',
            'kota' => $p['kota'],
            'district' => 'KEC. '.mb_strtoupper($this->faker->lastName()),
            'region_state_province_count' => self::KOTA[$p['kota']][0],
            'kode_pos' => self::KOTA[$p['kota']][1].$this->faker->numerify('###'),
            'no_telepon' => '08'.$this->faker->numerify('##########'),
            'no_rekening_bank_payroll' => $this->faker->numerify('##########'),
            'nama_jalan_dan_nomor_rumah' => $this->faker->streetAddress(),
            'legacy_code' => $this->faker->numerify('7######'),
            'td' => $p['menikah'] ? (string) $this->faker->numberBetween(0, 3) : '0',
            'npwp' => $this->faker->numerify('99.###.###.#-###.###'),
            'jenis_dplk' => 'DPLK CONTOH',
            'no_dplk' => $this->faker->numerify('DP#########'),
            'no_it0007' => $this->faker->numerify('IT#######'),
            // Kode wilayah 99 tidak dipakai di NIK asli
            'no_ktp' => '99'.$this->faker->numerify('##############'),
            'jumlah_tanggungan' => $p['menikah'] ? $this->faker->numberBetween(0, 3) : 0,
            'tx_no' => $this->faker->numerify('TX########'),
            'tdk_dihit' => '0',
            'thn_umur' => $umur->y,
            'bln_umur' => $umur->m,
            'tgl_proses', 'tgl_data' => $this->hariIni,
            'profesi' => $p['profesi'],
            default => match ($tipe) {
                'tanggal' => $this->hariIni->subDays($this->faker->numberBetween(0, 20 * 365)),
                'angka' => $this->faker->numberBetween(0, 100),
                default => ucwords($this->faker->words(2, true)),
            },
        };
    }
}
