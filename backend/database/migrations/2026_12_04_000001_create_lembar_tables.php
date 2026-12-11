<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * v3 (keputusan pemilik produk 2026-12-04): satu file Excel bulanan berisi banyak sheet, dan setiap
 * sheet adalah JENIS DATA (lembar) tersendiri dengan kolom & hak akses sendiri. Menggantikan BR-035
 * ("hanya sheet pertama").
 *
 * - lembar: jenis data, dikenali dari nama sheet lewat lembar_alias (seperti kolom lewat alias).
 *   Tepat satu lembar utama (data pokok pegawai): syarat pegawai (filter baris) disusun dari kolomnya
 *   dan diteruskan ke lembar lain lewat NIP (kolom_kunci_id).
 * - master_kolom & master_kolom_alias milik satu lembar; kode kolom tetap unik global.
 * - dataset_lembar: sheet yang ada di satu file unggahan beserta pemetaannya.
 * - dataset_baris.lembar_id + nip (untuk meneruskan syarat pegawai antar-lembar).
 * - dataset.impor_status/impor_galat + tabel impor_progres: impor file besar di latar belakang.
 *
 * Data lama: semua kolom, alias, dan baris menjadi milik lembar utama "Data Pegawai".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lembar', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 60)->unique();
            $table->string('nama', 150);
            $table->text('keterangan')->nullable();
            $table->integer('urutan')->default(0);
            $table->boolean('is_utama')->default(false);
            $table->boolean('is_active')->default(true);
            // Kolom NIP di lembar ini; null = lembar tanpa kunci pegawai (mis. sheet referensi)
            $table->foreignId('kolom_kunci_id')->nullable();
            $table->foreignUuid('dibuat_dari_dataset_id')->nullable()->constrained('dataset');
            $table->timestamps();
        });
        DB::statement('CREATE UNIQUE INDEX lembar_satu_utama ON lembar (is_utama) WHERE is_utama');

        Schema::create('lembar_alias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lembar_id')->constrained('lembar');
            $table->string('nama');
            $table->string('nama_normal')->unique();
            $table->string('sumber', 20)->default('admin');
            $table->timestamp('created_at')->nullable();
        });

        // Lembar utama untuk data yang sudah ada
        $utama = DB::table('lembar')->insertGetId([
            'kode' => 'data_pegawai', 'nama' => 'Data Pegawai', 'urutan' => 1, 'is_utama' => true, 'is_active' => true,
            'kolom_kunci_id' => DB::table('master_kolom')->where('is_kunci', true)->value('id'),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach (['Data Pegawai', 'Sheet1', 'Data Pokok'] as $nama) {
            DB::table('lembar_alias')->insert(['lembar_id' => $utama, 'nama' => $nama, 'nama_normal' => mb_strtolower($nama), 'sumber' => 'sistem', 'created_at' => now()]);
        }

        Schema::table('master_kolom', function (Blueprint $table) {
            $table->foreignId('lembar_id')->nullable()->constrained('lembar');
        });
        DB::table('master_kolom')->update(['lembar_id' => $utama]);
        DB::statement('ALTER TABLE master_kolom ALTER COLUMN lembar_id SET NOT NULL');
        Schema::table('lembar', function (Blueprint $table) {
            $table->foreign('kolom_kunci_id')->references('id')->on('master_kolom');
        });

        // Header yang sama (mis. "NIP") boleh ada di banyak lembar
        Schema::table('master_kolom_alias', function (Blueprint $table) {
            $table->foreignId('lembar_id')->nullable()->constrained('lembar');
        });
        DB::table('master_kolom_alias')->update(['lembar_id' => $utama]);
        DB::statement('ALTER TABLE master_kolom_alias ALTER COLUMN lembar_id SET NOT NULL');
        Schema::table('master_kolom_alias', function (Blueprint $table) {
            $table->dropUnique(['nama_normal']);
            $table->unique(['lembar_id', 'nama_normal']);
        });

        Schema::create('dataset_lembar', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('dataset_id')->constrained('dataset');
            // Urutan sheet di file, mulai 1
            $table->smallInteger('posisi');
            $table->string('nama_sheet');
            // dikenal / baru / nonaktif saat unggah; lembar_baru / alias / abaikan setelah keputusan Admin
            $table->string('status_pemetaan', 12);
            $table->foreignId('lembar_id')->nullable()->constrained('lembar');
            $table->integer('jumlah_baris')->nullable();
            $table->jsonb('ringkasan_validasi')->nullable();
            $table->jsonb('kolom_hilang')->nullable();

            $table->unique(['dataset_id', 'posisi']);
        });
        DB::statement("ALTER TABLE dataset_lembar ADD CONSTRAINT dataset_lembar_status_check CHECK (status_pemetaan IN ('dikenal', 'baru', 'nonaktif', 'lembar_baru', 'alias', 'abaikan'))");
        DB::statement('CREATE UNIQUE INDEX dataset_lembar_unik ON dataset_lembar (dataset_id, lembar_id) WHERE lembar_id IS NOT NULL');

        // Dataset lama: satu sheet yang dipetakan ke lembar utama
        DB::statement("INSERT INTO dataset_lembar (dataset_id, posisi, nama_sheet, status_pemetaan, lembar_id, jumlah_baris, ringkasan_validasi, kolom_hilang)
            SELECT id, 1, 'Sheet1', 'dikenal', {$utama}, jumlah_baris, ringkasan_validasi, kolom_hilang FROM dataset");

        Schema::table('dataset_kolom', function (Blueprint $table) {
            $table->foreignId('dataset_lembar_id')->nullable()->constrained('dataset_lembar')->cascadeOnDelete();
            $table->dropUnique(['dataset_id', 'posisi']);
        });
        DB::statement('UPDATE dataset_kolom k SET dataset_lembar_id = l.id FROM dataset_lembar l WHERE l.dataset_id = k.dataset_id');
        DB::statement('ALTER TABLE dataset_kolom ALTER COLUMN dataset_lembar_id SET NOT NULL');
        Schema::table('dataset_kolom', function (Blueprint $table) {
            $table->unique(['dataset_lembar_id', 'posisi']);
        });

        Schema::table('dataset_baris', function (Blueprint $table) {
            $table->foreignId('lembar_id')->nullable()->constrained('lembar');
            $table->string('nip', 50)->nullable();
        });
        DB::table('dataset_baris')->update(['lembar_id' => $utama]);
        $kunci = DB::table('master_kolom')->where('is_kunci', true)->value('kode');
        if ($kunci !== null) {
            DB::statement('UPDATE dataset_baris SET nip = left(data ->> ?, 50)', [$kunci]);
        }
        DB::statement('ALTER TABLE dataset_baris ALTER COLUMN lembar_id SET NOT NULL');
        Schema::table('dataset_baris', function (Blueprint $table) {
            $table->dropUnique(['dataset_id', 'nomor_baris']);
            $table->unique(['dataset_id', 'lembar_id', 'nomor_baris']);
            $table->index(['dataset_id', 'lembar_id', 'nip']);
        });

        // Kompatibilitas: penulisan lama tanpa lembar (seeder, test, skrip) otomatis ke lembar utama.
        // Jalur impor v3 selalu mengisi lembar_id & nip sendiri, jadi tidak ada lookup per baris di sana.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION prism_lembar_bawaan() RETURNS trigger AS $$
            DECLARE kunci text;
            BEGIN
                IF NEW.lembar_id IS NULL THEN
                    IF TG_TABLE_NAME = 'master_kolom_alias' THEN
                        SELECT lembar_id INTO NEW.lembar_id FROM master_kolom WHERE id = NEW.master_kolom_id;
                    ELSE
                        SELECT id INTO NEW.lembar_id FROM lembar WHERE is_utama;
                        -- Bersarang: NEW.nip hanya ada di dataset_baris
                        IF TG_TABLE_NAME = 'dataset_baris' THEN
                            IF NEW.nip IS NULL THEN
                                SELECT kode INTO kunci FROM master_kolom WHERE id = (SELECT kolom_kunci_id FROM lembar WHERE is_utama);
                                IF kunci IS NOT NULL THEN NEW.nip := left(NEW.data ->> kunci, 50); END IF;
                            END IF;
                        END IF;
                    END IF;
                END IF;
                RETURN NEW;
            END $$ LANGUAGE plpgsql;
            CREATE TRIGGER master_kolom_lembar_bawaan BEFORE INSERT ON master_kolom FOR EACH ROW EXECUTE FUNCTION prism_lembar_bawaan();
            CREATE TRIGGER master_kolom_alias_lembar_bawaan BEFORE INSERT ON master_kolom_alias FOR EACH ROW EXECUTE FUNCTION prism_lembar_bawaan();
            CREATE TRIGGER dataset_baris_lembar_bawaan BEFORE INSERT ON dataset_baris FOR EACH ROW EXECUTE FUNCTION prism_lembar_bawaan();
        SQL);

        Schema::table('dataset', function (Blueprint $table) {
            // null = tidak ada impor latar; antre / berjalan / gagal
            $table->string('impor_status', 10)->nullable();
            $table->jsonb('impor_galat')->nullable();
        });
        // Ditulis lewat koneksi terpisah selagi transaksi impor berjalan, jadi sengaja tanpa FK
        // (baris dataset sedang dikunci transaksi impor)
        Schema::create('impor_progres', function (Blueprint $table) {
            $table->uuid('dataset_id')->primary();
            $table->jsonb('progres');
            $table->timestamp('updated_at');
        });
        DB::statement("ALTER TABLE dataset ADD CONSTRAINT dataset_impor_status_check CHECK (impor_status IS NULL OR impor_status IN ('antre', 'berjalan', 'gagal'))");
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS master_kolom_lembar_bawaan ON master_kolom;
            DROP TRIGGER IF EXISTS master_kolom_alias_lembar_bawaan ON master_kolom_alias;
            DROP TRIGGER IF EXISTS dataset_baris_lembar_bawaan ON dataset_baris;
            DROP FUNCTION IF EXISTS prism_lembar_bawaan();');
        Schema::dropIfExists('impor_progres');
        Schema::table('dataset', function (Blueprint $table) {
            $table->dropColumn(['impor_status', 'impor_galat']);
        });
        Schema::table('dataset_baris', function (Blueprint $table) {
            $table->dropUnique(['dataset_id', 'lembar_id', 'nomor_baris']);
            $table->dropIndex(['dataset_id', 'lembar_id', 'nip']);
            $table->dropConstrainedForeignId('lembar_id');
            $table->dropColumn('nip');
            $table->unique(['dataset_id', 'nomor_baris']);
        });
        Schema::table('dataset_kolom', function (Blueprint $table) {
            $table->dropUnique(['dataset_lembar_id', 'posisi']);
            $table->dropConstrainedForeignId('dataset_lembar_id');
            $table->unique(['dataset_id', 'posisi']);
        });
        Schema::dropIfExists('dataset_lembar');
        Schema::table('master_kolom_alias', function (Blueprint $table) {
            $table->dropUnique(['lembar_id', 'nama_normal']);
            $table->dropConstrainedForeignId('lembar_id');
            $table->unique('nama_normal');
        });
        Schema::table('lembar', function (Blueprint $table) {
            $table->dropForeign(['kolom_kunci_id']);
        });
        Schema::table('master_kolom', function (Blueprint $table) {
            $table->dropConstrainedForeignId('lembar_id');
        });
        Schema::dropIfExists('lembar_alias');
        Schema::dropIfExists('lembar');
    }
};
