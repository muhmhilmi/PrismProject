<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Ditambahkan dengan default false agar user yang SUDAH ada (hanya ada di
            // database development) tidak terkunci saat fitur wajib ganti password aktif.
            $table->boolean('must_change_password')->default(false);
            $table->timestamp('password_changed_at')->nullable();
            $table->timestamp('last_login_at')->nullable();

            // PostgreSQL tidak otomatis membuat index untuk foreign key
            $table->index('divisi_id');
        });

        // Setelah itu default menjadi true: setiap user BARU (termasuk Admin HR dari
        // seeder di instalasi baru) wajib mengganti password saat login pertama (BR-015, A-17)
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('must_change_password')->default(true)->change();
        });

        DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('admin_hr', 'pic_divisi', 'pimpinan'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_role_check');

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['divisi_id']);
            $table->dropColumn(['must_change_password', 'password_changed_at', 'last_login_at']);
        });
    }
};
