<?php

use App\Models\Dataset;
use App\Models\Distribusi;
use App\Models\PernyataanTemplate;
use App\Models\PernyataanUnduhan;
use App\Models\User;
use Database\Seeders\PernyataanTemplateSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

function templateV1(): PernyataanTemplate
{
    test()->seed(PernyataanTemplateSeeder::class);

    return PernyataanTemplate::sole();
}

// Bukti unduhan PIC yang lengkap; $atribut menimpa nilai default
function buktiUnduhan(array $atribut = []): PernyataanUnduhan
{
    $distribusi = Distribusi::factory()->create();
    $template = PernyataanTemplate::aktif() ?? templateV1();

    return PernyataanUnduhan::create([
        'distribusi_id' => $distribusi->id,
        'user_id' => User::factory()->create(['divisi_id' => $distribusi->divisi_id])->id,
        'peran_pengunduh' => 'pic_divisi',
        'divisi_id' => $distribusi->divisi_id,
        'divisi_nama' => 'DIVISI KOMUNIKASI KORPORAT',
        'dataset_id' => $distribusi->dataset_id,
        'paket_kolom_id' => $distribusi->paket_kolom_id,
        'pernyataan_template_id' => $template->id,
        'pernyataan_versi' => $template->versi,
        'bahasa' => 'id',
        'setuju' => true,
        'tujuan_penggunaan' => 'Rekap jumlah pegawai per unit untuk laporan bulanan',
        'kolom_diunduh' => [['kode' => 'nip', 'nama' => 'NIP']],
        'jumlah_baris' => 3000,
        'nama_file' => 'PRISM_2026-10_divisi-komunikasi_20261105T0930.xlsx',
        'hash_file' => str_repeat('a', 64),
        'ip_address' => '127.0.0.1',
        'user_agent' => 'Pest',
        ...$atribut,
    ]);
}

describe('template pernyataan (FR-062)', function () {
    test('seed membuat versi 1 aktif dengan teks Lampiran C, dan aman dijalankan ulang (TEST-099, AC-062-1)', function () {
        $template = templateV1();
        $this->seed(PernyataanTemplateSeeder::class);

        expect(PernyataanTemplate::count())->toBe(1)
            ->and($template->versi)->toBe(1)
            ->and($template->is_active)->toBeTrue()
            ->and($template->dibuat_oleh)->toBeNull()
            ->and($template->isi('id'))->toStartWith('Saya menyatakan bahwa data yang diunduh hanya akan digunakan sesuai keperluan')
            ->and($template->isi('id'))->toEndWith('ketentuan yang berlaku di PT PLN (Persero).')
            ->and($template->isi('en'))->toStartWith('I declare that the downloaded data')
            ->and(mb_strlen($template->isi_id))->toBeGreaterThanOrEqual(100)
            ->and(PernyataanTemplate::aktif()->is($template))->toBeTrue();
    });

    test('seed tidak menambah versi bila Admin sudah membuat versi lain', function () {
        $v1 = templateV1();
        $v1->update(['is_active' => false]);
        PernyataanTemplate::create(['versi' => 2, 'isi_id' => str_repeat('x', 100), 'isi_en' => str_repeat('y', 100), 'is_active' => true]);

        $this->seed(PernyataanTemplateSeeder::class);

        expect(PernyataanTemplate::count())->toBe(2)->and(PernyataanTemplate::aktif()->versi)->toBe(2);
    });

    test('isi template tidak bisa diubah lewat model; hanya boleh dinonaktifkan', function () {
        $template = templateV1();

        expect($template->update(['isi_id' => 'Teks lain yang tidak boleh menggantikan teks lama'.str_repeat('.', 60)]))->toBeFalse()
            ->and($template->fresh()->isi_id)->toBe(PernyataanTemplateSeeder::ISI_ID)
            ->and($template->fresh()->delete())->toBeFalse()
            ->and($template->fresh()->update(['is_active' => false]))->toBeTrue()
            // Versi lama tidak bisa diaktifkan kembali
            ->and($template->fresh()->update(['is_active' => true]))->toBeFalse();
    });

    test('database menolak perubahan isi, pengaktifan ulang, penghapusan, dan dua template aktif (BR-057)', function (Closure $aksi, string $pesan) {
        templateV1();

        expect(fn () => DB::transaction($aksi))->toThrow(QueryException::class, $pesan);
    })->with([
        'ubah isi' => [fn () => DB::table('pernyataan_template')->update(['isi_id' => 'diubah']), 'tidak dapat diubah'],
        'ubah versi' => [fn () => DB::table('pernyataan_template')->update(['versi' => 9]), 'tidak dapat diubah'],
        'aktifkan kembali' => [function () {
            DB::table('pernyataan_template')->update(['is_active' => false]);
            DB::table('pernyataan_template')->update(['is_active' => true]);
        }, 'tidak dapat diubah'],
        'hapus' => [fn () => DB::table('pernyataan_template')->delete(), 'append-only'],
        'truncate' => [fn () => DB::statement('TRUNCATE pernyataan_template CASCADE'), 'append-only'],
        'dua aktif' => [fn () => PernyataanTemplate::create([
            'versi' => 2, 'isi_id' => str_repeat('x', 100), 'isi_en' => str_repeat('y', 100), 'is_active' => true,
        ]), 'pernyataan_template_satu_aktif'],
        'versi ganda' => [fn () => PernyataanTemplate::create([
            'versi' => 1, 'isi_id' => str_repeat('x', 100), 'isi_en' => str_repeat('y', 100),
        ]), 'pernyataan_template_versi_unique'],
    ]);
});

