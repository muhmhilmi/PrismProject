<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\TemplateUnduh;
use App\Services\FilterBaris;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// Template unduh milik PIC (FR-152): simpan kolom & filter yang sering dipakai. Template tidak
// memberi kewenangan apa pun; saat dipakai, kolom & filter diperiksa ulang terhadap paket (BR-152).
class TemplateUnduhController extends Controller
{
    public function index(Request $request)
    {
        return TemplateUnduh::where('user_id', $request->user()->id)->orderBy('nama')->get(['id', 'nama', 'kolom', 'filter', 'updated_at']);
    }

    // POST /api/template-unduh — nama sama milik user yang sama = ditimpa
    public function store(Request $request)
    {
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:100'],
            'kolom' => ['nullable', 'array', 'max:300'],
            'kolom.*' => ['string', 'distinct', Rule::exists('master_kolom', 'kode')],
            'filter' => ['nullable', 'array'],
        ]);
        $filter = FilterBaris::validasi($data['filter'] ?? null, 'filter');

        $template = TemplateUnduh::updateOrCreate(
            ['user_id' => $request->user()->id, 'nama' => trim($data['nama'])],
            ['kolom' => $data['kolom'] ?? null, 'filter' => $filter],
        );
        AuditLog::record('template_unduh_disimpan', $template, ['nama' => $template->nama]);

        return response()->json($template->only(['id', 'nama', 'kolom', 'filter', 'updated_at']), $template->wasRecentlyCreated ? 201 : 200);
    }

    public function destroy(Request $request, TemplateUnduh $template)
    {
        abort_if($template->user_id !== $request->user()->id, 404);
        AuditLog::record('template_unduh_dihapus', $template, ['nama' => $template->nama]);
        $template->delete();

        return response()->noContent();
    }
}
