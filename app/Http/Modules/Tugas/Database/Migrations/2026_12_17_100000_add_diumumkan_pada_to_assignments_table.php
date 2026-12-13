<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Waktu tugas diumumkan ke siswa (notifikasi "tugas baru", docs/RENCANA-FITUR-2.md Tahap B).
 * Diisi sekali secara atomik (UPDATE ... WHERE diumumkan_pada IS NULL) sehingga terbit ulang tidak
 * mengumumkan lagi.
 *
 * Backfill: tugas yang sudah terbit dianggap sudah diumumkan, agar pemindai tiap jam tidak membanjiri
 * siswa dengan tugas lama saat fitur ini dipasang. Tugas draf tetap kosong (diumumkan saat terbit).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assignments', function (Blueprint $table) {
            $table->timestamp('diumumkan_pada')->nullable()->after('terbit');
            $table->index(['terbit', 'diumumkan_pada']);
        });

        DB::table('assignments')->where('terbit', true)->update(['diumumkan_pada' => now()]);
    }

    public function down(): void
    {
        Schema::table('assignments', function (Blueprint $table) {
            $table->dropIndex(['terbit', 'diumumkan_pada']);
            $table->dropColumn('diumumkan_pada');
        });
    }
};
