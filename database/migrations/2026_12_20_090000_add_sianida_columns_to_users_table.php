<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Akun siswa yang masuk lewat SSO Sianida. Kredensial tetap di Sianida; LMS hanya
 * menyimpan penghubung (`sianida_user_id`, stabil walau username diganti) dan
 * `username` untuk login. Kolom-kolom ini null untuk admin/guru lokal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 100)->nullable()->after('email');
            $table->string('sianida_user_id', 36)->nullable()->after('username');
            $table->string('nis', 30)->nullable()->after('sianida_user_id');
            $table->string('nisn', 30)->nullable()->after('nis');
            $table->timestamp('sianida_synced_at')->nullable()->after('nisn');

            $table->uniqueActive('username');
            $table->uniqueActive('sianida_user_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username', 'not_deleted']);
            $table->dropUnique(['sianida_user_id', 'not_deleted']);
            $table->dropColumn(['username', 'sianida_user_id', 'nis', 'nisn', 'sianida_synced_at']);
        });
    }
};
