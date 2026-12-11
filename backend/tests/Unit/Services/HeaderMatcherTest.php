<?php

use App\Services\HeaderMatcher;

test('header yang hanya berbeda spasi, kapital, atau karakter tersembunyi dianggap sama (TEST-039, BR-021)', function (string $header) {
    expect(HeaderMatcher::normalisasi($header))->toBe('tgl lahir');
})->with([
    'persis' => 'tgl lahir',
    'huruf besar' => 'TGL LAHIR',
    'spasi ganda' => 'TGL  LAHIR',
    'spasi di ujung' => "  Tgl Lahir \t",
    'tab di tengah' => "Tgl\tLahir",
    'baris baru dari sel Excel' => "Tgl\nLahir",
    'spasi tak terputus (NBSP)' => "Tgl\u{00A0}Lahir",
    'BOM di awal file' => "\u{FEFF}Tgl Lahir",
    'karakter zero-width' => "Tgl\u{200B} Lahir",
]);

test('tanda baca tetap dibedakan agar tidak ada pencocokan yang menebak', function () {
    expect(HeaderMatcher::normalisasi('No. KTP'))->not->toBe(HeaderMatcher::normalisasi('No KTP'))
        ->and(HeaderMatcher::normalisasi('Org.unit'))->toBe('org.unit');
});

test('huruf beraksen tetap utuh saat dijadikan huruf kecil', function () {
    expect(HeaderMatcher::normalisasi('ÉTAT Civil'))->toBe('état civil');
});
