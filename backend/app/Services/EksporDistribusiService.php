<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Exports\BukuUnduhan;
use App\Exports\PenandaUnduhan;
use App\Models\Dataset;
use App\Models\Distribusi;
use App\Models\Lembar;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

// Membangun file XLSX untuk satu unduhan (FR-061, BR-054, BR-055). File dibuat SEBELUM
// bukti unduhan dicatat (EC-16): gagal di sini berarti tidak ada bukti maupun file.
// Pemanggil wajib menghapus file setelah dikirim (deleteFileAfterSend). File selalu memuat
// penanda pengunduh & id bukti (FR-064), jadi id bukti ditetapkan sebelum ekspor.
class EksporDistribusiService
{
    /**
     * v2: $kolomPilihan (subset kode kolom paket, FR-151) dan $filterPilihan (syarat baris tambahan
     * dari PIC, FR-151) mempersempit isi file; filter akses divisi (FR-131) selalu diterapkan,
     * kolom bertanda samarkan selalu disamarkan.
     * v3: satu sheet per jenis data yang kolomnya ada di paket; syarat baris diteruskan lewat NIP.
     *
     * @param  array<int, string>|null  $kolomPilihan
     * @return array{path: string, nama_file: string, hash_file: string, jumlah_baris: int, kolom: array<int, array{kode: string, nama: string}>, kolom_disamarkan: array<int, string>, filter: array<int, ?array>, lembar: array<int, array{kode: string, nama: string, jumlah_baris: int}>, lembar_tidak_disertakan: array<int, string>}
     *                                                                                                                                                                                                                                                                                                                                     path = path absolut file di disk privat
     */
    public function ekspor(Distribusi $distribusi, PenandaUnduhan $penanda, ?array $kolomPilihan = null, ?array $filterPilihan = null): array
    {
        $distribusi->loadMissing(['dataset', 'divisi', 'paketKolom', 'pemberianAkses']);

        $kolomPaket = KolomDistribusi::untuk($distribusi)['kolom'];
        if ($kolomPilihan !== null) {
            $kolomPaket = $kolomPaket->filter(fn ($k) => in_array($k->kode, $kolomPilihan, true))->values();
        }
        $disamarkan = $kolomPaket->filter(fn ($k) => (bool) $k->pivot?->samarkan)->pluck('kode')->values()->all();
        // BR-052 #6: paket tanpa satu pun kolom aktif yang ada di dataset
        if ($kolomPaket->isEmpty()) {
            throw new BusinessRuleException('PAKET_KOLOM_TIDAK_VALID');
        }
        $filter = [$distribusi->pemberianAkses?->filter_baris, $filterPilihan];

        // Satu sheet per jenis data; data pokok saja = sheet "Data" (bentuk file v2)
        $jenis = Lembar::whereIn('id', $kolomPaket->pluck('lembar_id')->unique())->get()->keyBy('id');
        $banyak = $jenis->count() > 1 || ! $jenis->first()->is_utama;
        $namaSheet = [];
        $lembar = [];
        $tidakDisertakan = [];
        foreach ($kolomPaket->groupBy('lembar_id') as $lembarId => $kolom) {
            $l = $jenis[$lembarId];
            $query = FilterBaris::barisLembar($distribusi->dataset_id, $l, $filter);
            if ($query === null) {
                $tidakDisertakan[] = $l->nama;

                continue;
            }
            $lembar[] = [
                'kode' => $l->kode,
                'nama' => $l->nama,
                'nama_sheet' => $banyak ? $this->namaSheet($l->nama, $namaSheet) : 'Data',
                'query' => $query,
                'kolom' => $kolom->map(fn ($k) => ['kode' => $k->kode, 'nama' => $k->nama])->values()->all(),
            ];
        }
        if ($lembar === []) {
            throw new BusinessRuleException('PAKET_KOLOM_TIDAK_VALID');
        }

        $id = (string) Str::uuid();
        $tujuan = Storage::disk('local')->path("ekspor/{$id}.xlsx");
        File::ensureDirectoryExists(dirname($tujuan));

        // File kerja penulis dihapus apa pun hasilnya agar salinan data pegawai tidak tertinggal
        $folderSementara = config('excel.temporary_files.local_path').DIRECTORY_SEPARATOR."ekspor-{$id}";
        File::ensureDirectoryExists($folderSementara);
        try {
            (new BukuUnduhan(
                $lembar,
                $distribusi->dataset->periode->format('Y-m'),
                $penanda,
                $disamarkan,
                fn (?string $nilai) => Penyamar::samarkan($nilai),
                $tidakDisertakan,
            ))->tulis($tujuan, $folderSementara);
        } catch (Throwable $e) {
            File::delete($tujuan);

            throw $e;
        } finally {
            File::deleteDirectory($folderSementara);
        }

        return [
            'path' => $tujuan,
            'nama_file' => $this->namaFile($distribusi),
            'hash_file' => hash_file('sha256', $tujuan),
            'jumlah_baris' => self::jumlahBaris($distribusi->dataset_id, $filter),
            'kolom' => $kolomPaket->map(fn ($k) => ['kode' => $k->kode, 'nama' => $k->nama])->values()->all(),
            'kolom_disamarkan' => $disamarkan,
            'filter' => $filter,
            'lembar' => array_map(fn (array $l) => [
                'kode' => $l['kode'], 'nama' => $l['nama'], 'jumlah_baris' => (clone $l['query'])->count(),
            ], $lembar),
            'lembar_tidak_disertakan' => $tidakDisertakan,
        ];
    }

