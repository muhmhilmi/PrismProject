<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Dataset;
use App\Models\DatasetBaris;
use App\Models\Distribusi;
use App\Models\Divisi;
use App\Models\Lembar;
use App\Models\MasterKolom;
use App\Models\PemberianAkses;
use App\Models\User;
use App\Services\DummyExcel;
use App\Services\RantaiAudit;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Data DEMO sintetis (bukan data asli) untuk presentasi & uji manual: riwayat pemakaian ±1 tahun.
 *
 * Semua langkah memanggil API aplikasi yang sama dengan UI (unggah → impor → terbit, akses divisi,
 * unduhan berpernyataan, permintaan data, keputusan Admin), dengan jam "dimundurkan" ke tanggal
 * yang realistis. Karena itu audit log, rantai hash, bukti unduhan, notifikasi, anomali, dan
 * pemeriksaan kualitas terbentuk persis seperti pemakaian sungguhan.
 *
 * Menolak berjalan di production dan di database yang sudah berisi dataset (kecuali --paksa).
 * Mulai dari database bersih: php artisan migrate:fresh --seed && php artisan prism:data-demo
 */
#[Signature('prism:data-demo
    {--baris=1500 : Jumlah pegawai fiktif per dataset}
    {--bulan=12 : Lama riwayat pemakaian dalam bulan (3–24); satu dataset terbit per bulan}
    {--paksa : Tetap jalan walau sudah ada dataset (bukan untuk production)}
    {--folder= : Folder tujuan salinan file Excel fiktif (bawaan: data-demo/ di folder utama proyek)}')]
#[Description('Isi database dengan data demo sintetis ±1 tahun pemakaian (bukan untuk production)')]
class DataDemo extends Command
{
    public const PASSWORD = 'DemoPrism2026!';

    private Kernel $kernel;

    private User $admin;

    /** @var array<string, User> */
    private array $pengguna = [];

    /** @var array<string, int> kode → id master kolom */
    private array $kolom = [];

    private string $templateId;

    private string $folder;

    // Salinan file Excel fiktif yang bisa dibuka/diunggah ulang sendiri oleh Admin HR
    private string $keluaran;

    // Jam sebenarnya saat command dimulai (now() ikut "dimundurkan" selama demo berjalan)
    private CarbonImmutable $sekarang;

    // v3: sheet "Diklat" berganti nama menjadi "Riwayat Diklat", dan sheet "Sertifikasi" baru muncul,
    // mulai periode ini — seperti ekspor SAP yang berubah di tengah tahun
    private CarbonImmutable $periodeGantiNama;

    private CarbonImmutable $periodeSertifikasi;

    /**
     * v3: kolom jenis data lain (sheet) yang ditambahkan ke akses divisi setelah jenis datanya
     * dikenal: divisi => [kode jenis data => kode kolom tanpa awalan (null = semua kolom)].
     */
    private const AKSES_JENIS_DATA = [
        'DIVISI PENGEMBANGAN TALENTA' => ['diklat' => null, 'riwayat_pendidikan' => null, 'sertifikasi' => null],
        'DIVISI PELAYANAN HUMAN CAPITAL' => ['keluarga' => null, 'cuti' => null],
        'DIVISI STRATEGI HUMAN CAPITAL' => ['penilaian_kinerja' => null, 'riwayat_jabatan' => null],
        'DIVISI MANAJEMEN HUMAN CAPITAL' => ['riwayat_jabatan' => null],
        'DIVISI KEPATUHAN' => ['penghargaan' => null],
        'DIVISI ANGGARAN' => ['referensi_unit' => null],
        // Akses dibatasi jenjang: referensi unit tanpa NIP tidak ikut terkirim (tercatat di Keterangan)
        'DIVISI STRATEGI AUDIT DAN KONSULTANSI' => ['referensi_unit' => null],
    ];

    // Tingkat kolom jenis data baru setelah ditinjau Admin HR
    private const KLASIFIKASI_JENIS_DATA = [
        'keluarga' => 'sensitif', 'penilaian_kinerja' => 'sensitif', 'referensi_unit' => 'umum',
    ];

