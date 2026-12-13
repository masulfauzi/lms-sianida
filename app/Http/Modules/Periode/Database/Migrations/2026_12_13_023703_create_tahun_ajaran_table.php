<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tahun_ajaran', function (Blueprint $table) {
            // Konvensi tabel domain (docs/RENCANA-LMS.md): UUID + soft delete.
            $table->uuid('id')->primary();
            $table->string('nama', 9); // "2026/2027"
            $table->date('mulai');
            $table->date('selesai');
            $table->boolean('is_default')->default(false);
            $table->timestamps();
            $table->softDeletes(precision: 6);

            // Nama unik hanya di antara data aktif.
            $table->uniqueActive('nama');

            // Paling banyak satu default di antara data aktif (teknik yang sama dengan uniqueActive):
            // bernilai 1 hanya untuk baris default yang belum dihapus, selain itu NULL (tidak bentrok).
            // "Tepat satu" dijaga TahunAjaranService (default tidak bisa dihapus, ganti default dalam transaksi).
            $table->boolean('default_marker')
                ->nullable()
                ->virtualAs('case when is_default = 1 and deleted_at is null then 1 else null end');
            $table->unique('default_marker');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tahun_ajaran');
    }
};
