<?php

use App\Models\AuditLog;
use App\Models\Distribusi;
use App\Models\PemberianAkses;
use App\Models\User;
use App\Services\DistribusiService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

beforeEach(function () {
    Carbon::setTestNow('2026-11-05 03:00:00');
});

// Masa berlaku 7 hari yang berakhir $menit menit lalu
function berakhir(int $menit): array
{
    return ['tersedia_pada' => now()->subDays(7)->subMinutes($menit), 'berlaku_sampai' => now()->subMinutes($menit)];
}

test('distribusi yang lewat masa berlaku → kedaluwarsa dengan audit aktor system (TEST-105, AC-070-1)', function () {
    $lewat = Distribusi::factory()->create(berakhir(1));
    $masihBerlaku = Distribusi::factory()->create(['berlaku_sampai' => now()->addMinute()]);
    $dicabut = Distribusi::factory()->lewatWaktu()->dicabut()->create();
    Log::spy();

    $this->artisan('prism:kedaluwarsakan-akses')
        ->expectsOutput('1 distribusi kedaluwarsa, 0 pemberian sekali selesai.')
        ->assertSuccessful();

    $lewat->refresh();
    expect($lewat->status)->toBe('kedaluwarsa')
        ->and($lewat->status_berubah_pada->equalTo(now()))->toBeTrue()
        ->and($masihBerlaku->fresh()->status)->toBe('aktif')
        ->and($dicabut->fresh()->status)->toBe('dicabut');

    $audit = AuditLog::where('action', 'distribusi_kedaluwarsa')->sole();
    expect($audit->user_id)->toBeNull()
        ->and($audit->ip_address)->toBeNull()
        ->and($audit->object_id)->toBe($lewat->id)
        ->and($audit->metadata)->toBe([
            'aktor' => 'system',
            'divisi_id' => $lewat->divisi_id,
            'divisi' => $lewat->divisi->nama,
            'dataset_id' => $lewat->dataset_id,
            'berlaku_sampai' => $lewat->berlaku_sampai->toIso8601String(),
        ]);
    Log::shouldHaveReceived('notice')->with('prism:kedaluwarsakan-akses selesai', ['distribusi_kedaluwarsa' => 1, 'pemberian_selesai' => 0]);
});

test('dijalankan dua kali tidak membuat audit ganda (TEST-106, AC-070-2)', function () {
    $pemberian = PemberianAkses::factory()->sekali()->create();
    Distribusi::factory()->for($pemberian)->create(['dataset_id' => $pemberian->dataset_id, ...berakhir(60)]);

    $this->artisan('prism:kedaluwarsakan-akses')->assertSuccessful();
    $this->artisan('prism:kedaluwarsakan-akses')
        ->expectsOutput('0 distribusi kedaluwarsa, 0 pemberian sekali selesai.')
        ->assertSuccessful();

    expect(AuditLog::where('action', 'distribusi_kedaluwarsa')->count())->toBe(1)
        ->and(AuditLog::where('action', 'akses_selesai')->count())->toBe(1);
});

test('pemberian sekali yang distribusinya sudah tidak aktif → selesai; lainnya tidak berubah (TEST-107, AC-070-3)', function () {
    $sekaliLewat = PemberianAkses::factory()->sekali()->create();
    Distribusi::factory()->for($sekaliLewat)->create(['dataset_id' => $sekaliLewat->dataset_id, ...berakhir(1)]);
    $sekaliBerlaku = PemberianAkses::factory()->sekali()->create();
    Distribusi::factory()->for($sekaliBerlaku)->create(['dataset_id' => $sekaliBerlaku->dataset_id]);
    $sekaliTanpaDistribusi = PemberianAkses::factory()->sekali()->create();
    // Recurring tidak pernah selesai, hanya dicabut (13.2)
    $recurring = PemberianAkses::factory()->create();
    Distribusi::factory()->for($recurring)->kedaluwarsa()->create();

    $this->artisan('prism:kedaluwarsakan-akses')
        ->expectsOutput('1 distribusi kedaluwarsa, 1 pemberian sekali selesai.')
        ->assertSuccessful();

    expect($sekaliLewat->fresh()->status)->toBe('selesai')
        ->and($sekaliBerlaku->fresh()->status)->toBe('aktif')
        ->and($sekaliTanpaDistribusi->fresh()->status)->toBe('aktif')
        ->and($recurring->fresh()->status)->toBe('aktif');

    $audit = AuditLog::where('action', 'akses_selesai')->sole();
    expect($audit->object_id)->toBe($sekaliLewat->id)
        ->and($audit->user_id)->toBeNull()
        ->and($audit->metadata)->toBe([
            'aktor' => 'system',
            'divisi_id' => $sekaliLewat->divisi_id,
            'divisi' => $sekaliLewat->divisi->nama,
            'paket_kolom_id' => $sekaliLewat->paket_kolom_id,
            'mode' => 'sekali',
            'dataset_id' => $sekaliLewat->dataset_id,
        ]);
});

test('diproses per batch sampai habis', function () {
    Distribusi::factory()->count(5)->create([...berakhir(1)]);

    expect(app(DistribusiService::class)->kedaluwarsakan(batch: 2))->toBe(5)
        ->and(Distribusi::where('status', 'aktif')->count())->toBe(0)
        ->and(AuditLog::where('action', 'distribusi_kedaluwarsa')->count())->toBe(5);
});

test('kedaluwarsa yang ditemukan saat Admin mencabut juga dicatat sebagai aktor system (AC-005-3)', function () {
    $admin = User::factory()->adminHr()->create();
    $this->actingAs($admin);
    $pemberian = PemberianAkses::factory()->create();
    $lewat = Distribusi::factory()->for($pemberian)->lewatWaktu()->create();

    $this->postJson("/api/pemberian-akses/{$pemberian->id}/cabut", ['alasan' => 'Divisi sudah tidak membutuhkan data ini.'])->assertOk();

    $audit = AuditLog::where('action', 'distribusi_kedaluwarsa')->sole();
    expect($audit->object_id)->toBe($lewat->id)
        ->and($audit->user_id)->toBeNull()
        ->and(AuditLog::where('action', 'akses_dicabut')->sole()->user_id)->toBe($admin->id);
});

test('terjadwal tiap jam tanpa tumpang tindih (TEST-108, AC-070-4)', function () {
    $jadwal = collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains($event->command ?? '', 'prism:kedaluwarsakan-akses'));

    expect($jadwal)->not->toBeNull()
        ->and($jadwal->expression)->toBe('0 * * * *')
        ->and($jadwal->withoutOverlapping)->toBeTrue();
});
