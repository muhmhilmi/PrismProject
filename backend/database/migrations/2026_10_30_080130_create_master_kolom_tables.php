<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Master Kolom: daftar kolom resmi file Excel pegawai beserta alias nama lamanya
// (FR-020, FR-021). Kolom dibuat_dari_dataset_id ditambahkan bersama tabel
// dataset (TASK-030) karena foreign key-nya belum bisa dibuat sekarang.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('master_kolom', function (Blueprint $table) {
            $table->id();
            // Kunci di data JSONB pegawai; tidak pernah berubah walau nama diganti (BR-020)
            $table->string('kode', 80)->unique();
            $table->string('nama');
            $table->string('klasifikasi', 10)->default('sensitif');
            $table->string('tipe_data', 10)->default('teks');
            // Pengelompokan tema di checklist paket kolom
            $table->string('kategori', 30)->default('lainnya');
            $table->unsignedInteger('urutan')->index();
            $table->boolean('is_kunci')->default(false);
            $table->boolean('is_active')->default(true);
            $table->text('keterangan')->nullable();
            // false bila kolom dibuat otomatis dari unggahan & klasifikasinya belum ditinjau
            $table->boolean('klasifikasi_ditinjau')->default(true);
            $table->timestamps();
        });

        Schema::create('master_kolom_alias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('master_kolom_id')->constrained('master_kolom');
            $table->string('nama');
            // Hasil HeaderMatcher::normalisasi(); unik di seluruh kolom (BR-021)
            $table->string('nama_normal')->unique();
            $table->string('sumber', 20)->default('manual');
            $table->timestamp('created_at')->useCurrent();

            $table->index('master_kolom_id');
        });

        DB::statement("ALTER TABLE master_kolom ADD CONSTRAINT master_kolom_kode_format CHECK (kode ~ '^[a-z0-9_]+$')");
        DB::statement("ALTER TABLE master_kolom ADD CONSTRAINT master_kolom_klasifikasi_check CHECK (klasifikasi IN ('umum', 'pribadi', 'sensitif'))");
        DB::statement("ALTER TABLE master_kolom ADD CONSTRAINT master_kolom_tipe_data_check CHECK (tipe_data IN ('teks', 'tanggal', 'angka'))");
        DB::statement("ALTER TABLE master_kolom ADD CONSTRAINT master_kolom_kategori_check CHECK (kategori IN ('alamat_kontak', 'data_pribadi', 'data_tambahan', 'disiplin', 'identitas_organisasi', 'jenjang_posisi', 'metadata', 'payroll', 'riwayat_kepegawaian', 'struktur_organisasi', 'lainnya'))");
        DB::statement('ALTER TABLE master_kolom ADD CONSTRAINT master_kolom_urutan_check CHECK (urutan >= 1)');
        // Hanya satu kolom kunci pegawai (NIP)
        DB::statement('CREATE UNIQUE INDEX master_kolom_satu_kunci ON master_kolom (is_kunci) WHERE is_kunci');
        DB::statement("ALTER TABLE master_kolom_alias ADD CONSTRAINT master_kolom_alias_sumber_check CHECK (sumber IN ('seed', 'manual', 'rename', 'unggahan'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('master_kolom_alias');
        Schema::dropIfExists('master_kolom');
    }
};
