<?php

use App\Exceptions\BusinessRuleException;
use App\Models\MasterKolom;
use App\Models\MasterKolomAlias;
use App\Services\HasilPencocokanHeader;
use App\Services\HeaderMatcher;
use Database\Seeders\MasterKolomSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(fn () => $this->seed(MasterKolomSeeder::class));

function cocokkan(array $header): HasilPencocokanHeader
{
    return app(HeaderMatcher::class)->cocokkan($header);
}

// kode Master Kolom per posisi (null bila belum dikenal)
function kodePemetaan(HasilPencocokanHeader $hasil): array
{
    return array_map(fn (array $p) => $p['master_kolom']?->kode, $hasil->pemetaan);
}

function galatDari(HasilPencocokanHeader $hasil): ?BusinessRuleException
{
    try {
        $hasil->pastikanSah();
    } catch (BusinessRuleException $e) {
        return $e;
    }

    return null;
}

test('file sesuai seed: 132 kolom dikenal, tidak ada yang hilang, dengan query tetap (AC-040-1)', function () {
    $header = MasterKolom::orderBy('urutan')->pluck('nama')->all();

    DB::enableQueryLog();
    $hasil = cocokkan($header);

    expect(DB::getQueryLog())->toHaveCount(4) // lembar utama, alias, kolomnya, kolom hilang
        ->and($hasil->jumlahPerStatus())->toBe(['dikenal' => 132, 'baru' => 0, 'nonaktif' => 0])
        ->and($hasil->kolomHilang)->toBeEmpty()
        ->and($hasil->duplikat)->toBe([])
        ->and($hasil->adaNip)->toBeTrue()
        ->and(galatDari($hasil))->toBeNull()
        ->and($hasil->pemetaan[1])->toMatchArray(['posisi' => 2, 'header_asli' => 'NIP', 'status_pemetaan' => 'dikenal']);
});

test('header dengan spasi, baris baru, NBSP, BOM, dan beda huruf tetap dikenali (EC-21)', function () {
    $hasil = cocokkan(['  nip ', "Nama\nLengkap", "Birth\u{00A0}date", "\u{FEFF}KOTA", 'Org.Unit']);

    expect(kodePemetaan($hasil))->toBe(['nip', 'nama_lengkap', 'birth_date', 'kota', 'orgunit'])
        ->and(array_column($hasil->pemetaan, 'header_asli'))->toBe(['  nip ', "Nama\nLengkap", "Birth\u{00A0}date", "\u{FEFF}KOTA", 'Org.Unit']);
});

test('header yang terpotong di sumber dicocokkan apa adanya (EC-22)', function () {
    $hasil = cocokkan(['NIP', 'Region (State, Province, Count']);

    expect($hasil->pemetaan[1]['status_pemetaan'])->toBe('dikenal')
        ->and($hasil->pemetaan[1]['master_kolom']->kode)->toBe('region_state_province_count');
});

test('header tak dikenal berstatus baru, termasuk yang hanya beda tanda baca (AC-040-2, BR-021)', function () {
    $hasil = cocokkan(['NIP', 'Kolom Baru X', 'No. KTP', 2026]);

    expect(array_column($hasil->pemetaan, 'status_pemetaan'))->toBe(['dikenal', 'baru', 'baru', 'baru'])
        ->and(kodePemetaan($hasil))->toBe(['nip', null, null, null])
        ->and($hasil->pemetaan[3]['header_asli'])->toBe('2026');
});

test('nama lama (alias) dikenali sebagai kolomnya', function () {
    $lahir = MasterKolom::where('kode', 'birth_date')->sole();
    MasterKolomAlias::create(['master_kolom_id' => $lahir->id, 'nama' => 'Tgl Lahir', 'sumber' => 'rename']);

    expect(kodePemetaan(cocokkan(['NIP', 'tgl lahir'])))->toBe(['nip', 'birth_date']);
});

test('kolom nonaktif berstatus nonaktif dan tidak dihitung hilang; kolom aktif yang tidak ada dihitung hilang (BR-024, AC-040-3)', function () {
    MasterKolom::where('kode', 'agama')->update(['is_active' => false]);
    $header = MasterKolom::where('kode', '!=', 'golongan_darah')->orderBy('urutan')->pluck('nama')->all();

    $hasil = cocokkan($header);
    $agama = collect($hasil->pemetaan)->firstWhere('header_asli', 'Agama');

    expect($agama['status_pemetaan'])->toBe('nonaktif')
        ->and($agama['master_kolom']->kode)->toBe('agama')
        ->and($hasil->jumlahPerStatus())->toBe(['dikenal' => 130, 'nonaktif' => 1, 'baru' => 0])
        ->and($hasil->kolomHilang->pluck('kode')->all())->toBe(['golongan_darah']);

    // File tanpa kolom nonaktif: tidak dianggap hilang
    expect(cocokkan(['NIP'])->kolomHilang->pluck('kode'))->not->toContain('agama')->toContain('nama_lengkap');
});

