<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('material_views', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('material_id')->constrained('materials')->restrictOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('pertama_dibuka');
            $table->timestamp('terakhir_dibuka');
            $table->timestamp('selesai_pada')->nullable();
            $table->timestamps();
            $table->softDeletes(precision: 6);

            // Satu baris aktif per siswa per materi; baris terhapus dipulihkan, bukan diduplikasi.
            $table->uniqueActive(['material_id', 'user_id']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('material_views');
    }
};
