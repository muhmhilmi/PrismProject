<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * v5 (keputusan pemilik produk 2026-12-07): file Excel apa saja, bukan hanya data pegawai bulanan.
 *
 * - Sheet "Data Pegawai" tidak lagi wajib. Satu file boleh hanya berisi, mis., LHKPN.
 * - dataset.lembar_acuan_id: jenis data yang mewakili file (data pokok bila ada; bila tidak, sheet
 *   pertama yang diimpor). Dipakai untuk jumlah baris, pembanding kualitas, dan pencarian data pokok.
 * - Satu periode boleh punya beberapa dataset terbit selama jenis datanya tidak sama (diperiksa saat
 *   terbit dengan kunci per periode), menggantikan index unik "satu dataset terbit per periode".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dataset', function (Blueprint $table) {
            $table->foreignId('lembar_acuan_id')->nullable()->constrained('lembar');
        });

        // Semua dataset sebelum v5 berisi data pokok
        DB::statement(<<<'SQL'
            UPDATE dataset d SET lembar_acuan_id = l.id
            FROM lembar l
            WHERE l.is_utama AND EXISTS (SELECT 1 FROM dataset_lembar dl WHERE dl.dataset_id = d.id AND dl.lembar_id = l.id)
        SQL);

        DB::statement('DROP INDEX IF EXISTS dataset_periode_terbit_unik');
        DB::statement('CREATE INDEX dataset_acuan_terbit_idx ON dataset (lembar_acuan_id, periode DESC) WHERE status = \'terbit\'');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS dataset_acuan_terbit_idx');
        DB::statement("CREATE UNIQUE INDEX dataset_periode_terbit_unik ON dataset (periode) WHERE status = 'terbit'");
        Schema::table('dataset', function (Blueprint $table) {
            $table->dropConstrainedForeignId('lembar_acuan_id');
        });
    }
};