    // PIC per divisi: [[nama, email]…, akses recurring (kode kolom), kolom disamarkan, filter jenjang, tujuan unduhan,
    //   bergabung N bulan sebelum dataset terbaru (null = sejak awal)] — divisi bergabung bertahap seperti adopsi sungguhan
    private const PIC = [
        'DIVISI PELAYANAN HUMAN CAPITAL' => [
            [['Siti Rahmawati', 'siti.rahmawati'], ['Andi Prasetyo', 'andi.prasetyo']],
            ['nip', 'nama_lengkap', 'employee_subgroup', 'jenjang_main_grp_text', 'posisi', 'organizational_unit', 'tanggal_masuk',
                'birth_date', 'jenis_kelamin', 'status_pernikahan', 'pendidikan_terakhir', 'e_mail', 'no_telepon', 'no_ktp'],
            ['no_telepon', 'no_ktp'], null,
            ['Pemutakhiran data layanan kepegawaian dan administrasi cuti bulanan', 'Verifikasi data kepesertaan program kesejahteraan pegawai',
                'Rekonsiliasi data pegawai untuk layanan administrasi kepegawaian'],
            null,
        ],
        'DIVISI KEPATUHAN' => [
            [['Yudi Hartono', 'yudi.hartono']],
            ['nip', 'nama_lengkap', 'jenjang_main_grp_text', 'posisi', 'organizational_unit'],
            [], null,
            ['Pemetaan pejabat untuk program pengendalian gratifikasi', 'Penyusunan daftar sosialisasi kode etik dan kepatuhan'],
            null,
        ],
        'DIVISI KEUANGAN KORPORAT' => [
            [['Maya Lestari', 'maya.lestari']],
            ['nip', 'nama_lengkap', 'organizational_unit', 'payroll_area', 'bank_payroll', 'no_rekening_bank_payroll', 'npwp', 'jumlah_tanggungan'],
            ['no_rekening_bank_payroll', 'npwp'], null,
            ['Rekonsiliasi data rekening untuk pembayaran insentif kinerja', 'Validasi data perpajakan pegawai untuk pelaporan PPh 21'],
            null,
        ],
        'DIVISI PENGEMBANGAN TALENTA' => [
            [['Rizky Ramadhan', 'rizky.ramadhan'], ['Nur Aisyah', 'nur.aisyah']],
            ['nip', 'nama_lengkap', 'jenjang_main_grp_text', 'jenjang_sub_grp_text', 'peg', 'posisi', 'tanggal_grade_terakhir',
                'start_date_posisi', 'pendidikan_terakhir', 'jurusan_pendidikan', 'profesi', 'organizational_unit'],
            [], null,
            ['Pemetaan talenta untuk program pengembangan kepemimpinan', 'Analisis kesenjangan kompetensi untuk rencana diklat tahun depan',
                'Penyusunan kandidat assessment center jenjang manajemen'],
            null,
        ],
        'DIVISI KESELAMATAN DAN KESEHATAN KERJA, KEAMANAN, DAN LINGKUNGAN' => [
            [['Hendra Gunawan', 'hendra.gunawan']],
            ['nip', 'nama_lengkap', 'organizational_unit', 'posisi', 'golongan_darah', 'no_telepon', 'birth_date'],
            ['no_telepon'], null,
            ['Pemutakhiran data tanggap darurat dan donor darah gedung kantor pusat', 'Penyusunan daftar evakuasi per lantai untuk simulasi kebakaran'],
            null,
        ],
        'DIVISI SISTEM DAN TEKNOLOGI INFORMASI' => [
            [['Fajar Nugroho', 'fajar.nugroho']],
            ['nip', 'nama_lengkap', 'e_mail', 'organizational_unit', 'posisi', 'jenjang_main_grp_text'],
            [], null,
            ['Sinkronisasi akun email dan hak akses aplikasi internal', 'Pembersihan akun aplikasi pegawai yang sudah mutasi'],
            null,
        ],
        'DIVISI ANGGARAN' => [
            [['Lina Marlina', 'lina.marlina']],
            ['nip', 'organizational_unit', 'jenjang_main_grp_text', 'employee_subgroup', 'peg', 'cost_center'],
            [], null,
            ['Proyeksi biaya pegawai untuk penyusunan RKAP tahun depan', 'Analisis komposisi jenjang untuk alokasi anggaran per divisi'],
            null,
        ],
        'DIVISI STRATEGI HUMAN CAPITAL' => [
            [['Teguh Santoso', 'teguh.santoso']],
            ['nip', 'nama_lengkap', 'jenjang_main_grp_text', 'posisi', 'organizational_unit', 'pendidikan_terakhir', 'birth_date'],
            [], ['MANAJEMEN ATAS', 'MANAJEMEN MENENGAH', 'MANAJEMEN DASAR'],
            ['Perencanaan suksesi jabatan struktural tiga tahun ke depan', 'Analisis proyeksi pensiun pejabat struktural'],
            null,
        ],
        'DIVISI MANAJEMEN HUMAN CAPITAL' => [
            [['Dimas Saputra', 'dimas.saputra']],
            ['nip', 'nama_lengkap', 'jenjang_main_grp_text', 'posisi', 'organizational_unit', 'tanggal_masuk', 'pendidikan_terakhir'],
            [], null,
            ['Penyusunan formasi dan kebutuhan pegawai per divisi', 'Analisis mutasi dan rotasi pegawai kantor pusat', 'Validasi data penempatan pegawai baru'],
            9,
        ],
        'DIVISI UMUM DAN ASET PROPERTI' => [
            [['Bayu Firmansyah', 'bayu.firmansyah']],
            ['nip', 'nama_lengkap', 'organizational_unit', 'posisi', 'no_telepon'],
            ['no_telepon'], null,
            ['Pengaturan ruang kerja dan kartu akses gedung', 'Distribusi inventaris kantor per divisi'],
            8,
        ],
        'DIVISI PERBENDAHARAAN' => [
            [['Ratna Sari', 'ratna.sari']],
            ['nip', 'nama_lengkap', 'organizational_unit', 'bank_payroll', 'no_rekening_bank_payroll'],
            ['no_rekening_bank_payroll'], null,
            ['Verifikasi rekening untuk pembayaran perjalanan dinas', 'Rekonsiliasi pembayaran uang muka kegiatan pegawai'],
            7,
        ],
        'DIVISI MANAJEMEN RISIKO OPERASI' => [
            [['Desi Kurniawati', 'desi.kurniawati']],
            ['nip', 'nama_lengkap', 'jenjang_main_grp_text', 'posisi', 'organizational_unit'],
            [], null,
            ['Pemetaan pemilik risiko per unit kerja', 'Penyusunan daftar risk officer divisi'],
            6,
        ],
        'DIVISI STRATEGI AUDIT DAN KONSULTANSI' => [
            [['Wulan Permata', 'wulan.permata']],
            ['nip', 'nama_lengkap', 'jenjang_main_grp_text', 'posisi', 'organizational_unit'],
            [], ['MANAJEMEN ATAS', 'MANAJEMEN MENENGAH'],
            ['Penyusunan daftar auditee untuk program kerja audit tahunan', 'Konfirmasi pejabat penanggung jawab tindak lanjut audit'],
            5,
        ],
        'DIVISI PENGENDALIAN KINERJA KORPORAT' => [
            [['Irfan Hakim', 'irfan.hakim']],
            ['nip', 'organizational_unit', 'jenjang_main_grp_text', 'peg'],
            [], null,
            ['Penyusunan kontrak manajemen dan sasaran kinerja divisi', 'Analisis komposisi pegawai untuk evaluasi kinerja unit'],
            4,
        ],
        'DIVISI MANAJEMEN DIGITAL' => [
            [['Sari Wulandari', 'sari.wulandari']],
            ['nip', 'nama_lengkap', 'e_mail', 'organizational_unit', 'posisi'],
            [], null,
            ['Pendaftaran peserta program literasi digital pegawai', 'Penyiapan akun aplikasi kolaborasi untuk pegawai baru'],
            3,
        ],
        'DIVISI LITIGASI DAN ADVOKASI' => [
            [['Galih Pratama', 'galih.pratama']],
            ['nip', 'nama_lengkap', 'posisi', 'organizational_unit', 'no_ktp'],
            ['no_ktp'], ['MANAJEMEN ATAS', 'MANAJEMEN MENENGAH', 'MANAJEMEN DASAR'],
            ['Penyusunan surat kuasa pejabat untuk perkara perdata', 'Pemutakhiran daftar pejabat penandatangan dokumen hukum'],
            2,
        ],
        'DIVISI PENGADAAN' => [[['Agus Setiawan', 'agus.setiawan']], [], [], null, [], null],
        'DIVISI KOMUNIKASI KORPORAT DAN TJSL' => [[['Putri Handayani', 'putri.handayani']], [], [], null, [], null],
    ];

    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->error('Data demo tidak boleh dibuat di production.');

