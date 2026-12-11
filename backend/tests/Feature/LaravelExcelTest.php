<?php

use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\ToArray;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

// Smoke test pemasangan Laravel Excel (TASK-028). Data dummy, dibuat saat test berjalan.
test('membaca file xlsx kecil dan tidak meninggalkan file sementara', function () {
    $folderTemp = config('excel.temporary_files.local_path');
    expect($folderTemp)->toBe(storage_path('app/private/excel-temp'));
    $sisaSebelum = glob($folderTemp.'/*') ?: [];

    $file = sys_get_temp_dir().'/prism-smoke-'.Str::random(8).'.xlsx';
    $spreadsheet = new Spreadsheet;
    $spreadsheet->getActiveSheet()->fromArray([
        ['NIP', 'Nama Lengkap', 'Organisasi 1'],
        ['9X12345ZZ', 'Pegawai Contoh', 'KANTOR PUSAT'],
        ['9X12346ZZ', 'Pegawai Kedua', 'KANTOR PUSAT'],
    ]);
    (new Xlsx($spreadsheet))->save($file);

    try {
        $sheets = Excel::toArray(new class implements ToArray
        {
            public function array(array $array): void {}
        }, $file);
    } finally {
        unlink($file);
    }

    expect($sheets)->toHaveCount(1)
        ->and($sheets[0][0])->toBe(['NIP', 'Nama Lengkap', 'Organisasi 1'])
        ->and($sheets[0][2])->toBe(['9X12346ZZ', 'Pegawai Kedua', 'KANTOR PUSAT'])
        ->and(glob($folderTemp.'/*') ?: [])->toBe($sisaSebelum);
});
