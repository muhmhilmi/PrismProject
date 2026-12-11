<?php

use App\Models\Distribusi;
use App\Models\MasterKolom;
use App\Models\PernyataanTemplate;
use App\Models\PernyataanUnduhan;
use App\Models\User;
use Database\Seeders\PernyataanTemplateSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

// Skema final paket kolom: aturan yang ditegakkan database harus benar-benar terpasang,
// bukan hanya tertulis di kode. Perilakunya diuji di PemberianAksesDistribusiTest.

function definisiIndeks(string $nama): string
{
    return (string) DB::table('pg_indexes')->whereRaw('schemaname = current_schema()')->where('indexname', $nama)->value('indexdef');
}

function triggerTabel(string $tabel): array
{
    return collect(DB::select('SELECT tgname FROM pg_trigger WHERE NOT tgisinternal AND tgrelid = ?::regclass ORDER BY tgname', [$tabel]))->pluck('tgname')->all();
}

function buktiSkema(array $atribut = []): PernyataanUnduhan
{
    test()->seed(PernyataanTemplateSeeder::class);
    $distribusi = Distribusi::factory()->create();
    $template = PernyataanTemplate::aktif();

    return PernyataanUnduhan::create([
        'distribusi_id' => $distribusi->id,
        'user_id' => User::factory()->create(['divisi_id' => $distribusi->divisi_id])->id,
        'peran_pengunduh' => 'pic_divisi',
        'divisi_id' => $distribusi->divisi_id,
        'divisi_nama' => 'DIVISI KOMUNIKASI',
        'dataset_id' => $distribusi->dataset_id,
        'paket_kolom_id' => $distribusi->paket_kolom_id,
        'pernyataan_template_id' => $template->id,
        'pernyataan_versi' => $template->versi,
        'bahasa' => 'id',
        'setuju' => true,
        'tujuan_penggunaan' => 'Rekap jumlah pegawai per unit untuk laporan bulanan',
        'kolom_diunduh' => [['kode' => 'nip', 'nama' => 'NIP']],
        'jumlah_baris' => 10,
        'nama_file' => 'PRISM.xlsx',
        'hash_file' => str_repeat('a', 64),
        'ip_address' => '127.0.0.1',
        ...$atribut,
    ]);
}

test('indeks unik akses divisi terpasang dengan kolom & syarat yang benar', function (string $indeks, array $potongan) {
    $definisi = definisiIndeks($indeks);

    expect($definisi)->toContain('UNIQUE');
    foreach ($potongan as $bagian) {
        expect($definisi)->toContain($bagian);
    }
})->with([
    'satu paket satu akses' => ['pemberian_akses_paket_kolom_unik', ['(paket_kolom_id)']],
    '1 recurring aktif per divisi' => ['pemberian_akses_recurring_aktif_unik', ['(divisi_id)', "'recurring'", "'aktif'"]],
    '1 distribusi aktif per dataset per divisi' => ['distribusi_aktif_unik', ['(dataset_id, divisi_id)', "'aktif'"]],
]);

test('trigger append-only terpasang di tabel bukti & audit', function (string $tabel, array $trigger) {
    expect(triggerTabel($tabel))->toBe($trigger);
})->with([
    'audit log' => ['audit_logs', ['audit_logs_tolak_truncate', 'audit_logs_tolak_ubah']],
    'bukti unduhan' => ['pernyataan_unduhan', ['pernyataan_unduhan_tolak_truncate', 'pernyataan_unduhan_tolak_ubah']],
    'template pernyataan' => ['pernyataan_template', ['pernyataan_template_tolak_hapus', 'pernyataan_template_tolak_truncate', 'pernyataan_template_tolak_ubah']],
]);

test('bukti unduhan tidak bisa diubah atau dihapus', function () {
    $bukti = buktiSkema();

    expect(fn () => DB::transaction(fn () => DB::table('pernyataan_unduhan')->where('id', $bukti->id)->update(['jumlah_baris' => 1])))
        ->toThrow(QueryException::class, 'append-only')
        ->and(fn () => DB::transaction(fn () => DB::table('pernyataan_unduhan')->where('id', $bukti->id)->delete()))
        ->toThrow(QueryException::class, 'append-only');

    expect(DB::table('pernyataan_unduhan')->where('id', $bukti->id)->value('jumlah_baris'))->toBe(10);
});

test('constraint paket kolom ditegakkan', function (Closure $simpan, string $constraint) {
    expect(fn () => DB::transaction($simpan))->toThrow(QueryException::class, $constraint);
})->with([
    'isi paket harus menunjuk paket yang ada' => [
        fn () => DB::table('paket_kolom_isi')->insert(['paket_kolom_id' => '01a1be7f-8c5c-7138-821f-3d49331c2b84', 'master_kolom_id' => MasterKolom::factory()->create()->id]),
        'paket_kolom_isi_paket_kolom_id_foreign',
    ],
    'bukti unduhan PIC wajib menyebut paket' => [fn () => buktiSkema(['paket_kolom_id' => null]), 'pernyataan_unduhan_pic_check'],
]);

test('tidak ada objek database yang memakai istilah lama', function () {
    $sisa = [
        ...DB::table('pg_constraint')->whereRaw('connamespace = to_regnamespace(current_schema())')->where('conname', 'ilike', '%profil%')->pluck('conname')->all(),
        ...DB::table('pg_indexes')->whereRaw('schemaname = current_schema()')->where('indexname', 'ilike', '%profil%')->pluck('indexname')->all(),
        ...DB::table('information_schema.columns')->whereRaw('table_schema = current_schema()')->where('column_name', 'ilike', '%profil%')->pluck('column_name')->all(),
        ...DB::table('information_schema.tables')->whereRaw('table_schema = current_schema()')->where('table_name', 'ilike', '%profil%')->pluck('table_name')->all(),
    ];

    expect($sisa)->toBe([]);
});
