<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\KamusSinonim;
use App\Models\MasterKolom;
use App\Services\KamusNormal;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// Kamus istilah pencocok permintaan (FR-122, v4), dikelola Admin HR. Tiga jenis entri:
// sinonim kata (frasa → ganti), istilah kolom (frasa → kolom), dan istilah nilai (frasa → kolom + nilai).
class KamusController extends Controller
{
    public function index(Request $request)
    {
        $filter = $request->validate(['q' => 'nullable|string|max:100', 'sumber' => 'nullable|in:manual,koreksi,awal', 'per_page' => 'nullable|integer|min:1|max:100']);

        return KamusSinonim::with(['kolom:id,kode,nama'])
            ->when($filter['q'] ?? null, fn ($q, $cari) => $q->where('frasa_normal', 'ilike', '%'.addcslashes(KamusNormal::teks($cari), '\\%_').'%'))
            ->when($filter['sumber'] ?? null, fn ($q, $s) => $q->where('sumber', $s))
            ->orderBy('frasa_normal')
            ->paginate($filter['per_page'] ?? 50)
            ->withQueryString();
    }

    // POST /api/kamus — sinonim (frasa + ganti), istilah kolom (frasa + kolom), atau istilah nilai (frasa + kolom + nilai)
    public function store(Request $request)
    {
        $data = $request->validate([
            'frasa' => ['required', 'string', 'max:200'],
            'ganti' => ['nullable', 'required_without:master_kolom_id', 'prohibits:master_kolom_id', 'string', 'max:200'],
            // Istilah nilai hanya untuk kolom dapat-difilter (dipakai sebagai syarat pegawai)
            'master_kolom_id' => ['nullable', 'required_without:ganti', 'integer', $request->filled('nilai')
                ? Rule::exists('master_kolom', 'id')->where('dapat_difilter', true)
                : Rule::exists('master_kolom', 'id')->where('is_active', true)],
            'nilai' => ['nullable', 'prohibits:ganti', 'string', 'max:255'],
        ]);

        $normal = KamusNormal::teks($data['frasa']);
        if ($normal === '' || (isset($data['ganti']) && KamusNormal::teks($data['ganti']) === '')) {
            throw new BusinessRuleException('KAMUS_TIDAK_VALID', status: 422);
        }

        $data['nilai'] = isset($data['nilai']) && trim($data['nilai']) !== '' ? $data['nilai'] : null;
        $kamus = KamusSinonim::firstOrCreate([
            'frasa_normal' => $normal,
            'ganti' => isset($data['ganti']) ? trim($data['ganti']) : null,
            'master_kolom_id' => $data['master_kolom_id'] ?? null,
            'nilai' => isset($data['nilai']) ? trim($data['nilai']) : null,
        ], ['frasa' => trim($data['frasa']), 'sumber' => 'manual', 'dibuat_oleh' => $request->user()->id]);

        if ($kamus->wasRecentlyCreated) {
            AuditLog::record('kamus_ditambah', $kamus, [
                'frasa' => $kamus->frasa, 'ganti' => $kamus->ganti,
                'kolom' => $kamus->master_kolom_id ? MasterKolom::whereKey($kamus->master_kolom_id)->value('kode') : null, 'nilai' => $kamus->nilai,
            ]);
        }

        return response()->json($kamus->load('kolom:id,kode,nama'), $kamus->wasRecentlyCreated ? 201 : 200);
    }

    public function destroy(KamusSinonim $kamus)
    {
        AuditLog::record('kamus_dihapus', $kamus, ['frasa' => $kamus->frasa, 'ganti' => $kamus->ganti, 'nilai' => $kamus->nilai]);
        $kamus->delete();

        return response()->noContent();
    }
}
