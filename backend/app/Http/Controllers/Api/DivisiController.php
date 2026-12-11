<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Divisi;
use App\Models\DivisiRiwayat;
use App\Models\Entitas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DivisiController extends Controller
{
    // GET /api/divisi — semua divisi, termasuk yang nonaktif
    public function index()
    {
        return Divisi::orderBy('nama')->get();
    }

    // POST /api/divisi — tambah divisi
    public function store(Request $request)
    {
        $entitas = Entitas::where('nama', 'PLN Pusat')->firstOrFail();

        $this->normalisasiNama($request);

        $data = $request->validate([
            'kode' => 'nullable|string|max:20|unique:divisi,kode',
            'nama' => [
                'required', 'string', 'max:255',
                Rule::unique('divisi', 'nama')->where('entitas_id', $entitas->id),
            ],
        ]);

        $divisi = Divisi::create([
            ...$data,
            'entitas_id' => $entitas->id,
        ])->refresh();

        AuditLog::record('divisi_dibuat', $divisi, ['nama' => $divisi->nama]);

        return response()->json($divisi, 201);
    }

    // PUT /api/divisi/{divisi} — ubah kode atau nama
    public function update(Request $request, Divisi $divisi)
    {
        $this->normalisasiNama($request);

        $data = $request->validate([
            'kode' => ['nullable', 'string', 'max:20', Rule::unique('divisi', 'kode')->ignore($divisi->id)],
            'nama' => [
                'required', 'string', 'max:255',
                Rule::unique('divisi', 'nama')->where('entitas_id', $divisi->entitas_id)->ignore($divisi->id),
            ],
        ]);
        $sebelum = $divisi->only(['kode', 'nama']);

        DB::transaction(function () use ($request, $divisi, $data, $sebelum) {
            // Simpan riwayat jika nama berubah
            if ($sebelum['nama'] !== $data['nama']) {
                DivisiRiwayat::create([
                    'divisi_id' => $divisi->id,
                    'nama_lama' => $sebelum['nama'],
                    'nama_baru' => $data['nama'],
                    'diubah_oleh' => $request->user()->id,
                    'berlaku_mulai' => now(),
                ]);
            }

            $divisi->update($data);

            AuditLog::record('divisi_diubah', $divisi, [
                'sebelum' => $sebelum,
                'sesudah' => $divisi->only(['kode', 'nama']),
            ]);
        });

        return $divisi;
    }

    // PATCH /api/divisi/{divisi}/status — aktifkan atau nonaktifkan
    public function status(Request $request, Divisi $divisi)
    {
        $data = $request->validate(['is_active' => 'required|boolean']);

        $divisi->update($data);

        AuditLog::record($divisi->is_active ? 'divisi_diaktifkan' : 'divisi_dinonaktifkan', $divisi);

        return $divisi;
    }

    // GET /api/divisi/{divisi}/riwayat — riwayat perubahan nama
    public function riwayat(Divisi $divisi)
    {
        return $divisi->riwayat()->with('pengubah:id,name')->get();
    }

    // Samakan format nama sebelum dicek kembar (BR-002): huruf besar,
    // tanpa spasi di ujung, dan spasi berurutan di tengah jadi satu
    private function normalisasiNama(Request $request): void
    {
        $nama = preg_replace('/\s+/u', ' ', trim((string) $request->input('nama')));

        $request->merge(['nama' => mb_strtoupper($nama)]);
    }
}
