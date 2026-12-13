<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Asal salinan course (docs/RENCANA-FITUR-2.md Tahap D, "Salin course").
 *
 * nullOnDelete: kolom ini hanya catatan asal. Course dihapus lewat soft delete (baris tetap ada, jadi
 * rujukannya tetap utuh dan halaman salinan masih bisa menampilkan asalnya); bila suatu saat course asal
 * dihapus permanen, salinannya tidak ikut terhalang atau terhapus, hanya kehilangan catatan asal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->foreignUuid('disalin_dari')->nullable()->after('gabung_aktif')
                ->constrained('courses')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('disalin_dari');
        });
    }
};
