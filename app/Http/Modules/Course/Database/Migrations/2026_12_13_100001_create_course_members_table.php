<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('course_members', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('course_id')->constrained('courses')->restrictOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->restrictOnDelete();
            $table->string('peran', 10); // guru/siswa
            $table->string('cara_masuk', 12); // kode/ditambahkan
            $table->foreignUuid('ditambahkan_oleh')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('bergabung_pada');
            $table->timestamps();
            $table->softDeletes(precision: 6);

            // Satu keanggotaan aktif per (course, user); baris lama dipulihkan bila masuk lagi.
            $table->uniqueActive(['course_id', 'user_id']);
            $table->index(['user_id', 'peran']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('course_members');
    }
};