describe('bukti unduhan (BR-056)', function () {
    test('tersimpan dengan cast & relasi', function () {
        $bukti = buktiUnduhan()->fresh(['distribusi', 'dataset', 'template', 'user']);

        expect($bukti->kolom_diunduh)->toBe([['kode' => 'nip', 'nama' => 'NIP']])
            ->and($bukti->setuju)->toBeTrue()
            ->and($bukti->template->versi)->toBe(1)
            ->and($bukti->dataset)->toBeInstanceOf(Dataset::class)
            ->and($bukti->created_at)->not->toBeNull();
    });

    test('tidak bisa diubah atau dihapus lewat model', function () {
        $bukti = buktiUnduhan();

        expect($bukti->update(['tujuan_penggunaan' => 'Tujuan yang diganti setelah unduh']))->toBeFalse()
            ->and($bukti->delete())->toBeFalse()
            ->and(PernyataanUnduhan::count())->toBe(1);
    });

    test('database menolak UPDATE, DELETE, dan TRUNCATE (TEST-113)', function (Closure $aksi) {
        buktiUnduhan();

        expect(fn () => DB::transaction($aksi))->toThrow(QueryException::class, 'append-only');
    })->with([
        'update' => [fn () => DB::table('pernyataan_unduhan')->update(['tujuan_penggunaan' => 'Tujuan diganti diam-diam oleh orang'])],
        'delete' => [fn () => DB::table('pernyataan_unduhan')->delete()],
        'truncate' => [fn () => DB::statement('TRUNCATE pernyataan_unduhan')],
    ]);

    test('database menolak bukti yang tidak sah', function (array $atribut, string $constraint) {
        expect(fn () => DB::transaction(fn () => buktiUnduhan($atribut)))->toThrow(QueryException::class, $constraint);
    })->with([
        'tidak setuju' => [['setuju' => false], 'pernyataan_unduhan_setuju_check'],
        'tujuan terlalu pendek' => [['tujuan_penggunaan' => 'untuk laporan'], 'pernyataan_unduhan_tujuan_check'],
        'tujuan terlalu panjang' => [['tujuan_penggunaan' => str_repeat('a', 501)], 'pernyataan_unduhan_tujuan_check'],
        'bahasa tidak dikenal' => [['bahasa' => 'fr'], 'pernyataan_unduhan_bahasa_check'],
        'peran tidak dikenal' => [['peran_pengunduh' => 'admin_hr'], 'pernyataan_unduhan_peran_check'],
        'PIC tanpa distribusi' => [['distribusi_id' => null], 'pernyataan_unduhan_pic_check'],
        'PIC tanpa divisi' => [['divisi_id' => null, 'divisi_nama' => null], 'pernyataan_unduhan_pic_check'],
        'PIC tanpa paket' => [['paket_kolom_id' => null], 'pernyataan_unduhan_pic_check'],
    ]);

    test('bukti Pimpinan boleh tanpa distribusi, divisi, dan paket (disiapkan untuk FR-065)', function () {
        $bukti = buktiUnduhan([
            'peran_pengunduh' => 'pimpinan', 'distribusi_id' => null, 'divisi_id' => null, 'divisi_nama' => null, 'paket_kolom_id' => null,
        ]);

        expect($bukti->fresh()->peran_pengunduh)->toBe('pimpinan');
    });

    test('bukti lama tetap menunjuk versi pernyataan yang disetujui saat itu (AC-062-2)', function () {
        $bukti = buktiUnduhan();
        $v1 = PernyataanTemplate::aktif();
        $v1->update(['is_active' => false]);
        PernyataanTemplate::create(['versi' => 2, 'isi_id' => str_repeat('x', 100), 'isi_en' => str_repeat('y', 100), 'is_active' => true]);

        expect($bukti->fresh()->template->is($v1))->toBeTrue()
            ->and($bukti->fresh()->pernyataan_versi)->toBe(1);
    });
});
