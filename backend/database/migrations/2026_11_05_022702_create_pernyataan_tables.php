<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Pernyataan kerahasiaan berversi (FR-062) dan bukti setiap unduhan (FR-061, FR-063).
// Bukti unduhan append-only di level database (BR-056); template tidak dapat diubah,
// hanya dinonaktifkan saat versi baru dibuat (BR-057).
//
// pernyataan_unduhan sudah disiapkan untuk unduhan Pimpinan (A-04 v1.1, keputusan
// 2026-11-05): distribusi/divisi/paket boleh kosong untuk baris Pimpinan, tetapi
// wajib untuk baris PIC. Fitur unduh Pimpinan (FR-065) tetap menunggu OQ-11.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pernyataan_template', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('versi')->unique();
            $table->text('isi_id');
            $table->text('isi_en');
            $table->boolean('is_active')->default(false);
            // NULL untuk versi 1 dari seeder
            $table->foreignId('dibuat_oleh')->nullable()->constrained('users');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('pernyataan_unduhan', function (Blueprint $table) {
            // Dicantumkan di file unduhan (FR-064)
            $table->uuid('id')->primary();
            $table->foreignUuid('distribusi_id')->nullable()->constrained('distribusi');
            $table->foreignId('user_id')->constrained('users');
            $table->string('peran_pengunduh', 12);
            $table->foreignUuid('divisi_id')->nullable()->constrained('divisi');
            // Nama divisi saat unduh, tetap walau divisi diganti nama (BR-006)
            $table->string('divisi_nama')->nullable();
            $table->foreignUuid('dataset_id')->constrained('dataset');
            $table->foreignUuid('paket_kolom_id')->nullable()->constrained('paket_kolom');
            $table->foreignUuid('pernyataan_template_id')->constrained('pernyataan_template');
            $table->unsignedInteger('pernyataan_versi');
            // Bahasa teks pernyataan yang ditampilkan saat menyetujui
            $table->string('bahasa', 2);
            $table->boolean('setuju');
            $table->text('tujuan_penggunaan');
            // [{"kode": "nip", "nama": "NIP"}, ...] — tanpa nilai data
            $table->jsonb('kolom_diunduh');
            $table->unsignedInteger('jumlah_baris');
            $table->string('nama_file');
            $table->char('hash_file', 64);
            $table->string('ip_address', 45);
            $table->string('user_agent', 500)->nullable();
            // Waktu menyetujui pernyataan = waktu unduh
            $table->timestamp('created_at')->useCurrent();

            $table->index(['divisi_id', 'created_at']);
            $table->index(['user_id', 'created_at']);
            $table->index('dataset_id');
            $table->index('distribusi_id');
        });

        // BR-057: tepat satu template aktif
        DB::statement('CREATE UNIQUE INDEX pernyataan_template_satu_aktif ON pernyataan_template (is_active) WHERE is_active');
        DB::statement('ALTER TABLE pernyataan_template ADD CONSTRAINT pernyataan_template_versi_check CHECK (versi >= 1)');

        DB::statement("ALTER TABLE pernyataan_unduhan ADD CONSTRAINT pernyataan_unduhan_peran_check CHECK (peran_pengunduh IN ('pic_divisi', 'pimpinan'))");
        // Unduhan PIC selalu lewat distribusi divisinya
        DB::statement("ALTER TABLE pernyataan_unduhan ADD CONSTRAINT pernyataan_unduhan_pic_check CHECK (peran_pengunduh <> 'pic_divisi' OR (distribusi_id IS NOT NULL AND divisi_id IS NOT NULL AND divisi_nama IS NOT NULL AND paket_kolom_id IS NOT NULL))");
        DB::statement("ALTER TABLE pernyataan_unduhan ADD CONSTRAINT pernyataan_unduhan_bahasa_check CHECK (bahasa IN ('id', 'en'))");
        DB::statement('ALTER TABLE pernyataan_unduhan ADD CONSTRAINT pernyataan_unduhan_setuju_check CHECK (setuju)');
        // BR-053: 20–500 karakter setelah dipangkas (dipangkas sebelum disimpan)
        DB::statement('ALTER TABLE pernyataan_unduhan ADD CONSTRAINT pernyataan_unduhan_tujuan_check CHECK (char_length(tujuan_penggunaan) BETWEEN 20 AND 500)');

        DB::unprepared(<<<'SQL'
            -- Template: isi tidak pernah berubah; satu-satunya perubahan yang sah adalah
            -- menonaktifkan versi aktif saat versi baru dibuat (BR-057)
            CREATE OR REPLACE FUNCTION prism_template_hanya_nonaktifkan() RETURNS trigger AS $$
            BEGIN
                IF NEW.id = OLD.id AND NEW.versi = OLD.versi AND NEW.isi_id = OLD.isi_id AND NEW.isi_en = OLD.isi_en
                   AND NEW.dibuat_oleh IS NOT DISTINCT FROM OLD.dibuat_oleh AND NEW.created_at = OLD.created_at
                   AND OLD.is_active AND NOT NEW.is_active THEN
                    RETURN NEW;
                END IF;
                RAISE EXCEPTION 'Template pernyataan tidak dapat diubah; buat versi baru';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER pernyataan_template_tolak_ubah
                BEFORE UPDATE ON pernyataan_template
                FOR EACH ROW EXECUTE FUNCTION prism_template_hanya_nonaktifkan();

            CREATE TRIGGER pernyataan_template_tolak_hapus
                BEFORE DELETE ON pernyataan_template
                FOR EACH ROW EXECUTE FUNCTION prism_tolak_ubah();

            CREATE TRIGGER pernyataan_template_tolak_truncate
                BEFORE TRUNCATE ON pernyataan_template
                FOR EACH STATEMENT EXECUTE FUNCTION prism_tolak_ubah();

            -- Bukti unduhan append-only (BR-056), fungsi yang sama dengan audit_logs
            CREATE TRIGGER pernyataan_unduhan_tolak_ubah
                BEFORE UPDATE OR DELETE ON pernyataan_unduhan
                FOR EACH ROW EXECUTE FUNCTION prism_tolak_ubah();

            CREATE TRIGGER pernyataan_unduhan_tolak_truncate
                BEFORE TRUNCATE ON pernyataan_unduhan
                FOR EACH STATEMENT EXECUTE FUNCTION prism_tolak_ubah();
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('pernyataan_unduhan');
        Schema::dropIfExists('pernyataan_template');
        DB::unprepared('DROP FUNCTION IF EXISTS prism_template_hanya_nonaktifkan()');
    }
};
