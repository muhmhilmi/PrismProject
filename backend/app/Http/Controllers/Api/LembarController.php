<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Lembar;
use App\Models\LembarAlias;
use App\Services\HeaderMatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Kelola jenis data (v3): setiap sheet di file bulanan adalah satu jenis data, dikenali dari nama
 * sheet (nama resmi & alias). Jenis data tidak pernah dihapus, hanya dinonaktifkan; data pokok
 * pegawai selalu aktif karena syarat pegawai disusun dari kolomnya.
 */
class LembarController extends Controller
{
    // GET /api/lembar
    public function index(): JsonResponse
    {
        $lembar = Lembar::with(['alias' => fn ($q) => $q->orderBy('id'), 'kolomKunci:id,kode,nama'])
            ->withCount(['kolom', 'kolom as kolom_perlu_ditinjau' => fn ($q) => $q->where('klasifikasi_ditinjau', false)])
            ->orderByDesc('is_utama')->orderBy('urutan')->orderBy('id')
            ->get();

        return response()->json(['data' => $lembar->map(fn (Lembar $l) => $this->bentuk($l))->values()]);
    }

    // PUT /api/lembar/{lembar} — ganti nama menyimpan nama lama sebagai alias (seperti kolom, BR-022)
    public function update(Request $request, Lembar $lembar): JsonResponse
    {
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:150'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
            'urutan' => ['nullable', 'integer', 'min:0'],
        ]);
        $this->pastikanNamaBebas($data['nama'], $lembar);

        DB::transaction(function () use ($lembar, $data) {
            $sebelum = $lembar->only(['nama', 'keterangan', 'urutan']);
            if ($data['nama'] !== $lembar->nama) {
                $this->pastikanAlias($lembar, $lembar->nama, 'rename');
                $this->pastikanAlias($lembar, $data['nama'], 'manual');
            }
            $lembar->fill([
                'nama' => $data['nama'],
                'keterangan' => array_key_exists('keterangan', $data) ? $data['keterangan'] : $lembar->keterangan,
                'urutan' => $data['urutan'] ?? $lembar->urutan,
            ])->save();

            AuditLog::record('lembar_diubah', $lembar, ['kode' => $lembar->kode, 'sebelum' => $sebelum, 'sesudah' => $lembar->only(['nama', 'keterangan', 'urutan'])]);
        });

        return response()->json($this->bentuk($this->muat($lembar)));
    }

    // PATCH /api/lembar/{lembar}/status — sheet jenis data nonaktif tidak diimpor
    public function status(Request $request, Lembar $lembar): JsonResponse
    {
        $aktif = (bool) $request->validate(['is_active' => 'required|boolean'])['is_active'];
        if ($lembar->is_utama && ! $aktif) {
            throw new BusinessRuleException('LEMBAR_UTAMA_WAJIB_AKTIF', status: 422);
        }

        if ($lembar->is_active !== $aktif) {
            $lembar->update(['is_active' => $aktif]);
            AuditLog::record($aktif ? 'lembar_diaktifkan' : 'lembar_dinonaktifkan', $lembar, ['kode' => $lembar->kode]);
        }

        return response()->json($this->bentuk($this->muat($lembar)));
    }

    // PATCH /api/lembar/{lembar}/kunci — kolom NIP jenis data ini (meneruskan syarat pegawai)
    public function kunci(Request $request, Lembar $lembar): JsonResponse
    {
        $data = $request->validate([
            'master_kolom_id' => ['nullable', 'integer', Rule::exists('master_kolom', 'id')->where('lembar_id', $lembar->id)->where('is_active', true)],
        ]);
        if ($lembar->is_utama) {
            throw new BusinessRuleException('LEMBAR_UTAMA_KUNCI_TETAP', status: 422);
        }

        $sebelum = $lembar->kolomKunci?->kode;
        $lembar->kolom_kunci_id = $data['master_kolom_id'] ?? null;
        $lembar->save();
        AuditLog::record('lembar_kunci_diubah', $lembar, ['kode' => $lembar->kode, 'sebelum' => $sebelum, 'sesudah' => $lembar->fresh('kolomKunci')->kolomKunci?->kode]);

        return response()->json($this->bentuk($this->muat($lembar)));
    }

    // POST /api/lembar/{lembar}/alias — nama sheet lain untuk jenis data ini
    public function storeAlias(Request $request, Lembar $lembar): JsonResponse
    {
        $data = $request->validate(['nama' => ['required', 'string', 'max:255']]);
        $this->pastikanNamaBebas($data['nama']);

        $alias = DB::transaction(function () use ($lembar, $data) {
            $alias = LembarAlias::create(['lembar_id' => $lembar->id, 'nama' => $data['nama'], 'sumber' => 'manual']);
            AuditLog::record('lembar_alias_ditambah', $lembar, ['kode' => $lembar->kode, 'alias' => $alias->nama]);

            return $alias;
        });

        return response()->json(['id' => $alias->id, 'nama' => $alias->nama, 'sumber' => $alias->sumber], 201);
    }

    // DELETE /api/lembar/{lembar}/alias/{alias}
    public function destroyAlias(Lembar $lembar, LembarAlias $alias): Response
    {
        abort_unless($alias->lembar_id === $lembar->id, 404);
        // Nama resmi harus selalu dikenali
        if ($alias->nama_normal === HeaderMatcher::normalisasi($lembar->nama)) {
            throw new BusinessRuleException('ALIAS_NAMA_RESMI', status: 422);
        }

        DB::transaction(function () use ($lembar, $alias) {
            $alias->delete();
            AuditLog::record('lembar_alias_dihapus', $lembar, ['kode' => $lembar->kode, 'alias' => $alias->nama]);
        });

        return response()->noContent();
    }

    private function pastikanNamaBebas(string $nama, ?Lembar $kecuali = null): void
    {
        $dipakai = LembarAlias::where('nama_normal', HeaderMatcher::normalisasi($nama))
            ->when($kecuali, fn ($q) => $q->where('lembar_id', '!=', $kecuali->id))
            ->exists();
        if ($dipakai) {
            throw new BusinessRuleException('NAMA_LEMBAR_DIPAKAI', __('pesan.NAMA_LEMBAR_DIPAKAI', ['nama' => $nama]), 422);
        }
    }

    private function pastikanAlias(Lembar $lembar, string $nama, string $sumber): void
    {
        if (! LembarAlias::where('nama_normal', HeaderMatcher::normalisasi($nama))->exists()) {
            LembarAlias::create(['lembar_id' => $lembar->id, 'nama' => $nama, 'sumber' => $sumber]);
        }
    }

    private function muat(Lembar $lembar): Lembar
    {
        return $lembar->load(['alias' => fn ($q) => $q->orderBy('id'), 'kolomKunci:id,kode,nama'])
            ->loadCount(['kolom', 'kolom as kolom_perlu_ditinjau' => fn ($q) => $q->where('klasifikasi_ditinjau', false)]);
    }

    private function bentuk(Lembar $l): array
    {
        return [
            'id' => $l->id,
            'kode' => $l->kode,
            'nama' => $l->nama,
            'keterangan' => $l->keterangan,
            'urutan' => $l->urutan,
            'is_utama' => $l->is_utama,
            'is_active' => $l->is_active,
            'kolom_kunci' => $l->kolomKunci ? ['id' => $l->kolomKunci->id, 'kode' => $l->kolomKunci->kode, 'nama' => $l->kolomKunci->nama] : null,
            'jumlah_kolom' => (int) $l->kolom_count,
            'kolom_perlu_ditinjau' => (int) $l->kolom_perlu_ditinjau,
            'alias' => $l->alias->map(fn (LembarAlias $a) => ['id' => $a->id, 'nama' => $a->nama, 'sumber' => $a->sumber])->values(),
        ];
    }
}
