<?php

/*
 * Supabase membuka tabel di skema "public" lewat Data API (PostgREST/GraphQL) untuk peran
 * anon/authenticated bila hak aksesnya ada. PRISM hanya diakses lewat Laravel, jadi semua hak
 * peran itu dicabut — termasuk untuk tabel yang dibuat migrasi berikutnya (default privileges).
 * Dijalankan entrypoint setiap start; aman diulang. Di PostgreSQL biasa (tanpa peran Supabase)
 * script ini tidak melakukan apa pun.
 */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$folderApp = getenv('APP_DIR') ?: '/app';

require $folderApp.'/vendor/autoload.php';

$app = require $folderApp.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$peran = array_map(
    static fn (object $baris): string => $baris->rolname,
    DB::select("SELECT rolname FROM pg_roles WHERE rolname IN ('anon', 'authenticated') ORDER BY rolname"),
);

if ($peran === []) {
    fwrite(STDOUT, "Data API: peran Supabase tidak ditemukan, dilewati.\n");

    exit(0);
}

$daftar = implode(', ', $peran);

DB::unprepared(<<<SQL
    REVOKE ALL ON ALL TABLES IN SCHEMA public FROM {$daftar};
    REVOKE ALL ON ALL SEQUENCES IN SCHEMA public FROM {$daftar};
    ALTER DEFAULT PRIVILEGES IN SCHEMA public REVOKE ALL ON TABLES FROM {$daftar};
    ALTER DEFAULT PRIVILEGES IN SCHEMA public REVOKE ALL ON SEQUENCES FROM {$daftar};
    SQL);

fwrite(STDOUT, "Data API: akses {$daftar} ke tabel PRISM ditutup.\n");
