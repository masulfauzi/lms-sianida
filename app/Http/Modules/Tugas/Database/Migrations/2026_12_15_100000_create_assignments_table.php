<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assignments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('section_id')->constrained('course_sections')->restrictOnDelete();
            $table->string('judul', 200);
            // HTML yang sudah disanitasi di server (RichTextSanitizer).
            $table->mediumText('instruksi')->nullable();
            $table->string('cara_kumpul', 20);
            $table->timestamp('dibuka_pada')->nullable();
            $table->timestamp('tenggat')->nullable();
            $table->boolean('boleh_terlambat')->default(false);
            $table->timestamp('batas_terlambat')->nullable();
            // Bilangan bulat 1..1000; nilai siswa boleh desimal (submissions.nilai).
            $table->unsignedSmallInteger('nilai_maks')->default(100);
            // Daftar ekstensi (JSON) yang diterima, bagian dari config lampiran.ekstensi; null = semua.
            $table->json('jenis_file')->nullable();
            // Jumlah berkas maksimum per jawaban siswa; null = lampiran.maks_per_unggah.
            $table->unsignedTinyInteger('maks_file')->nullable();
            // Satu ruang urutan per section, dibagi dengan materi (SectionItemService modul Course).
            $table->unsignedInteger('urutan');
            $table->boolean('terbit')->default(false);
            $table->foreignUuid('dibuat_oleh')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes(precision: 6);

            $table->index(['section_id', 'urutan']);
            $table->index('tenggat');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assignments');
    }
};
