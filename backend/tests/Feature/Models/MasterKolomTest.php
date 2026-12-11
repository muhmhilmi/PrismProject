<?php

use App\Models\MasterKolom;
use App\Models\MasterKolomAlias;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

test('kode kolom dibuat dari nama dalam format snake_case (BR-020)', function (string $nama, string $kode) {
    expect(MasterKolom::kodeUnikDari($nama))->toBe($kode);
})->with([
    ['Birth date', 'birth_date'],
    ['NIP', 'nip'],
    ['Jenjang - Main Grp ID', 'jenjang_main_grp_id'],
    ['No. Rekening Bank Payroll', 'no_rekening_bank_payroll'],
    ['Region (State, Province, Count', 'region_state_province_count'],
    ['2nd address line', '2nd_address_line'],
    ['Tanggal Pegawai Tetap', 'tanggal_pegawai_tetap'],
    'hanya simbol' => ['#', 'kolom'],
]);

test('kode yang sudah dipakai diberi akhiran _2, _3, dan seterusnya', function () {
    MasterKolom::factory()->create(['nama' => 'Kota', 'kode' => 'kota']);
    MasterKolom::factory()->create(['nama' => 'Kota (2)', 'kode' => 'kota_2']);

    expect(MasterKolom::kodeUnikDari('KOTA'))->toBe('kota_3');
});

test('alias menyimpan bentuk normal secara otomatis dan menolak nama yang sama setelah normalisasi (BR-021)', function () {
    $kolom = MasterKolom::factory()->create();
    $alias = MasterKolomAlias::create(['master_kolom_id' => $kolom->id, 'nama' => 'Birth date', 'sumber' => 'seed']);

    expect($alias->nama_normal)->toBe('birth date');

    $kolomLain = MasterKolom::factory()->create();
    expect(fn () => DB::transaction(fn () => MasterKolomAlias::create([
        'master_kolom_id' => $kolomLain->id,
        'nama' => '  BIRTH   DATE ',
    ])))->toThrow(QueryException::class, 'master_kolom_alias_lembar_id_nama_normal_unique');
});

test('database menolak data Master Kolom yang tidak sah', function (Closure $simpan, string $constraint) {
    expect(fn () => DB::transaction($simpan))->toThrow(QueryException::class, $constraint);
})->with([
    'klasifikasi tidak dikenal' => [fn () => MasterKolom::factory()->create(['klasifikasi' => 'rahasia']), 'master_kolom_klasifikasi_check'],
    'tipe data tidak dikenal' => [fn () => MasterKolom::factory()->create(['tipe_data' => 'json']), 'master_kolom_tipe_data_check'],
    'kode bukan snake_case' => [fn () => MasterKolom::factory()->create(['kode' => 'Kode-Salah']), 'master_kolom_kode_format'],
    'urutan nol' => [fn () => MasterKolom::factory()->create(['urutan' => 0]), 'master_kolom_urutan_check'],
    'dua kolom kunci' => [fn () => MasterKolom::factory()->count(2)->create(['is_kunci' => true]), 'master_kolom_satu_kunci'],
    'sumber alias tidak dikenal' => [fn () => MasterKolomAlias::create([
        'master_kolom_id' => MasterKolom::factory()->create()->id, 'nama' => 'X', 'sumber' => 'tebakan',
    ]), 'master_kolom_alias_sumber_check'],
]);

test('kolom baru tanpa klasifikasi tersimpan sebagai sensitif (BR-023)', function () {
    $id = DB::table('master_kolom')->insertGetId(['kode' => 'kolom_baru', 'nama' => 'Kolom Baru', 'urutan' => 1]);

    expect(DB::table('master_kolom')->where('id', $id)->value('klasifikasi'))->toBe('sensitif');
});
