<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Waktu jawaban pertama kali dikumpulkan; dasar `terlambat` (docs/RENCANA-FITUR-2.md, Tahap A).
 *
 * Backfill untuk data yang ada (hanya baris yang pernah dikumpulkan, termasuk yang terhapus):
 * - diisi `dikumpulkan_pada` (waktu pengumpulan terakhir; waktu pertama tidak pernah dicatat);
 * - bila jawaban tidak terlambat tetapi `dikumpulkan_pada` melewati tenggat (revisi atau kumpul ulang
 *   setelah tenggat), diisi tenggat tugas: perkiraan terbaik yang menjaga status `terlambat` lama,
 *   sehingga menghitung ulang dari kolom ini (mis. saat tenggat diubah) tidak membuatnya terlambat.
 * `terlambat` sendiri tidak diubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('submissions', function (Blueprint $table) {
            $table->timestamp('pertama_dikumpulkan_pada')->nullable()->after('dikumpulkan_pada');
        });

        DB::table('submissions')
            ->whereNotNull('dikumpulkan_pada')
            ->update(['pertama_dikumpulkan_pada' => DB::raw('dikumpulkan_pada')]);

        DB::table('submissions')
            ->whereNotNull('dikumpulkan_pada')
            ->where('terlambat', false)
            ->whereExists(fn (Builder $q) => $q
                ->selectRaw('1')
                ->from('assignments')
                ->whereColumn('assignments.id', 'submissions.assignment_id')
                ->whereNotNull('assignments.tenggat')
                ->whereColumn('assignments.tenggat', '<', 'submissions.dikumpulkan_pada'))
            ->update(['pertama_dikumpulkan_pada' => DB::table('assignments')
                ->select('assignments.tenggat')
                ->whereColumn('assignments.id', 'submissions.assignment_id')]);
    }

    public function down(): void
    {
        Schema::table('submissions', function (Blueprint $table) {
            $table->dropColumn('pertama_dikumpulkan_pada');
        });
    }
};
