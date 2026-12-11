<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * v4 (keputusan pemilik produk 2026-12-07): layanan ML (penafsir kriteria & enkripsi file) dihapus.
 *
 * - PIC tetap menulis kebutuhannya dengan kata-kata sendiri, tanpa melihat daftar kolom (struktur data
 *   adalah rahasia perusahaan): kriteria pegawai (kriteria) dan data yang dibutuhkan (data_diminta).
 *   Pencocokan teks (fuzzy, tanpa ML) menyarankan kolom & syarat kepada Admin HR, yang memutuskan.
 * - Kamus menerima jenis entri ketiga, "istilah kolom" (frasa + kolom, tanpa nilai), mis. "tgl lahir"
 *   → Birth date, agar tulisan PIC dalam bahasa sehari-hari tetap tercocokkan ke kolom yang benar.
 * - Usulan & status ML serta contoh pelatihan pemeringkat tidak dipakai lagi.
 * - Teks kriteria lama dan tanda "terenkripsi" pada bukti unduhan lama tetap disimpan apa adanya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('permintaan_data', function (Blueprint $table) {
            $table->jsonb('data_diminta')->nullable();
        });
        DB::statement('ALTER TABLE permintaan_data DROP CONSTRAINT IF EXISTS permintaan_data_ml_check');
        Schema::table('permintaan_data', function (Blueprint $table) {
            $table->dropColumn(['usulan', 'ml_status', 'ml_versi']);
        });
        Schema::dropIfExists('ml_contoh');

        DB::statement('ALTER TABLE kamus_sinonim DROP CONSTRAINT kamus_sinonim_jenis_check');
        DB::statement('ALTER TABLE kamus_sinonim ADD CONSTRAINT kamus_sinonim_jenis_check CHECK ((ganti IS NOT NULL) <> (master_kolom_id IS NOT NULL) AND (nilai IS NULL OR master_kolom_id IS NOT NULL))');
    }

    public function down(): void
    {
        DB::table('kamus_sinonim')->whereNotNull('master_kolom_id')->whereNull('nilai')->delete();
        DB::statement('ALTER TABLE kamus_sinonim DROP CONSTRAINT kamus_sinonim_jenis_check');
        DB::statement('ALTER TABLE kamus_sinonim ADD CONSTRAINT kamus_sinonim_jenis_check CHECK ((ganti IS NOT NULL) <> (master_kolom_id IS NOT NULL AND nilai IS NOT NULL))');

        Schema::create('ml_contoh', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('permintaan_data_id')->constrained('permintaan_data');
            $table->string('kolom', 80);
            $table->jsonb('fitur');
            $table->boolean('label');
            $table->timestamp('created_at')->useCurrent();
        });
        Schema::table('permintaan_data', function (Blueprint $table) {
            $table->jsonb('usulan')->nullable();
            $table->string('ml_status', 12)->default('tidak_perlu');
            $table->string('ml_versi', 40)->nullable();
            $table->dropColumn('data_diminta');
        });
        DB::statement("ALTER TABLE permintaan_data ADD CONSTRAINT permintaan_data_ml_check CHECK (ml_status IN ('ok', 'gagal', 'tidak_perlu'))");
    }
};
