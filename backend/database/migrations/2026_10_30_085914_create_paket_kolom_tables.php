<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Paket kolom: daftar kolom Master Kolom milik satu akses divisi. Tidak dibagikan antardivisi,
// dan tidak punya nama atau status sendiri; aktif atau tidaknya mengikuti akses pemiliknya.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('paket_kolom', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('dibuat_oleh')->nullable()->constrained('users');
            $table->timestamps();
        });

        Schema::create('paket_kolom_isi', function (Blueprint $table) {
            $table->foreignUuid('paket_kolom_id')->constrained('paket_kolom');
            $table->foreignId('master_kolom_id')->constrained('master_kolom');
            $table->timestamp('created_at')->useCurrent();

            $table->primary(['paket_kolom_id', 'master_kolom_id']);
            // Mencari paket mana saja yang memakai suatu kolom
            $table->index('master_kolom_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('paket_kolom_isi');
        Schema::dropIfExists('paket_kolom');
    }
};