test('kolom hilang urut posisi di file', function () {
    $hasil = cocokkan(['NIP']);

    expect($hasil->kolomHilang->pluck('kode')->take(3)->all())->toBe(['personel_number', 'nama_lengkap', 'cocd'])
        ->and($hasil->kolomHilang)->toHaveCount(131);
});

describe('header duplikat (BR-036)', function () {
    test('header sama setelah normalisasi ditolak, dengan huruf kolom seperti di Excel (AC-040-4)', function () {
        $hasil = cocokkan(['NIP', 'Nama Lengkap', 'nip ', 'Kolom X', 'KOLOM  X']);

        expect($hasil->duplikat)->toBe([
            [['posisi' => 1, 'header_asli' => 'NIP'], ['posisi' => 3, 'header_asli' => 'nip ']],
            [['posisi' => 4, 'header_asli' => 'Kolom X'], ['posisi' => 5, 'header_asli' => 'KOLOM  X']],
        ]);

        $galat = galatDari($hasil);
        expect($galat->kode)->toBe('HEADER_DUPLIKAT')
            ->and($galat->status)->toBe(422)
            ->and($galat->extra['errors']['file'])->toBe([
                'Header duplikat: NIP, nip (kolom A, C)',
                'Header duplikat: Kolom X, KOLOM  X (kolom D, E)',
            ]);
    });

    test('nama resmi dan nama lama yang menunjuk kolom yang sama juga duplikat (EC-23)', function () {
        $lahir = MasterKolom::where('kode', 'birth_date')->sole();
        MasterKolomAlias::create(['master_kolom_id' => $lahir->id, 'nama' => 'Tgl Lahir', 'sumber' => 'rename']);

        $galat = galatDari(cocokkan(['NIP', 'Birth date', 'Tgl Lahir']));

        expect($galat->kode)->toBe('HEADER_DUPLIKAT')
            ->and($galat->extra['errors']['file'])->toBe(['Header duplikat: Birth date, Tgl Lahir (kolom B, C)']);
    });

    test('duplikat diperiksa lebih dulu daripada NIP', function () {
        expect(galatDari(cocokkan(['Kota', 'kota']))->kode)->toBe('HEADER_DUPLIKAT');
    });
});

describe('kolom NIP wajib ada (BR-037)', function () {
    test('file tanpa NIP ditolak (AC-040-6)', function () {
        $hasil = cocokkan(['Nama Lengkap', 'Kota']);

        $galat = galatDari($hasil);
        expect($hasil->adaNip)->toBeFalse()
            ->and($galat->kode)->toBe('KOLOM_NIP_TIDAK_ADA')
            ->and($galat->status)->toBe(422)
            ->and($galat->getMessage())->toContain('tidak memiliki kolom NIP');
    });

    test('NIP lewat nama lainnya diterima', function () {
        $nip = MasterKolom::where('kode', 'nip')->sole();
        MasterKolomAlias::create(['master_kolom_id' => $nip->id, 'nama' => 'Nomor Induk Pegawai', 'sumber' => 'manual']);

        expect(galatDari(cocokkan(['Nomor Induk Pegawai', 'Kota'])))->toBeNull();
    });

    test('kolom berkode mirip tetapi bukan kolom kunci tidak dianggap NIP', function () {
        $palsu = MasterKolom::factory()->create(['kode' => 'nip_lama', 'nama' => 'NIP Lama']);
        MasterKolomAlias::create(['master_kolom_id' => $palsu->id, 'nama' => 'NIP Lama', 'sumber' => 'manual']);

        expect(cocokkan(['NIP Lama'])->adaNip)->toBeFalse();
    });
});

test('header kosong dilaporkan posisinya dan tidak ikut dipetakan (BR-035)', function () {
    $hasil = cocokkan([null, '', 'NIP', '   ', "\u{00A0}", 'Kota']);

    expect($hasil->headerKosong)->toBe([1, 2, 4, 5])
        ->and(array_column($hasil->pemetaan, 'posisi'))->toBe([3, 6])
        ->and($hasil->duplikat)->toBe([]);
});
