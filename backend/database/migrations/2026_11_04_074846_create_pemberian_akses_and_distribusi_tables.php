<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Pemberian akses: kewenangan divisi menerima kolom suatu paket, recurring (setiap
// dataset terbit) atau sekali (satu dataset). Distribusi: hak unduh konkret satu divisi
// atas satu dataset, berlaku 7 hari (FR-050…053).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pemberian_akses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('divisi_id')->constrained('divisi');
            $table->foreignUuid('paket_kolom_id')->constrained('paket_kolom');
            $table->string('mode', 10);
            // Hanya untuk mode sekali (BR-041)
            $table->foreignUuid('dataset_id')->nullable()->constrained('dataset');
            $table->string('status', 10)->default('aktif');
            $table->string('catatan', 500)->nullable();
            $table->foreignId('diberikan_oleh')->constrained('users');
            $table->foreignId('dicabut_oleh')->nullable()->constrained('users');
            $table->timestamp('dicabut_pada')->nullable();
            $table->string('alasan_cabut', 500)->nullable();
            $table->timestamps();

            $table->index(['status', 'mode']);
            $table->index('divisi_id');
            $table->index('dataset_id');
        });

        Schema::create('distribusi', function (Blueprint $table) {
            // Dipakai di URL unduh
            $table->uuid('id')->primary();
            $table->foreignUuid('pemberian_akses_id')->constrained('pemberian_akses');
            $table->foreignUuid('dataset_id')->constrained('dataset');
            // Salinan dari pemberian akses agar filter per divisi/paket cepat
            $table->foreignUuid('divisi_id')->constrained('divisi');
            $table->foreignUuid('paket_kolom_id')->constrained('paket_kolom');
            $table->timestamp('tersedia_pada');
            $table->timestamp('berlaku_sampai');
            $table->string('status', 12)->default('aktif');
            $table->timestamp('status_berubah_pada')->nullable();
            $table->timestamps();

            // Satu distribusi per pemberian per dataset (BR-045)
            $table->unique(['pemberian_akses_id', 'dataset_id']);
            $table->index(['divisi_id', 'status']);
            $table->index(['status', 'berlaku_sampai']);
            $table->index('dataset_id');
        });

        DB::statement("ALTER TABLE pemberian_akses ADD CONSTRAINT pemberian_akses_mode_check CHECK (mode IN ('recurring', 'sekali'))");
        DB::statement("ALTER TABLE pemberian_akses ADD CONSTRAINT pemberian_akses_status_check CHECK (status IN ('aktif', 'dicabut', 'selesai'))");
        // BR-041: sekali selalu menunjuk satu dataset, recurring tidak pernah
        DB::statement("ALTER TABLE pemberian_akses ADD CONSTRAINT pemberian_akses_dataset_check CHECK ((mode = 'sekali') = (dataset_id IS NOT NULL))");
        // Pencabutan selalu lengkap: pelaku, waktu, alasan (BR-047)
        DB::statement("ALTER TABLE pemberian_akses ADD CONSTRAINT pemberian_akses_cabut_check CHECK ((status = 'dicabut') = (dicabut_oleh IS NOT NULL AND dicabut_pada IS NOT NULL AND alasan_cabut IS NOT NULL))");
        // Paket kolom pribadi: satu paket hanya dimiliki satu akses divisi
        DB::statement('CREATE UNIQUE INDEX pemberian_akses_paket_kolom_unik ON pemberian_akses (paket_kolom_id)');
        // BR-042: satu recurring aktif per divisi
        DB::statement("CREATE UNIQUE INDEX pemberian_akses_recurring_aktif_unik ON pemberian_akses (divisi_id) WHERE mode = 'recurring' AND status = 'aktif'");

        DB::statement("ALTER TABLE distribusi ADD CONSTRAINT distribusi_status_check CHECK (status IN ('aktif', 'kedaluwarsa', 'dicabut'))");
        DB::statement('ALTER TABLE distribusi ADD CONSTRAINT distribusi_masa_berlaku_check CHECK (berlaku_sampai > tersedia_pada)');
        // BR-049: satu distribusi aktif per (dataset, divisi)
        DB::statement("CREATE UNIQUE INDEX distribusi_aktif_unik ON distribusi (dataset_id, divisi_id) WHERE status = 'aktif'");
    }

    public function down(): void
    {
        Schema::dropIfExists('distribusi');
        Schema::dropIfExists('pemberian_akses');
    }
};
