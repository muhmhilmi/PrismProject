<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Resources\PernyataanTemplateResource;
use App\Models\AuditLog;
use App\Models\PernyataanTemplate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// Pernyataan kerahasiaan berversi (FR-062). Tidak ada endpoint ubah/hapus: perubahan
// redaksi selalu menjadi versi baru, dan bukti unduhan lama tetap menunjuk versinya.
class PernyataanController extends Controller
{
    // GET /api/pernyataan/aktif — teks yang harus disetujui sebelum mengunduh
    public function aktif()
    {
        $template = PernyataanTemplate::aktif();
        if ($template === null) {
            throw new BusinessRuleException('PERNYATAAN_BELUM_ADA', status: 404);
        }

        return new PernyataanTemplateResource($template);
    }

    // GET /api/pernyataan-template — semua versi, terbaru dulu
    public function index()
    {
        return PernyataanTemplateResource::collection(
            PernyataanTemplate::with('pembuat:id,name')->withCount('unduhan as jumlah_dipakai')->orderByDesc('versi')->get()
        );
    }

    // POST /api/pernyataan-template — versi baru langsung aktif, versi lama nonaktif (BR-057)
    public function store(Request $request)
    {
        $request->merge(['isi_id' => trim((string) $request->input('isi_id')), 'isi_en' => trim((string) $request->input('isi_en'))]);
        $data = $request->validate([
            'isi_id' => ['required', 'string', 'min:100', 'max:5000'],
            'isi_en' => ['required', 'string', 'min:100', 'max:5000'],
        ]);

        $template = DB::transaction(function () use ($data, $request) {
            // Admin lain yang membuat versi bersamaan menunggu di sini, lalu memakai nomor berikutnya
            PernyataanTemplate::where('is_active', true)->lockForUpdate()->get()
                ->each(fn (PernyataanTemplate $lama) => $lama->update(['is_active' => false]));

            $template = PernyataanTemplate::create([
                'versi' => (PernyataanTemplate::max('versi') ?? 0) + 1,
                'isi_id' => $data['isi_id'],
                'isi_en' => $data['isi_en'],
                'is_active' => true,
                'dibuat_oleh' => $request->user()->id,
            ]);

            AuditLog::record('pernyataan_template_dibuat', $template, ['versi' => $template->versi]);

            return $template;
        });

        return (new PernyataanTemplateResource($template->load('pembuat:id,name')->loadCount('unduhan as jumlah_dipakai')))
            ->response()
            ->setStatusCode(201);
    }
}
