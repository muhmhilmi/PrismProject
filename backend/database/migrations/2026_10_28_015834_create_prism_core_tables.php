<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('entitas', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('nama')->unique();
            $table->timestamps();
        });

        Schema::create('divisi', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('kode', 20)->nullable()->unique();
            $table->string('nama');
            $table->foreignUuid('entitas_id')->constrained('entitas');
            $table->uuid('direktorat_id')->nullable(); // disiapkan, belum dipakai di v1
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['entitas_id', 'nama']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('pic_divisi');
            $table->foreignUuid('divisi_id')->nullable()->constrained('divisi');
            $table->boolean('is_active')->default(true);
        });

        Schema::create('divisi_riwayat', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('divisi_id')->constrained('divisi');
            $table->string('nama_lama');
            $table->string('nama_baru');
            $table->foreignId('diubah_oleh')->nullable()->constrained('users');
            $table->timestamp('berlaku_mulai');
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users');
            $table->string('action', 50);
            $table->string('object_type', 50)->nullable();
            $table->string('object_id', 64)->nullable();
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['object_type', 'object_id']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('divisi_riwayat');

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('divisi_id');
            $table->dropColumn(['role', 'is_active']);
        });

        Schema::dropIfExists('divisi');
        Schema::dropIfExists('entitas');
    }
};
