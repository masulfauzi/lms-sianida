<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lampiran bersama (core): dipakai materi, tugas, dan jawaban siswa (docs/RENCANA-LMS.md).
 * `attachable_type` berisi alias morph map (mis. "materi"), bukan nama kelas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attachments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuidMorphs('attachable');
            $table->string('disk', 50);
            $table->string('path')->unique();
            $table->string('nama_asli');
            $table->string('mime', 150);
            $table->unsignedBigInteger('ukuran');
            $table->foreignUuid('diunggah_oleh')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes(precision: 6);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attachments');
    }
};
