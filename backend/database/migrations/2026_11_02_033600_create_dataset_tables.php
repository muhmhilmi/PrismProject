<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Dataset: satu file Excel pegawai per periode (FR-040…046) beserta header & barisnya.
// Isi baris disimpan sebagai JSONB berkunci master_kolom.kode. Sekaligus menambah
// master_kolom.dibuat_dari_dataset_id yang ditunda dari TASK-021.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dataset', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('judul', 150);
            // Selalu tanggal 1 bulan periode
            $table->date('periode');
            $table->string('status', 12)->default('draft');
            $table->string('nama_file_asli');
            $table->integer('ukuran_file');
            // SHA-256 untuk peringatan file yang pernah diunggah
            $table->char('hash_file', 64)->index();
            // NULL setelah file sementara dihapus (terbit/batal)
            $table->string('path_file_sementara')->nullable();
            $table->integer('jumlah_baris')->nullable();
            $table->jsonb('ringkasan_validasi')->nullable();
            $table->jsonb('kolom_hilang')->nullable();
            $table->foreignId('diunggah_oleh')->constrained('users');
            $table->timestamp('diimpor_pada')->nullable();
            $table->foreignId('diterbitkan_oleh')->nullable()->constrained('users');
            $table->timestamp('diterbitkan_pada')->nullable();
            // Batal atau tarik
            $table->foreignId('ditutup_oleh')->nullable()->constrained('users');
            $table->timestamp('ditutup_pada')->nullable();
            $table->text('alasan_tutup')->nullable();
            $table->timestamps();

            $table->index(['status', 'periode']);
            $table->index('diterbitkan_pada');
        });

        Schema::create('dataset_kolom', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('dataset_id')->constrained('dataset');
            // Posisi kolom di file, mulai 1
            $table->smallInteger('posisi');
            $table->string('header_asli');
            $table->string('status_pemetaan', 12);
            $table->foreignId('master_kolom_id')->nullable()->constrained('master_kolom');

            $table->unique(['dataset_id', 'posisi']);
            $table->index('master_kolom_id');
        });

        Schema::create('dataset_baris', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('dataset_id')->constrained('dataset');
            // Nomor baris di Excel; baris 1 adalah header
            $table->integer('nomor_baris');
            $table->jsonb('data');

            $table->unique(['dataset_id', 'nomor_baris']);
        });

        Schema::table('master_kolom', function (Blueprint $table) {
            // Kolom yang dibuat dari keputusan "kolom baru" saat impor (FR-041)
            $table->foreignUuid('dibuat_dari_dataset_id')->nullable()->constrained('dataset');
        });

        DB::statement("ALTER TABLE dataset ADD CONSTRAINT dataset_status_check CHECK (status IN ('draft', 'siap', 'terbit', 'dibatalkan', 'ditarik'))");
        DB::statement('ALTER TABLE dataset ADD CONSTRAINT dataset_periode_awal_bulan CHECK (EXTRACT(DAY FROM periode) = 1)');
        // Satu periode hanya boleh punya satu dataset terbit
        DB::statement("CREATE UNIQUE INDEX dataset_periode_terbit_unik ON dataset (periode) WHERE status = 'terbit'");

        // Saat unggah: dikenal / baru / nonaktif; setelah keputusan Admin: kolom_baru / alias / abaikan
        DB::statement("ALTER TABLE dataset_kolom ADD CONSTRAINT dataset_kolom_status_check CHECK (status_pemetaan IN ('dikenal', 'baru', 'nonaktif', 'kolom_baru', 'alias', 'abaikan'))");
        // Hanya header yang belum diputuskan atau diabaikan yang tidak terhubung ke Master Kolom
        DB::statement("ALTER TABLE dataset_kolom ADD CONSTRAINT dataset_kolom_master_check CHECK ((status_pemetaan IN ('baru', 'abaikan')) = (master_kolom_id IS NULL))");
        DB::statement('ALTER TABLE dataset_kolom ADD CONSTRAINT dataset_kolom_posisi_check CHECK (posisi >= 1)');
        // Satu kolom Master Kolom paling banyak dipetakan dari satu header per dataset
        DB::statement('CREATE UNIQUE INDEX dataset_kolom_master_unik ON dataset_kolom (dataset_id, master_kolom_id) WHERE master_kolom_id IS NOT NULL');

        DB::statement('ALTER TABLE dataset_baris ADD CONSTRAINT dataset_baris_nomor_check CHECK (nomor_baris >= 2)');
    }

    public function down(): void
    {
        Schema::table('master_kolom', function (Blueprint $table) {
            $table->dropConstrainedForeignId('dibuat_dari_dataset_id');
        });

        Schema::dropIfExists('dataset_baris');
        Schema::dropIfExists('dataset_kolom');
        Schema::dropIfExists('dataset');
    }
};