            return self::FAILURE;
        }
        if (Dataset::exists() && ! $this->option('paksa')) {
            $this->error('Database sudah berisi dataset. Mulai dari database bersih: php artisan migrate:fresh --seed');

            return self::FAILURE;
        }
        $admin = User::where('role', 'admin_hr')->where('is_active', true)->orderBy('id')->first();
        if ($admin === null || Divisi::count() < 89 || MasterKolom::count() === 0) {
            $this->error('Data awal belum lengkap. Jalankan dulu: php artisan migrate --seed (isi PRISM_ADMIN_EMAIL/PASSWORD di .env)');

            return self::FAILURE;
        }
        $baris = max(200, (int) $this->option('baris'));

        // PhpSpreadsheet menyimpan seluruh sel di memori (±1 KB per sel) saat menulis & mengimpor Excel.
        // Batas memori dinaikkan seperlunya, hanya untuk command developer ini (sama seperti prism:dummy-excel).
        $perluMb = 256 + intdiv($baris * MasterKolom::count() * 2, 1024);
        $batasBytes = ini_parse_quantity(ini_get('memory_limit'));
        if ($batasBytes !== -1 && $batasBytes < $perluMb * 1048576) {
            ini_set('memory_limit', "{$perluMb}M");
        }

        // Batas laju (throttle) memakai cache memori agar langkah demo tidak tertahan; impor langsung
        // dijalankan di proses ini (tanpa queue worker) agar urutan riwayat tetap
        config(['cache.limiter' => 'array', 'queue.default' => 'sync']);
        $this->kernel = app(Kernel::class);
        $this->admin = $admin->forceFill(['must_change_password' => false]);
        $this->admin->save();
        $this->kolom = MasterKolom::pluck('id', 'kode')->all();
        $this->folder = storage_path('app/private/dummy/demo-'.now()->format('YmdHis'));
        File::ensureDirectoryExists($this->folder);
        $this->keluaran = $this->option('folder') ?: (is_dir(dirname(base_path()).'/frontend')
            ? dirname(base_path()).DIRECTORY_SEPARATOR.'data-demo'
            : storage_path('app/data-demo'));
        File::ensureDirectoryExists($this->keluaran);

        // Lini waktu: satu dataset terbit per bulan; yang terbaru 2 hari lalu (hari kerja)
        $this->sekarang = CarbonImmutable::now('Asia/Jakarta');
        $hariIni = $this->sekarang->startOfDay();
        $bulan = min(24, max(3, (int) $this->option('bulan')));
        $akhir = $bulan - 1;
        // Periode dihitung dari urutan bulan (bukan dari tanggal terbit) agar tidak ada periode ganda
        $awalBulan = $hariIni->subDays(2)->startOfMonth();
        $periodeKe = fn (int $k) => $awalBulan->subMonthsNoOverflow($k + 1)->locale('id');
        $this->periodeGantiNama = $periodeKe(min(5, $akhir - 1));
        $this->periodeSertifikasi = $periodeKe(min(4, $akhir - 1));
        // Terbit di hari kerja: akhir pekan digeser ke Senin, kecuali dataset terbaru (mundur ke Jumat)
        $terbit = array_map(function (int $k) use ($hariIni) {
            $d = $hariIni->subDays(2)->subMonthsNoOverflow($k);

            return ! $d->isWeekend() ? $d : ($k === 0 ? $d->previousWeekday() : $d->nextWeekday());
        }, range($akhir, 0));

        try {
            $this->langkah('Pengguna awal & akses divisi', fn () => $this->siapkanPengguna($terbit[0]->subDays(3), $akhir));
            $this->templateId = $this->api($this->admin, 'GET', '/pernyataan/aktif')['id'];

            foreach ($terbit as $i => $waktu) {
                $k = $akhir - $i; // bulan sebelum dataset terbaru
                $periode = $periodeKe($k);
                $nama = $periode->translatedFormat('F Y');
                $nomor = $this->populasi($baris, $i);

                $baru = array_keys(array_filter(self::PIC, fn ($d) => $d[5] === $k && $k < $akhir));
                if ($baru !== []) {
                    $this->langkah('Divisi baru bergabung: '.count($baru), fn () => $this->siapkanDivisi($baru, $waktu->subDays(4)));
                }

                if ($k === 7) {
                    // Salah unggah: file bulan sebelumnya diterbitkan, satu PIC sempat mengunduh, lalu ditarik & diganti
                    $this->langkah("Dataset {$nama} (salah file, ditarik, lalu diganti)", fn () => $this->datasetDitarik($periode, $waktu, $nomor, $this->populasi($baris, $i - 1)));
                    $waktu = $waktu->addWeekday();
                } else {
                    $this->langkah("Dataset {$nama}", fn () => $this->terbitkanDataset($periode, $waktu->setTime(9, 5), $nomor));
                }
                if (Lembar::where('is_utama', false)->whereHas('kolom', fn ($q) => $q->where('klasifikasi_ditinjau', false))->exists()) {
                    $this->langkah('Tinjau jenis data (sheet) baru & tambahkan ke akses divisi', fn () => $this->tinjauJenisData($waktu->setTime(8, 52)));
                }
                $this->langkah("Unduhan periode {$nama}", fn () => $this->unduhanRutin($waktu->setTime(9, 5), $k, $nama));
                $this->pimpinanMelihat($waktu);

                match ($k) {
                    8 => $this->langkah('Permintaan ditolak (K3L)', fn () => $this->permintaanDitolakK3l($waktu)),
                    6 => $this->langkah('Pernyataan kerahasiaan versi 2 & permintaan Pengembangan Talenta', function () use ($waktu) {
                        $this->pernyataanBaru($waktu->addDays(8));
                        $this->permintaanTalenta($waktu->addDays(9));
                    }),
                    5 => $this->langkah('Perubahan paket kolom Keuangan Korporat', fn () => $this->ubahPaketKeuangan($waktu->addDays(6))),
                    4 => $this->langkah('Akses Umum & Aset Properti dicabut, permintaan Komunikasi Korporat', function () use ($waktu) {
                        $this->cabutAksesUap($waktu->addDays(12));
                        $this->permintaanKomunikasi($waktu->addDays(15));
                    }),
                    3 => $this->langkah('Pergantian PIC Pengembangan Talenta', fn () => $this->gantiPic($waktu->addDays(18))),
                    2 => $this->langkah('Akses Umum & Aset Properti diaktifkan kembali, akses sekali Komunikasi Korporat', function () use ($waktu) {
                        $this->aktifkanKembaliUap($waktu->addDays(3));
                        $this->aksesSekali(Dataset::where('status', 'terbit')->latest('diterbitkan_pada')->value('id'), $waktu->addDays(10));
                    }),
                    1 => $this->langkah('Permintaan & keputusan bulan lalu', function () use ($waktu, $terbit, $akhir) {
                        $this->permintaanBulanLalu($waktu);
                        // Reset password PIC sehari sebelum terbit berikutnya → unduhan berikutnya bertanda anomali
                        $this->pada($terbit[$akhir]->subDay()->setTime(16, 10), fn () => $this->api($this->admin, 'POST', '/users/'.$this->pengguna['fajar.nugroho']->id.'/reset-password',
                            ['password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD]));
                        // Anggap PIC langsung mengganti password sementaranya
                        User::whereKey($this->pengguna['fajar.nugroho']->id)->update(['must_change_password' => false]);
                    }),
                    default => null,
                };
            }

            $this->langkah('File LHKPN (bukan data pegawai) untuk Divisi Kepatuhan', fn () => $this->lhkpnBulanan($hariIni->subDays(2)));
            $this->langkah('Permintaan yang menunggu', fn () => $this->permintaanTerbaru($hariIni));
            $this->langkah('Kamus istilah', fn () => $this->kamus($hariIni->subDays(1)->setTime(13, 0)));
            $this->langkah('Dataset revisi dengan temuan kualitas', fn () => $this->datasetRevisi($periodeKe(0), $baris, $akhir));
            $this->langkah('File Excel periode berikutnya (untuk dicoba diunggah)', fn () => $this->fileBerikutnya($awalBulan->locale('id'), $baris, $bulan));
        } finally {
            Carbon::setTestNow();
            File::deleteDirectory($this->folder);
        }

        // Proses terjadwal pada waktu sebenarnya: tutup akses yang lewat masa berlaku, kirim pengingat, segel audit
        $this->callSilently('prism:kedaluwarsakan-akses');
        $this->callSilently('prism:pengingat-akses');
        RantaiAudit::segel();

        $this->newLine();
        $this->info('Data demo selesai. Semua isi FIKTIF.');
        $this->line('File Excel fiktif (bisa dibuka & diunggah ulang): <comment>'.realpath($this->keluaran).'</comment>');
        $this->line('Unduhan data divisi dilakukan oleh akun PIC, mis. siti.rahmawati@contoh.test — Admin HR tidak punya tombol unduh (NG-10).');
        $this->table(['Peran', 'Email', 'Password'], [
            ['Admin HR', $this->admin->email, '(password Anda)'],
            ...collect($this->pengguna)->filter(fn (User $u) => $u->fresh()->is_active)->map(fn (User $u) => [
                ['admin_hr' => 'Admin HR', 'pimpinan' => 'Pimpinan', 'pic_divisi' => 'PIC '.$u->divisi?->nama][$u->role], $u->email, self::PASSWORD,
            ])->values()->all(),
        ]);

        return self::SUCCESS;
    }

    private function langkah(string $judul, callable $aksi): mixed
    {
        $this->components->task($judul, function () use ($aksi, &$hasil) {
            $hasil = $aksi();
        });

        return $hasil;
    }

    // Jalankan $aksi dengan jam aplikasi = $waktu (WIB)
    private function pada(CarbonImmutable $waktu, callable $aksi): mixed
    {
        Carbon::setTestNow($waktu->utc());

        return $aksi();
    }

    /**
     * Panggil API seperti dari browser, sebagai $user. Respons file (unduhan) langsung dihapus.
     *
     * @return array<string, mixed>|null
     */
    private function api(User $user, string $method, string $uri, array $data = [], array $files = [], string $ip = '10.20.4.17'): ?array
    {
        app('auth')->forgetGuards();
        app('auth')->guard('web')->setUser($user);

        $request = Request::create('/api'.$uri, $method, $data, [], $files, [
            'HTTP_ACCEPT' => 'application/json',
            'REMOTE_ADDR' => $ip,
            'HTTP_USER_AGENT' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36',
        ]);
        $response = $this->kernel->handle($request);
        $this->kernel->terminate($request, $response);

        if ($response instanceof BinaryFileResponse) {
            File::delete($response->getFile()->getPathname());

            return null;
        }
        if ($response->getStatusCode() >= 400) {
            throw new RuntimeException("{$method} {$uri} → {$response->getStatusCode()}: ".mb_substr((string) $response->getContent(), 0, 400));
        }

        return json_decode((string) $response->getContent(), true);
    }

    // Catatan login di audit log (login sungguhan butuh sesi browser)
    private function login(User $user, string $ip): void
    {
        $request = Request::create('/api/login', 'POST', server: ['REMOTE_ADDR' => $ip]);
        $request->setUserResolver(fn () => $user);
        app()->instance('request', $request);
        AuditLog::record('login');
    }

    private function siapkanPengguna(CarbonImmutable $waktu, int $akhir): void
    {
        $this->pada($waktu->setTime(8, 40), fn () => $this->login($this->admin, '10.20.1.5'));
        $this->pada($waktu->setTime(9, 0), function () {
            foreach ([['Rina Kartikasari', 'rina.kartikasari', 'admin_hr'], ['Bambang Wicaksono', 'bambang.wicaksono', 'pimpinan'], ['Dewi Anggraini', 'dewi.anggraini', 'pimpinan']] as [$nama, $email, $peran]) {
                $this->buatPengguna($nama, $email, $peran, null);
            }
        });
        // Divisi yang sudah memakai PRISM sejak awal (atau bergabung sebelum riwayat demo dimulai)
        $this->siapkanDivisi(array_keys(array_filter(self::PIC, fn ($d) => $d[5] === null || $d[5] >= $akhir)), $waktu);
    }

    /** Akun PIC + akses recurring (lewat API Admin HR) untuk divisi yang mulai memakai PRISM pada $waktu. */
    private function siapkanDivisi(array $daftarDivisi, CarbonImmutable $waktu): void
    {
        $menit = 10;
        foreach ($daftarDivisi as $namaDivisi) {
            [$orang, $kolom, $samar, $jenjang] = self::PIC[$namaDivisi];
            $divisi = Divisi::where('nama', $namaDivisi)->firstOrFail();
            $this->pada($waktu->setTime(9, $menit++), function () use ($orang, $divisi) {
                foreach ($orang as [$nama, $email]) {
                    $this->buatPengguna($nama, $email, 'pic_divisi', $divisi->id);
                }
            });
            if ($kolom === []) {
                continue;
            }
            $this->pada($waktu->setTime(10, $menit), fn () => $this->api($this->admin, 'POST', '/pemberian-akses', [
                'kolom_ids' => $this->idKolom($kolom),
                'samarkan_ids' => $this->idKolom($samar),
                'divisi_ids' => [$divisi->id],
                'mode' => 'recurring',
                'catatan' => 'Nota dinas kebutuhan data '.mb_strtolower(mb_substr($namaDivisi, 7)),
                'filter_baris' => $jenjang ? ['atau' => [['label' => 'jenjang struktural', 'dan' => [['kolom' => 'jenjang_main_grp_text', 'operator' => 'sama', 'nilai' => $jenjang]]]]] : null,
            ], [], '10.20.1.5'));
        }
    }

    private function buatPengguna(string $nama, string $email, string $peran, ?string $divisiId): void
    {
        $data = $this->api($this->admin, 'POST', '/users', [
            'name' => $nama, 'email' => "{$email}@contoh.test", 'role' => $peran, 'divisi_id' => $divisiId,
            'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ]);
        // Anggap sudah mengganti password sementara saat login pertama
        $user = User::findOrFail($data['id'] ?? $data['data']['id']);
        $user->forceFill(['must_change_password' => false])->save();
        $this->pengguna[$email] = $user->load('divisi');
    }

    /** @return array<int, int> */
    private function idKolom(array $kode): array
    {
        return array_values(array_map(fn ($k) => $this->kolom[$k], $kode));
    }

    // Nomor pegawai per bulan: ada yang pensiun, ada pegawai baru — agar perbandingan kualitas terlihat wajar
    private function populasi(int $baris, int $bulanKe): array
    {
        $nomor = range(1, $baris - 30 + $bulanKe * 15);

        return array_values(array_diff($nomor, range(400 + $bulanKe * 7, 400 + $bulanKe * 7 + 3 * $bulanKe)));
    }

    /**
     * File bulanan v3: sheet "Data Pegawai" + sheet riwayat (diklat, jabatan, keluarga, …), sheet acuan
     * tanpa NIP, dan satu sheet catatan kosong — seperti ekspor SAP HCM yang sebenarnya.
     */
    private function tulisExcel(CarbonImmutable $periode, array $nomor, string $nama): string
    {
        $kolom = MasterKolom::where('is_active', true)->where('lembar_id', Lembar::utamaId())->orderBy('urutan')->get(['kode', 'nama', 'tipe_data'])
            ->map(fn ($k) => ['kode' => $k->kode, 'nama' => $k->nama, 'tipe_data' => $k->tipe_data])->all();
        $dummy = new DummyExcel(2026, true, $periode->endOfMonth()->startOfDay());
        $path = "{$this->folder}/{$nama}.xlsx";

        $namaSheet = [
            'riwayat_jabatan' => 'Riwayat Jabatan', 'riwayat_pendidikan' => 'Riwayat Pendidikan',
            'riwayat_diklat' => $periode->gte($this->periodeGantiNama) ? 'Riwayat Diklat' : 'Diklat',
            'keluarga' => 'Keluarga', 'penilaian_kinerja' => 'Penilaian Kinerja', 'cuti' => 'Cuti', 'penghargaan' => 'Penghargaan',
            ...($periode->gte($this->periodeSertifikasi) ? ['sertifikasi' => 'Sertifikasi'] : []),
        ];
        $sheet = [['nama' => 'Data Pegawai', 'header' => array_column($kolom, 'nama'), 'baris' => (function () use ($dummy, $kolom, $nomor) {
            foreach ($nomor as $n) {
                yield $dummy->baris($kolom, $n);
            }
        })()]];
        foreach ($namaSheet as $jenis => $judul) {
            $sheet[] = ['nama' => $judul, 'header' => DummyExcel::LEMBAR_TAMBAHAN[$jenis], 'baris' => (function () use ($dummy, $jenis, $nomor) {
                foreach ($nomor as $n) {
                    yield from $dummy->barisLembar($jenis, $n);
                }
            })()];
        }
        $sheet[] = ['nama' => 'Referensi Unit', 'header' => DummyExcel::LEMBAR_TAMBAHAN['referensi_unit'], 'baris' => $dummy->barisReferensiUnit()];
        $sheet[] = ['nama' => 'Catatan', 'header' => [], 'baris' => []];
        DummyExcel::tulisBanyakSheet($path, $sheet);

        return $path;
    }

    private function unggahImpor(CarbonImmutable $periode, CarbonImmutable $waktu, array $nomor, string $judul): string
    {
        $path = $this->tulisExcel($periode, $nomor, 'pegawai-'.$periode->format('Y-m'));
        $dataset = $this->pada($waktu->subMinutes(20), fn () => $this->api($this->admin, 'POST', '/dataset',
            ['judul' => $judul, 'periode' => $periode->format('Y-m')],
            ['file' => new UploadedFile($path, 'Export SAP HCM '.$periode->format('Y-m').'.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true)],
            '10.20.1.5'));
        // v3: sheet yang belum dikenal — nama baru dari sheet lama disamakan, sisanya jenis data baru
        $keputusanLembar = collect($dataset['lembar'])->where('status_pemetaan', 'baru')->map(function (array $s) {
            $lama = $s['nama_sheet'] === 'Riwayat Diklat' ? Lembar::where('kode', 'diklat')->value('id') : null;

            return $lama ? ['posisi' => $s['posisi'], 'aksi' => 'alias', 'lembar_id' => $lama] : ['posisi' => $s['posisi'], 'aksi' => 'lembar_baru'];
        })->values()->all();
        $this->pada($waktu->subMinutes(15), fn () => $this->api($this->admin, 'POST', "/dataset/{$dataset['id']}/impor",
            ['keputusan' => [], 'keputusan_lembar' => $keputusanLembar], [], '10.20.1.5'));
        File::copy($path, $this->keluaran.DIRECTORY_SEPARATOR.$judul.'.xlsx');

        return $dataset['id'];
    }

    private function terbitkanDataset(CarbonImmutable $periode, CarbonImmutable $waktu, array $nomor): string
    {
        $this->pada($waktu->subMinutes(25), fn () => $this->login($this->admin, '10.20.1.5'));
        $id = $this->unggahImpor($periode, $waktu, $nomor, 'Data Pegawai '.$periode->locale('id')->translatedFormat('F Y'));
        $this->pada($waktu, fn () => $this->api($this->admin, 'POST', "/dataset/{$id}/terbitkan", [], [], '10.20.1.5'));

        return $id;
    }

    private function unduh(User $pic, string $distribusiId, string $tujuan, CarbonImmutable $waktu, string $ip, array $tambahan = []): void
    {
        $this->pada($waktu->subMinutes(3), fn () => $this->login($pic, $ip));
        $this->pada($waktu, fn () => $this->api($pic, 'POST', "/data-saya/{$distribusiId}/unduh", [
            'pernyataan_template_id' => $this->templateId, 'setuju' => true, 'tujuan_penggunaan' => $tujuan, 'bahasa' => 'id', ...$tambahan,
        ], [], $ip));
    }

    // Unduhan rutin setelah terbit: PIC aktif mengunduh 0–4 hari kerja setelahnya; sebagian kecil melewatkan bulan itu
    private function unduhanRutin(CarbonImmutable $terbit, int $k, string $namaPeriode): void
    {
        $terbaru = $k === 0;
        $tujuanPic = collect(self::PIC)->mapWithKeys(fn ($d, $nama) => [$nama => $d[4]]);
        // Tujuan berganti tiap bulan & menyebut periodenya, seperti diketik PIC sungguhan
        $tujuanBulanIni = fn (array $daftar, int $j) => $daftar[($k + $j) % count($daftar)].' periode '.$namaPeriode;
        $jam = [[9, 40], [10, 15], [13, 30], [14, 5], [15, 20], [8, 55], [11, 10], [16, 5]];

        $pic = User::with('divisi:id,nama')->where('role', 'pic_divisi')->where('is_active', true)
            ->whereIn('email', array_map(fn ($e) => "{$e}@contoh.test", array_keys($this->pengguna)))->orderBy('id')->get()
            ->groupBy('divisi_id');
        foreach ($pic as $daftar) {
            foreach ($daftar->values() as $j => $user) {
                $tujuan = $tujuanPic[$user->divisi->nama] ?? [];
                // Distribusi terbaru divisi; bila sudah dicabut (akses dihentikan), PIC tidak mengunduh
                $terakhir = Distribusi::where('divisi_id', $user->divisi_id)->where('dari_permintaan', false)
                    ->whereHas('dataset', fn ($q) => $q->where('status', 'terbit'))->latest('tersedia_pada')->first(['id', 'status']);
                $distribusi = $terakhir?->status === 'aktif' ? $terakhir->id : null;
                $acak = crc32($user->email.$namaPeriode);
                $lewati = $acak % 7 === 0 && ! str_starts_with($user->email, 'siti.'); // Siti dipakai untuk peragaan anomali
                // Dataset terbaru: hanya PIC pertama tiap divisi, hari 0–2; akun yang baru di-reset diperagakan terpisah
                if ($tujuan === [] || $distribusi === null || $lewati || ($terbaru && ($j > 0 || str_starts_with($user->email, 'fajar.')))) {
                    continue;
                }
                [$h, $m] = $jam[$acak % count($jam)];
                $waktu = $terbit->addWeekdays($acak % ($terbaru ? 3 : 5))->setTime($h, $m);
                if ($waktu->greaterThan($this->sekarang->subMinutes(30))) {
                    $waktu = $terbit->setTime(13, $m);
                }
                $ip = '10.20.'.(4 + crc32($user->email) % 12).'.'.(20 + crc32($user->email) % 200);
                $this->unduh($user, $distribusi, $tujuanBulanIni($tujuan, $j), $waktu, $ip);

                // Sekitar 4 dari 10 PIC mengunduh lagi di bulan yang sama untuk keperluan lain, dengan kolom dipersempit
                if (! $terbaru && $acak % 5 < 2) {
                    $kolom = self::PIC[$user->divisi->nama][1];
                    $this->unduh($user, $distribusi, 'Tindak lanjut '.lcfirst($tujuanBulanIni($tujuan, $j + 1)),
                        $terbit->addWeekdays(intdiv($acak, 7) % 4)->setTime(15, 40 + $acak % 15), $ip,
                        ['kolom' => array_slice($kolom, 0, max(2, (int) ceil(count($kolom) / 2)))]);
                }
            }
        }

        if (! $terbaru) {
            if (! in_array($k, [1, 6], true)) {
                return;
            }
            // Penanda anomali (dua kali setahun): unduhan malam hari & tujuan yang disalin persis
            $siti = $this->pengguna['siti.rahmawati'];
            $d = Distribusi::where('divisi_id', $siti->divisi_id)->latest('tersedia_pada')->value('id');
            $this->unduh($siti, $d, $tujuanBulanIni(self::PIC['DIVISI PELAYANAN HUMAN CAPITAL'][4], 0), $terbit->addDays(3)->setTime(21, 47), '10.20.4.30');

            if ($k === 1) {
                // Lonjakan: lima unduhan dalam satu jam dari akun yang sama
                $maya = $this->pengguna['maya.lestari'];
                $d = Distribusi::where('divisi_id', $maya->divisi_id)->latest('tersedia_pada')->value('id');
                foreach (['Cek ulang rekening pegawai mutasi', 'Cek ulang rekening pegawai baru', 'Pencocokan NPWP untuk SPT masa', 'Koreksi data rekening insentif', 'Cek rekening pegawai cuti di luar tanggungan'] as $k => $teks) {
                    $this->unduh($maya, $d, "{$teks} periode {$namaPeriode}", $terbit->addWeekdays(2)->setTime(16, 2 + $k * 8), '10.20.6.33');
                }
            }

            return;
        }

        // Dataset terbaru: unduhan PIC yang baru di-reset passwordnya (bertanda anomali) & persempit baris
        $fajar = $this->pengguna['fajar.nugroho'];
        $this->unduh($fajar, Distribusi::where('divisi_id', $fajar->divisi_id)->latest('tersedia_pada')->value('id'),
            'Sinkronisasi akun email dan hak akses aplikasi internal periode terbaru', $terbit->setTime(10, 2), '10.20.9.77');
        $rizky = $this->pengguna['rizky.ramadhan'];
        $this->unduh($rizky, Distribusi::where('divisi_id', $rizky->divisi_id)->latest('tersedia_pada')->value('id'),
            'Daftar kandidat program pengembangan pemimpin muda jenjang fungsional', $terbit->addDay()->setTime(10, 30), '10.20.4.41', [
                'kolom' => ['nip', 'nama_lengkap', 'jenjang_main_grp_text', 'posisi', 'pendidikan_terakhir', 'organizational_unit'],
                'filter' => ['atau' => [['label' => null, 'dan' => [['kolom' => 'jenjang_main_grp_text', 'operator' => 'sama', 'nilai' => ['FUNGSIONAL']]]]]],
            ]);
    }

    private function aksesSekali(string $datasetId, CarbonImmutable $waktu): void
    {
        $putri = $this->pengguna['putri.handayani'];
        $this->pada($waktu->setTime(9, 20), fn () => $this->api($this->admin, 'POST', '/pemberian-akses', [
            'kolom_ids' => $this->idKolom(['nip', 'nama_lengkap', 'posisi', 'organizational_unit', 'e_mail']),
            'divisi_ids' => [$putri->divisi_id], 'mode' => 'sekali', 'dataset_id' => $datasetId,
            'catatan' => 'Undangan pejabat untuk acara Hari Listrik Nasional',
            'filter_baris' => ['atau' => [['label' => 'pejabat', 'dan' => [['kolom' => 'jenjang_main_grp_text', 'operator' => 'sama', 'nilai' => ['MANAJEMEN ATAS', 'MANAJEMEN MENENGAH']]]]]],
        ]));
        $this->unduh($putri, Distribusi::where('divisi_id', $putri->divisi_id)->latest('tersedia_pada')->value('id'),
            'Penyusunan daftar undangan pejabat untuk acara Hari Listrik Nasional', $waktu->setTime(11, 5), '10.20.7.12');
    }

    private function permintaanBulanLalu(CarbonImmutable $terbit): void
    {
        $yudi = $this->pengguna['yudi.hartono'];
        $syaratLhkpn = ['atau' => [
            ['label' => 'manager atas', 'dan' => [['kolom' => 'jenjang_main_grp_text', 'operator' => 'sama', 'nilai' => ['MANAJEMEN ATAS']]]],
            ['label' => 'manager menengah', 'dan' => [['kolom' => 'jenjang_main_grp_text', 'operator' => 'sama', 'nilai' => ['MANAJEMEN MENENGAH']]]],
            ['label' => 'fungsional pengadaan', 'dan' => [
                ['kolom' => 'employee_subgroup', 'operator' => 'sama', 'nilai' => ['FUNGSIONAL']],
                ['kolom' => 'organizational_unit', 'operator' => 'mengandung', 'nilai' => ['PENGADAAN']],
            ]],
        ]];
        $lhkpn = $this->pada($terbit->addDays(8)->setTime(10, 12), fn () => $this->api($yudi, 'POST', '/permintaan', [
            'jenis' => 'akses_baru', 'kebutuhan' => 'Data LHKPN', 'mode' => 'sekali',
            'kriteria' => ['manager atas', 'manager menengah', 'fungsional pengadaan'],
            'data_diminta' => ['nama lengkap', 'jenjang', 'jabatan', 'unit kerja', 'no ktp', 'npwp', 'tgl lahir'],
            'tujuan' => 'Penyusunan daftar wajib lapor LHKPN tahun ini untuk disampaikan ke KPK',
        ], [], '10.20.5.14'));
        $this->pada($terbit->addDays(9)->setTime(9, 35), fn () => $this->api($this->admin, 'POST', "/permintaan/{$lhkpn['id']}/setujui", [
            'kolom_ids' => $this->idKolom(['nip', 'nama_lengkap', 'jenjang_main_grp_text', 'posisi', 'organizational_unit', 'no_ktp', 'npwp', 'birth_date']),
            'samarkan_ids' => $this->idKolom(['no_ktp', 'npwp']),
            'mode' => 'sekali',
            'catatan' => 'Sesuai surat Divisi Kepatuhan tentang pelaporan LHKPN',
            'filter_baris' => $syaratLhkpn,
        ], [], '10.20.1.5'));
        $this->unduh($yudi, Distribusi::where('divisi_id', $yudi->divisi_id)->where('dari_permintaan', true)->latest('tersedia_pada')->value('id'),
            'Penyusunan daftar wajib lapor LHKPN tahun ini untuk disampaikan ke KPK', $terbit->addDays(9)->setTime(14, 20), '10.20.5.14');

        $lina = $this->pengguna['lina.marlina'];
        $ubah = $this->pada($terbit->addDays(15)->setTime(10, 40), fn () => $this->api($lina, 'POST', '/permintaan', [
            'jenis' => 'perubahan_cakupan',
            'pemberian_akses_id' => PemberianAkses::where('divisi_id', $lina->divisi_id)->where('status', 'aktif')->value('id'),
            'data_diminta' => ['unit kerja', 'jenjang', 'cost center', 'skala gaji dasar'],
            'tujuan' => 'Simulasi kenaikan biaya pegawai berdasarkan skala gaji dasar untuk RKAP',
        ], [], '10.20.6.21'));
        $this->pada($terbit->addDays(16)->setTime(8, 50), fn () => $this->api($this->admin, 'POST', "/permintaan/{$ubah['id']}/tolak", [
            'alasan' => 'Skala gaji dasar hanya diberikan ke Divisi Pelayanan Human Capital; gunakan rekap agregat biaya pegawai dari HC.',
        ], [], '10.20.1.5'));
    }

    private function permintaanTerbaru(CarbonImmutable $hariIni): void
    {
        $agus = $this->pengguna['agus.setiawan'];
        $this->pada($hariIni->subDay()->setTime(10, 25), fn () => $this->api($agus, 'POST', '/permintaan', [
            'jenis' => 'akses_baru', 'kebutuhan' => 'Data pejabat pengadaan bersertifikat', 'mode' => 'recurring',
            'kriteria' => ['asman pengadaan', 'fungsional pengadaan', 'manajer menengah'],
            'data_diminta' => ['nama', 'jabatan', 'unit', 'email'],
            'tujuan' => 'Penyusunan daftar pejabat pengadaan untuk penunjukan panitia lelang tahun depan',
        ], [], '10.20.8.9'));

        $yudi = $this->pengguna['yudi.hartono'];
        $lhkpnLama = Distribusi::where('divisi_id', $yudi->divisi_id)->where('dari_permintaan', true)->value('id');
        $this->pada($hariIni->subDay()->setTime(14, 5), fn () => $this->api($yudi, 'POST', '/permintaan', [
            'jenis' => 'perpanjangan', 'distribusi_id' => $lhkpnLama,
            'tujuan' => 'Data LHKPN perlu diunduh ulang karena ada koreksi daftar wajib lapor dari KPK',
        ], [], '10.20.5.14'));

        $hendra = $this->pengguna['hendra.gunawan'];
        $batal = $this->pada($hariIni->subDays(3)->setTime(9, 10), fn () => $this->api($hendra, 'POST', '/permintaan', [
            'jenis' => 'akses_baru', 'kebutuhan' => 'Data riwayat kesehatan pegawai', 'data_diminta' => ['nama lengkap', 'golongan darah'],
            'tujuan' => 'Persiapan medical check up tahunan pegawai kantor pusat',
        ], [], '10.20.4.60'));
        $this->pada($hariIni->subDays(3)->setTime(9, 40), fn () => $this->api($hendra, 'POST', "/permintaan/{$batal['id']}/batalkan", [], [], '10.20.4.60'));
    }

    // Pimpinan memantau rekap setelah data bulanan terbit
    private function pimpinanMelihat(CarbonImmutable $terbit): void
    {
        $this->pada($terbit->addWeekday()->setTime(8, 20), fn () => $this->login($this->pengguna['bambang.wicaksono'], '10.20.2.8'));
        $this->pada($terbit->addWeekdays(3)->setTime(13, 45), fn () => $this->login($this->pengguna['dewi.anggraini'], '10.20.2.11'));
    }

    // Salah unggah: file ekspor bulan sebelumnya ikut terbit, ditarik siang harinya, lalu file yang benar diterbitkan besok pagi
    private function datasetDitarik(CarbonImmutable $periode, CarbonImmutable $terbit, array $nomor, array $nomorSalah): void
    {
        $salah = $this->terbitkanDataset($periode, $terbit->setTime(9, 5), $nomorSalah);
        $siti = $this->pengguna['siti.rahmawati'];
        $this->unduh($siti, Distribusi::where('divisi_id', $siti->divisi_id)->where('dataset_id', $salah)->value('id'),
            'Pemutakhiran data layanan kepegawaian periode '.$periode->translatedFormat('F Y'), $terbit->setTime(9, 48), '10.20.4.30');
        $this->pada($terbit->setTime(11, 30), fn () => $this->api($this->admin, 'POST', "/dataset/{$salah}/tarik", [
            'alasan' => 'File yang diunggah ternyata ekspor SAP bulan sebelumnya; diganti dengan file periode yang benar.',
        ], [], '10.20.1.5'));
        $this->terbitkanDataset($periode, $terbit->addWeekday()->setTime(8, 35), $nomor);
    }

    private function pernyataanBaru(CarbonImmutable $waktu): void
    {
        $aktif = $this->pada($waktu->setTime(10, 0), fn () => $this->api($this->admin, 'GET', '/pernyataan/aktif'));
        $baru = $this->pada($waktu->setTime(10, 20), fn () => $this->api($this->admin, 'POST', '/pernyataan-template', [
            'isi_id' => $aktif['isi_id']."\n\nSaya tidak akan meneruskan data ini melalui aplikasi pesan pribadi atau surel di luar domain perusahaan, dan akan menghapus salinan lokal setelah keperluan selesai.",
            'isi_en' => $aktif['isi_en']."\n\nI will not forward this data through personal messaging apps or e-mail outside the company domain, and will delete local copies once the purpose is fulfilled.",
        ], [], '10.20.1.5'));
        $this->templateId = $baru['id'];
    }

    private function permintaanDitolakK3l(CarbonImmutable $terbit): void
    {
        $hendra = $this->pengguna['hendra.gunawan'];
        $p = $this->pada($terbit->addDays(11)->setTime(10, 5), fn () => $this->api($hendra, 'POST', '/permintaan', [
            'jenis' => 'akses_baru', 'kebutuhan' => 'Data pegawai pemegang sertifikat ahli K3', 'mode' => 'sekali',
            'kriteria' => ['ahli k3 umum'], 'data_diminta' => ['nama', 'jabatan', 'unit kerja'],
            'tujuan' => 'Pemenuhan kewajiban jumlah ahli K3 umum per gedung sesuai regulasi ketenagakerjaan',
        ], [], '10.20.4.60'));
        $this->pada($terbit->addDays(12)->setTime(9, 15), fn () => $this->api($this->admin, 'POST', "/permintaan/{$p['id']}/tolak", [
            'alasan' => 'Data sertifikasi K3 belum tercatat di SAP HCM; gunakan database sertifikasi milik Divisi K3L.',
        ], [], '10.20.1.5'));
    }

    private function permintaanTalenta(CarbonImmutable $waktu): void
    {
        $rizky = $this->pengguna['rizky.ramadhan'];
        $kolom = ['nip', 'nama_lengkap', 'jenjang_main_grp_text', 'posisi', 'organizational_unit', 'pendidikan_terakhir', 'birth_date'];
        $p = $this->pada($waktu->setTime(10, 40), fn () => $this->api($rizky, 'POST', '/permintaan', [
            'jenis' => 'akses_baru', 'kebutuhan' => 'Data kandidat program supervisory development', 'mode' => 'sekali',
            'kriteria' => ['supervisori atas', 'supervisori dasar'],
            'data_diminta' => ['nama lengkap', 'jenjang', 'jabatan', 'unit kerja', 'pendidikan terakhir', 'tanggal lahir'],
            'tujuan' => 'Seleksi peserta program pengembangan supervisori angkatan berikutnya',
        ], [], '10.20.4.41'));
        $this->pada($waktu->addDay()->setTime(9, 5), fn () => $this->api($this->admin, 'POST', "/permintaan/{$p['id']}/setujui", [
            'kolom_ids' => $this->idKolom($kolom), 'samarkan_ids' => [], 'mode' => 'sekali',
            'catatan' => 'Disetujui sesuai rencana diklat tahun berjalan',
            'filter_baris' => ['atau' => [['label' => 'supervisori', 'dan' => [['kolom' => 'jenjang_main_grp_text', 'operator' => 'sama', 'nilai' => ['SUPERVISORI ATAS', 'SUPERVISORI DASAR']]]]]],
        ], [], '10.20.1.5'));
        $this->unduh($rizky, Distribusi::where('divisi_id', $rizky->divisi_id)->where('dari_permintaan', true)->latest('tersedia_pada')->value('id'),
            'Seleksi peserta program pengembangan supervisori angkatan berikutnya', $waktu->addDay()->setTime(13, 50), '10.20.4.41');
    }

    private function ubahPaketKeuangan(CarbonImmutable $waktu): void
    {
        $maya = $this->pengguna['maya.lestari'];
        $akses = PemberianAkses::where('divisi_id', $maya->divisi_id)->where('status', 'aktif')->value('id');
        $this->pada($waktu->setTime(14, 10), fn () => $this->api($this->admin, 'PUT', "/pemberian-akses/{$akses}/kolom", [
            'kolom_ids' => $this->idKolom(['nip', 'nama_lengkap', 'organizational_unit', 'payroll_area', 'bank_payroll', 'no_rekening_bank_payroll', 'npwp', 'jumlah_tanggungan', 'status_pernikahan']),
            'samarkan_ids' => $this->idKolom(['no_rekening_bank_payroll', 'npwp']),
            'catatan' => 'Tambahan status pernikahan untuk perhitungan PTKP PPh 21',
        ], [], '10.20.1.5'));
    }

    private function cabutAksesUap(CarbonImmutable $waktu): void
    {
        $bayu = $this->pengguna['bayu.firmansyah'] ?? null;
        $akses = $bayu ? PemberianAkses::where('divisi_id', $bayu->divisi_id)->where('status', 'aktif')->value('id') : null;
        if ($akses) {
            $this->pada($waktu->setTime(15, 30), fn () => $this->api($this->admin, 'POST', "/pemberian-akses/{$akses}/cabut", [
                'alasan' => 'Divisi sedang restrukturisasi; akses dihentikan sementara menunggu nota dinas kebutuhan data yang baru.',
            ], [], '10.20.1.5'));
        }
    }

    private function aktifkanKembaliUap(CarbonImmutable $waktu): void
    {
        $bayu = $this->pengguna['bayu.firmansyah'] ?? null;
        $akses = $bayu ? PemberianAkses::where('divisi_id', $bayu->divisi_id)->where('status', 'dicabut')->latest()->value('id') : null;
        if ($akses) {
            $this->pada($waktu->setTime(10, 45), fn () => $this->api($this->admin, 'POST', "/pemberian-akses/{$akses}/aktifkan-kembali", [
                'alasan' => 'Nota dinas kebutuhan data Divisi Umum dan Aset Properti sudah diterbitkan kembali.',
            ], [], '10.20.1.5'));
        }
    }

    private function permintaanKomunikasi(CarbonImmutable $waktu): void
    {
        $putri = $this->pengguna['putri.handayani'];
        $kolom = ['nip', 'nama_lengkap', 'posisi', 'organizational_unit', 'e_mail'];
        $p = $this->pada($waktu->setTime(9, 30), fn () => $this->api($putri, 'POST', '/permintaan', [
            'jenis' => 'akses_baru', 'kebutuhan' => 'Daftar undangan rapat kerja pimpinan', 'mode' => 'sekali',
            'kriteria' => ['manajemen atas'], 'data_diminta' => ['nama', 'jabatan', 'unit kerja', 'email kantor'],
            'tujuan' => 'Penyusunan daftar undangan rapat kerja pimpinan kantor pusat',
        ], [], '10.20.7.12'));
        $this->pada($waktu->setTime(14, 0), fn () => $this->api($this->admin, 'POST', "/permintaan/{$p['id']}/setujui", [
            'kolom_ids' => $this->idKolom($kolom), 'samarkan_ids' => [], 'mode' => 'sekali',
            'catatan' => 'Untuk undangan rapat kerja; data dihapus setelah acara',
            'filter_baris' => ['atau' => [['label' => 'manajemen atas', 'dan' => [['kolom' => 'jenjang_main_grp_text', 'operator' => 'sama', 'nilai' => ['MANAJEMEN ATAS']]]]]],
        ], [], '10.20.1.5'));
        $this->unduh($putri, Distribusi::where('divisi_id', $putri->divisi_id)->where('dari_permintaan', true)->latest('tersedia_pada')->value('id'),
            'Penyusunan daftar undangan rapat kerja pimpinan kantor pusat', $waktu->setTime(15, 10), '10.20.7.12');
    }

    // PIC lama pindah tugas: akun dinonaktifkan, PIC pengganti dibuatkan akun
    private function gantiPic(CarbonImmutable $waktu): void
    {
        $nur = $this->pengguna['nur.aisyah'];
        $this->pada($waktu->setTime(9, 10), fn () => $this->api($this->admin, 'PATCH', "/users/{$nur->id}/status", ['is_active' => false], [], '10.20.1.5'));
        $this->pada($waktu->setTime(9, 15), fn () => $this->buatPengguna('Arif Wibowo', 'arif.wibowo', 'pic_divisi', $nur->divisi_id));
    }

    private function kamus(CarbonImmutable $waktu): void
    {
        $this->pada($waktu, function () {
            $this->api($this->admin, 'POST', '/kamus', ['frasa' => 'pejabat struktural', 'ganti' => 'struktural']);
            $this->api($this->admin, 'POST', '/kamus', ['frasa' => 'EVP', 'master_kolom_id' => $this->kolom['jenjang_main_grp_text'], 'nilai' => 'MANAJEMEN ATAS']);
        });
    }

    /**
     * Admin HR meninjau tingkat kolom jenis data baru (default Tinggi), lalu menambahkan kolom jenis data
     * itu ke akses divisi yang membutuhkannya (lewat API ubah kolom akses, seperti di UI).
     */
    private function tinjauJenisData(CarbonImmutable $waktu): void
    {
        $menit = 0;
        $baru = MasterKolom::with('lembar:id,kode,is_utama')->where('klasifikasi_ditinjau', false)
            ->whereHas('lembar', fn ($q) => $q->where('is_utama', false))->orderBy('id')->get();
        foreach ($baru as $kolom) {
            $klasifikasi = str_ends_with($kolom->kode, '__nip') ? 'pribadi' : (self::KLASIFIKASI_JENIS_DATA[$kolom->lembar->kode] ?? 'pribadi');
            $this->pada($waktu->addSeconds(20 * $menit++), fn () => $this->api($this->admin, 'PUT', "/kolom/{$kolom->id}", [
                'nama' => $kolom->nama, 'klasifikasi' => $klasifikasi,
            ], [], '10.20.1.5'));
        }

        foreach (self::AKSES_JENIS_DATA as $namaDivisi => $jenis) {
            $akses = PemberianAkses::with('paketKolom.kolom')->where('status', 'aktif')->where('mode', 'recurring')
                ->whereHas('divisi', fn ($q) => $q->where('nama', $namaDivisi))->first();
            if ($akses === null) {
                continue;
            }
            $ada = $akses->paketKolom->kolom;
            $tambah = MasterKolom::where('is_active', true)
                ->whereHas('lembar', fn ($q) => $q->whereIn('kode', array_keys($jenis)))
                ->whereNotIn('id', $ada->pluck('id'))->orderBy('lembar_id')->orderBy('urutan')->pluck('id');
            if ($tambah->isEmpty()) {
                continue;
            }
            $this->pada($waktu->addMinutes(30 + $menit++), fn () => $this->api($this->admin, 'PUT', "/pemberian-akses/{$akses->id}/kolom", [
                'kolom_ids' => [...$ada->pluck('id'), ...$tambah],
                'samarkan_ids' => $ada->filter(fn ($k) => $k->pivot->samarkan)->pluck('id')->values()->all(),
                'catatan' => 'Tambahan data '.Lembar::whereHas('kolom', fn ($q) => $q->whereIn('id', $tambah))->pluck('nama')->implode(', ').' sesuai nota dinas divisi',
            ], [], '10.20.1.5'));
        }
    }

    /**
     * v5: file Excel selain data pegawai. Rekap LHKPN pejabat (satu sheet "LHKPN") untuk periode data
     * pokok terakhir, dibagikan hanya ke Divisi Kepatuhan; pejabat dibatasi lewat Data Pegawai.
     */
    private function lhkpnBulanan(CarbonImmutable $waktu): void
    {
        $pokok = Dataset::pokokTerbaru();
        $periode = CarbonImmutable::parse($pokok->periode)->locale('id');
        mt_srand(2026);
        $baris = DatasetBaris::where('dataset_id', $pokok->id)->where('lembar_id', Lembar::utamaId())
            ->whereRaw("data ->> 'jenjang_main_grp_text' IN ('MANAJEMEN ATAS', 'MANAJEMEN MENENGAH')")
            ->orderBy('nomor_baris')->limit(400)->get(['data'])
            ->map(function (DatasetBaris $b) use ($periode) {
                $sudah = mt_rand(1, 100) <= 82;

                return [
                    $b->data['nip'], $b->data['nama_lengkap'] ?? '', $b->data['posisi'] ?? '', (string) ($periode->year - 1),
                    $sudah ? $periode->subMonths(mt_rand(1, 8))->startOfMonth()->addDays(mt_rand(0, 26))->format('d/m/Y') : '',
                    $sudah ? 'SUDAH LAPOR' : 'BELUM LAPOR',
                    $sudah ? sprintf('LHKPN-%d-%06d', $periode->year - 1, mt_rand(1, 999999)) : '',
                    $sudah ? (string) (mt_rand(4, 120) * 50_000_000) : '',
                ];
            })->all();
        $path = "{$this->folder}/lhkpn-{$periode->format('Y-m')}.xlsx";
        DummyExcel::tulisBanyakSheet($path, [['nama' => 'LHKPN', 'header' => [
            'NIP', 'Nama Lengkap', 'Jabatan', 'Tahun Lapor', 'Tanggal Lapor', 'Status Lapor', 'Nomor LHKPN', 'Total Harta Kekayaan',
        ], 'baris' => $baris]]);
        $judul = 'Rekap LHKPN '.$periode->translatedFormat('F Y');

        $this->pada($waktu->setTime(9, 40), fn () => $this->login($this->admin, '10.20.1.5'));
        $dataset = $this->pada($waktu->setTime(9, 45), fn () => $this->api($this->admin, 'POST', '/dataset',
            ['judul' => $judul, 'periode' => $periode->format('Y-m')],
            ['file' => new UploadedFile($path, $judul.'.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true)],
            '10.20.1.5'));
        $this->pada($waktu->setTime(9, 50), fn () => $this->api($this->admin, 'POST', "/dataset/{$dataset['id']}/impor",
            ['keputusan' => [], 'keputusan_lembar' => [['posisi' => 1, 'aksi' => 'lembar_baru', 'nama' => 'LHKPN']]], [], '10.20.1.5'));
        File::copy($path, $this->keluaran.DIRECTORY_SEPARATOR.$judul.'.xlsx');

        // Klasifikasi kolom baru ditinjau, lalu kolom LHKPN ditambahkan ke paket Divisi Kepatuhan
        $klasifikasi = ['lhkpn__total_harta_kekayaan' => 'sensitif', 'lhkpn__nomor_lhkpn' => 'pribadi', 'lhkpn__nip' => 'pribadi', 'lhkpn__nama_lengkap' => 'pribadi'];
        foreach (MasterKolom::whereHas('lembar', fn ($q) => $q->where('kode', 'lhkpn'))->orderBy('urutan')->get() as $i => $kolom) {
            $this->pada($waktu->setTime(10, 0)->addSeconds(20 * $i), fn () => $this->api($this->admin, 'PUT', "/kolom/{$kolom->id}", [
                'nama' => $kolom->nama, 'klasifikasi' => $klasifikasi[$kolom->kode] ?? 'umum',
            ], [], '10.20.1.5'));
        }
        $yudi = $this->pengguna['yudi.hartono'];
        $akses = PemberianAkses::with('paketKolom.kolom')->where('divisi_id', $yudi->divisi_id)->where('status', 'aktif')->where('mode', 'recurring')->first();
        if ($akses !== null) {
            $ada = $akses->paketKolom->kolom;
            $this->pada($waktu->setTime(10, 20), fn () => $this->api($this->admin, 'PUT', "/pemberian-akses/{$akses->id}/kolom", [
                'kolom_ids' => [...$ada->pluck('id'), ...MasterKolom::whereHas('lembar', fn ($q) => $q->where('kode', 'lhkpn'))->pluck('id')],
                'samarkan_ids' => $ada->filter(fn ($k) => $k->pivot->samarkan)->pluck('id')->values()->all(),
                'catatan' => 'Rekap LHKPN bulanan untuk pemantauan kepatuhan pelaporan pejabat',
            ], [], '10.20.1.5'));
        }
        $this->pada($waktu->setTime(10, 30), fn () => $this->api($this->admin, 'POST', "/dataset/{$dataset['id']}/terbitkan", [], [], '10.20.1.5'));

        $distribusi = Distribusi::where('dataset_id', $dataset['id'])->where('divisi_id', $yudi->divisi_id)->value('id');
        if ($distribusi !== null) {
            $this->unduh($yudi, $distribusi, 'Pemantauan kepatuhan pelaporan LHKPN pejabat periode ini', $waktu->setTime(13, 15), '10.20.5.14');
        }
    }

    // Data bulan berikutnya yang BELUM diunggah: Admin bisa mencoba alur unggah → validasi → terbit sendiri
    private function fileBerikutnya(CarbonImmutable $periode, int $baris, int $bulanKe): void
    {
        $path = $this->tulisExcel($periode, $this->populasi($baris, $bulanKe), 'pegawai-'.$periode->format('Y-m'));
        File::copy($path, $this->keluaran.DIRECTORY_SEPARATOR.'Data Pegawai '.$periode->translatedFormat('F Y').'.xlsx');
    }

    // Ekspor SAP terpotong (±70% baris) diunggah ulang hari ini: gerbang kualitas menahan penerbitan
    private function datasetRevisi(CarbonImmutable $periode, int $baris, int $bulanKe): void
    {
        $nomor = array_slice($this->populasi($baris, $bulanKe), 0, (int) ($baris * 0.7));
        $waktu = $this->sekarang->subMinutes(40);
        $this->unggahImpor($periode, $waktu, $nomor, 'Data Pegawai '.$periode->locale('id')->translatedFormat('F Y').' (revisi)');
    }
}
