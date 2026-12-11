<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Audit log append-only di level database (FR-081, BR-056). Model AuditLog
// sudah menolak update/delete, tetapi query builder atau SQL langsung bisa
// melewati model; trigger ini menolak semuanya, termasuk TRUNCATE.
// Fungsi prism_tolak_ubah() juga akan dipakai tabel pernyataan_unduhan.
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION prism_tolak_ubah() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'Tabel % bersifat append-only: % tidak diizinkan', TG_TABLE_NAME, TG_OP;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER audit_logs_tolak_ubah
                BEFORE UPDATE OR DELETE ON audit_logs
                FOR EACH ROW EXECUTE FUNCTION prism_tolak_ubah();

            CREATE TRIGGER audit_logs_tolak_truncate
                BEFORE TRUNCATE ON audit_logs
                FOR EACH STATEMENT EXECUTE FUNCTION prism_tolak_ubah();
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS audit_logs_tolak_truncate ON audit_logs;
            DROP TRIGGER IF EXISTS audit_logs_tolak_ubah ON audit_logs;
            DROP FUNCTION IF EXISTS prism_tolak_ubah();
            SQL);
    }
};
