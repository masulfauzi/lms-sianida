<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Waktu materi diumumkan ke siswa (notifikasi "materi baru", docs/RENCANA-FITUR-2.md Tahap B).
 * Diisi sekali secara atomik sehingga terbit ulang tidak mengumumkan lagi.
 *
 * Backfill: materi yang sudah terbit dianggap sudah diumumkan (tidak membanjiri siswa dengan materi
 * lama saat fitur dipasang); materi draf tetap kosong.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('materials', function (Blueprint $table) {
            $table->timestamp('diumumkan_pada')->nullable()->after('terbit');
            $table->index(['terbit', 'diumumkan_pada']);
        });

        DB::table('materials')->where('terbit', true)->update(['diumumkan_pada' => now()]);
    }

    public function down(): void
    {
        Schema::table('materials', function (Blueprint $table) {
            $table->dropIndex(['terbit', 'diumumkan_pada']);
            $table->dropColumn('diumumkan_pada');
        });
    }
};
