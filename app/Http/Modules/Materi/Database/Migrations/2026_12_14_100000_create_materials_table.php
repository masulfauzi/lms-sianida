<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('materials', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('section_id')->constrained('course_sections')->restrictOnDelete();
            $table->string('judul', 200);
            $table->string('jenis', 20);
            // HTML yang sudah disanitasi di server (RichTextSanitizer).
            $table->mediumText('isi')->nullable();
            $table->string('url', 2048)->nullable();
            // Satu ruang urutan per section, dibagi dengan tugas (SectionItemService modul Course).
            $table->unsignedInteger('urutan');
            $table->boolean('terbit')->default(false);
            $table->foreignUuid('dibuat_oleh')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes(precision: 6);

            $table->index(['section_id', 'urutan']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('materials');
    }
};
