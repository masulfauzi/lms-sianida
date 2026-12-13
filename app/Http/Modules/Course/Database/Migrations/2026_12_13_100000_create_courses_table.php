<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Setelah tahun_ajaran (modul Periode, hulu) dan users (core).
        Schema::create('courses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tahun_ajaran_id')->constrained('tahun_ajaran')->restrictOnDelete();
            $table->string('nama', 150);
            $table->string('kode', 30)->nullable();
            $table->text('deskripsi')->nullable();
            $table->string('cover')->nullable();
            $table->foreignUuid('dibuat_oleh')->constrained('users')->restrictOnDelete();
            $table->string('status', 10)->default('draft'); // draft/terbit/arsip
            $table->string('kode_gabung', 12);
            $table->boolean('gabung_aktif')->default(true);
            $table->timestamps();
            $table->softDeletes(precision: 6);

            // Kode gabung unik hanya di antara course aktif.
            $table->uniqueActive('kode_gabung');
            $table->index(['tahun_ajaran_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('courses');
    }
};
