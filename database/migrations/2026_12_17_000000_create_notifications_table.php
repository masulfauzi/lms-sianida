<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notifikasi di aplikasi (saluran database Laravel), docs/RENCANA-FITUR-2.md Tahap B.
 *
 * Tabel sistem: tanpa soft delete. `notifiable` UUID karena users.id UUID. `type` berisi kunci
 * jenis notifikasi dari registri (mis. "tugas.baru"), bukan nama kelas. Index (notifiable, read_at)
 * untuk hitungan "belum dibaca" di lonceng yang diambil setiap request.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->uuidMorphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['notifiable_type', 'notifiable_id', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