    /**
     * Jumlah baris yang lolos syarat pada jenis data acuan dataset: data pokok (jumlah pegawai), atau
     * — v5, file tanpa data pokok — sheet acuan file itu (mis. baris LHKPN milik pegawai yang lolos).
     *
     * @param  array<int, ?array>  $filter
     */
    public static function jumlahBaris(string $datasetId, array $filter): int
    {
        $acuan = Dataset::whereKey($datasetId)->value('lembar_acuan_id');
        if ($acuan === null || (int) $acuan === Lembar::utamaId()) {
            return FilterBaris::terapkan(FilterBaris::barisPokok($datasetId), $filter)->count();
        }

        return FilterBaris::barisLembar($datasetId, Lembar::findOrFail($acuan), $filter)?->count() ?? 0;
    }

    // Nama sheet Excel: maks 31 karakter, tanpa : \ / ? * [ ], unik (tidak peka huruf besar/kecil)
    private function namaSheet(string $nama, array &$dipakai): string
    {
        $dasar = trim(Str::limit(preg_replace('/[:\\\\\/?*\[\]]/', ' ', $nama), 31, '')) ?: 'Data';
        $kandidat = $dasar;
        for ($i = 2; in_array(mb_strtolower($kandidat), [...$dipakai, 'keterangan'], true); $i++) {
            $kandidat = Str::limit($dasar, 31 - strlen(" ({$i})"), '')." ({$i})";
        }
        $dipakai[] = mb_strtolower($kandidat);

        return $kandidat;
    }

    // PRISM_<periode>_<divisi>_<YYYYMMDDTHHmm WIB>.xlsx, mis. PRISM_2026-10_KOMUNIKASI-KORPORAT-DAN-TJSL_20261028T1015.xlsx
    public function namaFile(Distribusi $distribusi): string
    {
        $divisi = Str::upper(Str::slug(preg_replace('/^DIVISI\s+/i', '', $distribusi->divisi->nama)));
        $waktu = now()->setTimezone(config('prism.zona_waktu_tampilan'))->format('Ymd\THi');

        return "PRISM_{$distribusi->dataset->periode->format('Y-m')}_{$divisi}_{$waktu}.xlsx";
    }
}
