<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pratinjau PDF lampiran Office (docs/RENCANA-FITUR-2.md Tahap E). `pratinjau_status` null = tidak berlaku
 * (bukan berkas Office atau belum pernah diantrekan); selain itu menunggu/siap/gagal. Berkas pratinjau ada di
 * disk yang sama dengan lampirannya (`disk`), dengan nama acak.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attachments', function (Blueprint $table) {
            $table->string('pratinjau_path')->nullable()->after('ukuran');
            $table->string('pratinjau_status', 20)->nullable()->after('pratinjau_path');
            $table->string('pratinjau_error')->nullable()->after('pratinjau_status');
            $table->timestamp('pratinjau_dibuat_pada')->nullable()->after('pratinjau_error');
            $table->index('pratinjau_status');
        });
    }

    public function down(): void
    {
        Schema::table('attachments', function (Blueprint $table) {
            $table->dropIndex(['pratinjau_status']);
            $table->dropColumn(['pratinjau_path', 'pratinjau_status', 'pratinjau_error', 'pratinjau_dibuat_pada']);
        });
    }
};
