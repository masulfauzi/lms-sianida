<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('course_sections', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('course_id')->constrained('courses')->restrictOnDelete();
            $table->string('judul', 150);
            $table->text('deskripsi')->nullable();
            $table->unsignedInteger('urutan');
            $table->boolean('tampil')->default(true);
            $table->timestamp('tampil_mulai')->nullable();
            $table->timestamps();
            $table->softDeletes(precision: 6);

            $table->index(['course_id', 'urutan']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('course_sections');
    }
};
