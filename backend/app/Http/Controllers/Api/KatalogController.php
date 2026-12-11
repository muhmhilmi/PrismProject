<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Dataset;
use App\Models\Lembar;
use App\Models\MasterKolom;
use App\Models\PemberianAkses;
use App\Services\FilterBaris;
use Illuminate\Http\Request;

/**
 * Katalog Data Divisi untuk PIC (FR-150): kewenangan divisi saat ini (kolom beserta artinya,
 * kolom tersamar, cakupan baris) dan kesegaran data — tanpa satu pun nilai data pegawai.
 * v4: kolom di luar kewenangan divisi tidak lagi ditampilkan; struktur data adalah rahasia
 * perusahaan, jadi PIC hanya mengetahui kolom yang memang dibagikan kepadanya.
 */
class KatalogController extends Controller
{
    public function index(Request $request)
    {
        $divisiId = $request->user()->divisi_id;
        $nama = MasterKolom::pluck('nama', 'kode')->all();
        // v3: setiap kolom menyebut jenis datanya (sheet) agar PIC tahu letaknya di file
        $lembar = Lembar::pluck('nama', 'id');

        $akses = PemberianAkses::with(['dataset:id,judul,periode', 'distribusiAktif', 'paketKolom'])
            ->where('divisi_id', $divisiId)->where('status', 'aktif')
            ->orderByDesc('created_at')->get();

        $daftarAkses = $akses->map(function (PemberianAkses $a) use ($nama, $lembar) {
            $kolom = $a->paketKolom->kolom()->where('is_active', true)->orderBy('lembar_id')->orderBy('urutan')
                ->get(['master_kolom.id', 'kode', 'nama', 'klasifikasi', 'kategori', 'keterangan', 'dapat_difilter', 'lembar_id']);

            return [
                'id' => $a->id,
                'mode' => $a->mode,
                'dataset' => $a->dataset ? ['id' => $a->dataset->id, 'judul' => $a->dataset->judul, 'periode' => $a->dataset->periode->format('Y-m')] : null,
                'cakupan_baris' => FilterBaris::uraian($a->filter_baris, $nama, app()->getLocale()),
                'kolom' => $kolom->map(fn ($k) => [
                    ...$k->only(['kode', 'nama', 'klasifikasi', 'kategori', 'keterangan']), 'lembar' => $lembar[$k->lembar_id] ?? null, 'samarkan' => (bool) $k->pivot->samarkan,
                ])->values(),
                'distribusi_aktif' => $a->distribusiAktif ? ['id' => $a->distribusiAktif->id, 'berlaku_sampai' => $a->distribusiAktif->berlaku_sampai] : null,
                'dari_permintaan' => $a->permintaan_data_id !== null,
                'created_at' => $a->created_at,
            ];
        });

        $terbaru = Dataset::where('status', 'terbit')->orderByDesc('periode')->first(['id', 'judul', 'periode', 'diterbitkan_pada']);

        return response()->json([
            'akses' => $daftarAkses->values(),
            'kesegaran' => $terbaru ? [
                'judul' => $terbaru->judul, 'periode' => $terbaru->periode->format('Y-m'), 'diterbitkan_pada' => $terbaru->diterbitkan_pada,
            ] : null,
            // Untuk formulir permintaan akses sekali
            'dataset_terbit' => Dataset::where('status', 'terbit')->whereNull('data_dimusnahkan_pada')->orderByDesc('periode')->limit(12)
                ->get(['id', 'judul', 'periode'])->map(fn ($d) => ['id' => $d->id, 'judul' => $d->judul, 'periode' => $d->periode->format('Y-m')]),
        ]);
    }
}
