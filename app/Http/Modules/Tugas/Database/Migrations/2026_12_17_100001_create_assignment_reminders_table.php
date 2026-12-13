<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catatan pengingat tenggat yang sudah dikirim (docs/RENCANA-FITUR-2.md Tahap B). Index unik
 * (assignment_id, siswa_id, jenis) menjamin tiap pengingat paling banyak sekali, juga bila scheduler
 * atau worker berjalan tumpang tindih: baris dimasukkan (insert-or-ignore) sebelum notifikasi dibuat.
 *
 * Tabel teknis (log), bukan data domain: tanpa soft delete agar index unik berlaku mutlak; baris ikut
 * terhapus bila tugas/siswa dihapus permanen.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assignment_reminders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('assignment_id')->constrained('assignments')->cascadeOnDelete();
            $table->foreignUuid('siswa_id')->constrained('users')->cascadeOnDelete();
            $table->string('jenis', 10);
            $table->timestamp('dikirim_pada');

            $table->unique(['assignment_id', 'siswa_id', 'jenis']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assignment_reminders');
    }
};
