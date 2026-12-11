<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// PRD Addendum v2 (docs/PRD.md Bagian 37): filter baris & penyamaran kolom, permintaan
// data + penafsir ML, kamus sinonim, notifikasi in-app, template unduh, gerbang kualitas
// data, retensi, anomali unduhan, dan rantai hash audit log.
return new class extends Migration
{
    public function up(): void
    {
        // FR-130: kolom kategori yang nilainya boleh dipakai sebagai syarat baris & ringkasan.
        // Default hanya kolom "umum" bertema organisasi/jenjang — bukan nama, NIP, atau data pribadi.
        Schema::table('master_kolom', function (Blueprint $table) {
            $table->boolean('dapat_difilter')->default(false);
        });
        DB::table('master_kolom')
            ->where('klasifikasi', 'umum')
            ->whereIn('kategori', ['jenjang_posisi', 'identitas_organisasi', 'struktur_organisasi'])
            ->update(['dapat_difilter' => true]);

        // FR-131: kolom paket yang dikirim dalam bentuk tersamar (mis. 3201********0001)
        Schema::table('paket_kolom_isi', function (Blueprint $table) {
            $table->boolean('samarkan')->default(false);
        });

        Schema::create('permintaan_data', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('jenis', 20);
            $table->string('status', 12)->default('menunggu');
            $table->foreignId('user_id')->constrained('users');
            $table->foreignUuid('divisi_id')->constrained('divisi');
            $table->string('kebutuhan', 500)->nullable();
            $table->jsonb('kriteria')->nullable();
            $table->jsonb('kolom_diminta')->nullable();
            $table->string('mode', 10)->nullable();
            $table->foreignUuid('dataset_id')->nullable()->constrained('dataset');
            $table->foreignUuid('distribusi_id')->nullable()->constrained('distribusi');
            $table->foreignUuid('pemberian_akses_id')->nullable()->constrained('pemberian_akses');
            $table->text('tujuan');
            // Hasil penafsir ML apa adanya + status panggilan (ok / gagal / tidak_perlu)
            $table->jsonb('usulan')->nullable();
            $table->string('ml_status', 12)->default('tidak_perlu');
            $table->string('ml_versi', 40)->nullable();
            // Keputusan Admin HR
            $table->jsonb('keputusan')->nullable();
            $table->string('alasan_keputusan', 1000)->nullable();
            $table->foreignId('diputuskan_oleh')->nullable()->constrained('users');
            $table->timestamp('diputuskan_pada')->nullable();
            $table->foreignUuid('hasil_pemberian_akses_id')->nullable()->constrained('pemberian_akses');
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['divisi_id', 'created_at']);
        });
        // Nomor urut yang mudah disebut ("Permintaan #42")
        DB::statement('ALTER TABLE permintaan_data ADD COLUMN nomor bigserial UNIQUE');
        DB::statement("ALTER TABLE permintaan_data ADD CONSTRAINT permintaan_data_jenis_check CHECK (jenis IN ('akses_baru', 'perpanjangan', 'perubahan_cakupan', 'pencabutan'))");
        DB::statement("ALTER TABLE permintaan_data ADD CONSTRAINT permintaan_data_status_check CHECK (status IN ('menunggu', 'disetujui', 'ditolak', 'dibatalkan'))");
        DB::statement("ALTER TABLE permintaan_data ADD CONSTRAINT permintaan_data_ml_check CHECK (ml_status IN ('ok', 'gagal', 'tidak_perlu'))");
        DB::statement("ALTER TABLE permintaan_data ADD CONSTRAINT permintaan_data_mode_check CHECK (mode IS NULL OR mode IN ('recurring', 'sekali'))");
        // Keputusan selalu lengkap: siapa, kapan (BR-124)
        DB::statement("ALTER TABLE permintaan_data ADD CONSTRAINT permintaan_data_keputusan_check CHECK ((status IN ('disetujui', 'ditolak')) = (diputuskan_oleh IS NOT NULL AND diputuskan_pada IS NOT NULL))");

        // FR-131/FR-133: filter baris & asal permintaan pada akses divisi
        Schema::table('pemberian_akses', function (Blueprint $table) {
            $table->jsonb('filter_baris')->nullable();
            $table->foreignUuid('permintaan_data_id')->nullable()->constrained('permintaan_data');
        });

        // BR-125: akses hasil permintaan bersifat TAMBAHAN untuk tujuan tertentu, jadi tidak dihitung pada
        // batas 1 recurring aktif per divisi (BR-042) dan 1 distribusi aktif per dataset per divisi (BR-049).
        // Akses yang diberikan langsung oleh Admin HR tetap tunduk pada kedua batas itu.
        Schema::table('distribusi', function (Blueprint $table) {
            $table->boolean('dari_permintaan')->default(false);
        });
        DB::statement('DROP INDEX distribusi_aktif_unik');
        DB::statement("CREATE UNIQUE INDEX distribusi_aktif_unik ON distribusi (dataset_id, divisi_id) WHERE status = 'aktif' AND NOT dari_permintaan");
        DB::statement('DROP INDEX pemberian_akses_recurring_aktif_unik');
        DB::statement("CREATE UNIQUE INDEX pemberian_akses_recurring_aktif_unik ON pemberian_akses (divisi_id) WHERE mode = 'recurring' AND status = 'aktif' AND permintaan_data_id IS NULL");

        // FR-122: kamus istilah. Sinonim (frasa → teks pengganti) atau pemetaan (frasa → kolom+nilai)
        Schema::create('kamus_sinonim', function (Blueprint $table) {
            $table->id();
            $table->string('frasa', 200);
            $table->string('frasa_normal', 200);
            $table->string('ganti', 200)->nullable();
            $table->foreignId('master_kolom_id')->nullable()->constrained('master_kolom');
            $table->string('nilai', 255)->nullable();
            $table->string('sumber', 12)->default('manual');
            $table->foreignId('dibuat_oleh')->nullable()->constrained('users');
            $table->timestamps();

            $table->index('frasa_normal');
        });
        DB::statement('ALTER TABLE kamus_sinonim ADD CONSTRAINT kamus_sinonim_jenis_check CHECK ((ganti IS NOT NULL) <> (master_kolom_id IS NOT NULL AND nilai IS NOT NULL))');
        DB::statement("ALTER TABLE kamus_sinonim ADD CONSTRAINT kamus_sinonim_sumber_check CHECK (sumber IN ('manual', 'koreksi', 'awal'))");
        DB::statement('CREATE UNIQUE INDEX kamus_sinonim_unik ON kamus_sinonim (frasa_normal, COALESCE(master_kolom_id, 0), COALESCE(nilai, \'\'), COALESCE(ganti, \'\'))');

        // FR-123: contoh pelatihan pemeringkat ML dari keputusan Admin (fitur kandidat + diterima/tidak)
        Schema::create('ml_contoh', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('permintaan_data_id')->constrained('permintaan_data');
            $table->string('kolom', 80);
            $table->jsonb('fitur');
            $table->boolean('label');
            $table->timestamp('created_at')->useCurrent();
        });

        // FR-140: notifikasi in-app (tanpa email, sesuai constraint tanpa SMTP)
        Schema::create('notifikasi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users');
            $table->string('jenis', 40);
            $table->jsonb('data')->nullable();
            $table->string('tautan', 255)->nullable();
            // Pencegah duplikat untuk notifikasi terjadwal (mis. akses segera berakhir per distribusi)
            $table->string('kunci', 120)->nullable();
            $table->timestamp('dibaca_pada')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'dibaca_pada', 'created_at']);
            $table->unique(['user_id', 'jenis', 'kunci']);
        });

        // FR-152: konfigurasi unduh tersimpan milik PIC (kolom + filter)
        Schema::create('template_unduh', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users');
            $table->string('nama', 100);
            $table->jsonb('kolom')->nullable();
            $table->jsonb('filter')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'nama']);
        });

        // FR-110…FR-113: gerbang kualitas, pemisahan tugas, retensi
        Schema::table('dataset', function (Blueprint $table) {
            $table->jsonb('kualitas')->nullable();
            $table->foreignId('kualitas_dikonfirmasi_oleh')->nullable()->constrained('users');
            $table->timestamp('kualitas_dikonfirmasi_pada')->nullable();
            $table->string('alasan_konfirmasi_kualitas', 1000)->nullable();
            $table->timestamp('data_dimusnahkan_pada')->nullable();
        });

        // Bukti unduhan v2. ADD COLUMN dengan default konstan tidak menjalankan trigger baris,
        // jadi tabel tetap append-only.
        Schema::table('pernyataan_unduhan', function (Blueprint $table) {
            $table->jsonb('filter_baris')->nullable();
            $table->jsonb('kolom_disamarkan')->nullable();
            $table->boolean('terenkripsi')->default(false);
            $table->jsonb('anomali')->nullable();
        });
        DB::statement('CREATE INDEX pernyataan_unduhan_anomali ON pernyataan_unduhan (created_at) WHERE anomali IS NOT NULL');

        // FR-160: rantai hash audit. Setiap baris "disegel" sekali setelah commit:
        // hash = sha256(hash baris sebelumnya + isi baris). urutan_rantai = urutan penyegelan.
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->bigInteger('urutan_rantai')->nullable()->unique();
            $table->char('hash_sebelumnya', 64)->nullable();
            $table->char('hash', 64)->nullable();
        });
        DB::statement('CREATE INDEX audit_logs_belum_disegel ON audit_logs (id) WHERE urutan_rantai IS NULL');

        // Trigger append-only diganti: UPDATE hanya boleh untuk MENYEGEL baris yang belum disegel,
        // dan hanya mengisi tiga kolom rantai. Semua kolom isi harus tetap sama. DELETE/TRUNCATE tetap ditolak.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION prism_audit_hanya_segel() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'UPDATE'
                   AND OLD.urutan_rantai IS NULL AND OLD.hash IS NULL
                   AND NEW.urutan_rantai IS NOT NULL AND NEW.hash IS NOT NULL
                   AND NEW.id = OLD.id
                   AND NEW.user_id IS NOT DISTINCT FROM OLD.user_id
                   AND NEW.action = OLD.action
                   AND NEW.object_type IS NOT DISTINCT FROM OLD.object_type
                   AND NEW.object_id IS NOT DISTINCT FROM OLD.object_id
                   AND NEW.metadata::text IS NOT DISTINCT FROM OLD.metadata::text
                   AND NEW.ip_address IS NOT DISTINCT FROM OLD.ip_address
                   AND NEW.created_at = OLD.created_at THEN
                    RETURN NEW;
                END IF;
                RAISE EXCEPTION 'Tabel % bersifat append-only: % tidak diizinkan', TG_TABLE_NAME, TG_OP;
            END;
            $$ LANGUAGE plpgsql;

            DROP TRIGGER IF EXISTS audit_logs_tolak_ubah ON audit_logs;
            CREATE TRIGGER audit_logs_tolak_ubah
                BEFORE UPDATE OR DELETE ON audit_logs
                FOR EACH ROW EXECUTE FUNCTION prism_audit_hanya_segel();
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS audit_logs_tolak_ubah ON audit_logs;
            CREATE TRIGGER audit_logs_tolak_ubah
                BEFORE UPDATE OR DELETE ON audit_logs
                FOR EACH ROW EXECUTE FUNCTION prism_tolak_ubah();
            DROP FUNCTION IF EXISTS prism_audit_hanya_segel();
            SQL);
        DB::statement('DROP INDEX IF EXISTS audit_logs_belum_disegel');
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropColumn(['urutan_rantai', 'hash_sebelumnya', 'hash']);
        });

        DB::statement('DROP INDEX IF EXISTS pernyataan_unduhan_anomali');
        Schema::table('pernyataan_unduhan', function (Blueprint $table) {
            $table->dropColumn(['filter_baris', 'kolom_disamarkan', 'terenkripsi', 'anomali']);
        });
        Schema::table('dataset', function (Blueprint $table) {
            $table->dropConstrainedForeignId('kualitas_dikonfirmasi_oleh');
            $table->dropColumn(['kualitas', 'kualitas_dikonfirmasi_pada', 'alasan_konfirmasi_kualitas', 'data_dimusnahkan_pada']);
        });
        Schema::dropIfExists('template_unduh');
        Schema::dropIfExists('notifikasi');
        Schema::dropIfExists('ml_contoh');
        Schema::dropIfExists('kamus_sinonim');
        DB::statement('DROP INDEX distribusi_aktif_unik');
        DB::statement("CREATE UNIQUE INDEX distribusi_aktif_unik ON distribusi (dataset_id, divisi_id) WHERE status = 'aktif'");
        DB::statement('DROP INDEX pemberian_akses_recurring_aktif_unik');
        DB::statement("CREATE UNIQUE INDEX pemberian_akses_recurring_aktif_unik ON pemberian_akses (divisi_id) WHERE mode = 'recurring' AND status = 'aktif'");
        Schema::table('distribusi', function (Blueprint $table) {
            $table->dropColumn('dari_permintaan');
        });
        Schema::table('pemberian_akses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('permintaan_data_id');
            $table->dropColumn('filter_baris');
        });
        Schema::dropIfExists('permintaan_data');
        Schema::table('paket_kolom_isi', function (Blueprint $table) {
            $table->dropColumn('samarkan');
        });
        Schema::table('master_kolom', function (Blueprint $table) {
            $table->dropColumn('dapat_difilter');
        });
    }
};
