<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Mencari nama divisi yang berlaku pada waktu tertentu (BR-006)
        Schema::table('divisi_riwayat', function (Blueprint $table) {
            $table->index(['divisi_id', 'berlaku_mulai']);
        });

        // Filter audit log per aksi atau per user, diurutkan waktu (FR-080)
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->index(['action', 'created_at']);
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex(['action', 'created_at']);
            $table->dropIndex(['user_id', 'created_at']);
        });

        Schema::table('divisi_riwayat', function (Blueprint $table) {
            $table->dropIndex(['divisi_id', 'berlaku_mulai']);
        });
    }
};
