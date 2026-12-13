<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pengaturan notifikasi per pengguna: JSON `{"jenis": false}` hanya untuk jenis yang dimatikan
 * (kosong/null = semua aktif). Dibaca bersama baris user yang sudah dimuat, tanpa query tambahan
 * saat mengirim ke ratusan penerima.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('notification_preferences')->nullable()->after('deactivated_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('notification_preferences');
        });
    }
};
