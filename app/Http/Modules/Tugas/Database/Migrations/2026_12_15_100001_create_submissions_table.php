<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('submissions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('assignment_id')->constrained('assignments')->restrictOnDelete();
            $table->foreignUuid('siswa_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 20)->default('belum');
            // Teks biasa (bukan HTML); ditampilkan apa adanya (di-escape) di frontend.
            $table->mediumText('jawaban_teks')->nullable();
            $table->timestamp('dikumpulkan_pada')->nullable();
            $table->boolean('terlambat')->default(false);
            $table->decimal('nilai', 6, 2)->nullable();
            $table->text('umpan_balik')->nullable();
            $table->foreignUuid('dinilai_oleh')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('dinilai_pada')->nullable();
            $table->timestamps();
            $table->softDeletes(precision: 6);

            // Satu baris aktif per siswa per tugas; baris terhapus dipulihkan, bukan diduplikasi.
            $table->uniqueActive(['assignment_id', 'siswa_id']);
            $table->index(['siswa_id', 'status']);
            $table->index(['assignment_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('submissions');
    }
};
