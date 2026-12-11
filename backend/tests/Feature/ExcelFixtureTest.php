<?php

use Database\Seeders\MasterKolomSeeder;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Support\ExcelFixture;

test('menulis kasus khusus persis: header duplikat, NIP berawalan 0, serial tanggal, sel kosong', function () {
    $path = ExcelFixture::buat(['NIP', 'NIP', 'Birth date'], [['00123', '00123', 32874], ['00124', null, '01/01/1990']]);

    $sheet = IOFactory::load($path)->getActiveSheet();
    expect($sheet->toArray(null, false, false, false))->toBe([
        ['NIP', 'NIP', 'Birth date'],
        ['00123', '00123', 32874],
        ['00124', null, '01/01/1990'],
    ])
        ->and($sheet->getCell('A2')->getDataType())->toBe(DataType::TYPE_STRING)
        ->and($sheet->getCell('C2')->getDataType())->toBe(DataType::TYPE_NUMERIC);
});

test('unggahan meniru file dari browser dan semua file fixture dihapus setelah test', function () {
    $file = ExcelFixture::unggahan(['NIP'], [['9X00001ZZ']], 'pegawai-september.xlsx');
    $lain = ExcelFixture::buat(['NIP']);

    expect($file)->toBeInstanceOf(UploadedFile::class)
        ->and($file->getClientOriginalName())->toBe('pegawai-september.xlsx')
        ->and($file->getClientOriginalExtension())->toBe('xlsx')
        ->and($file->getMimeType())->toBe('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    ExcelFixture::hapusSemua();

    expect(is_file($file->getPathname()))->toBeFalse()
        ->and(is_file($lain))->toBeFalse();
});

test('pegawai() mengambil header dari Master Kolom aktif, bisa tanpa kolom tertentu', function () {
    $this->seed(MasterKolomSeeder::class);

    [$header, $baris] = ExcelFixture::pegawai(3, tanpaKode: ['nip']);

    expect($header)->toHaveCount(131)->not->toContain('NIP')
        ->and($header[0])->toBe('Personel Number')
        ->and($baris)->toHaveCount(3)
        ->and($baris[0])->toHaveCount(131);
});
