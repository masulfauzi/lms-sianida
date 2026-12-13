<?php

namespace App\Http\Modules\Tugas\Database\Seeders;

use App\Http\Modules\Course\Database\Seeders\CourseDemoSeeder;
use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Models\CourseSection;
use App\Http\Modules\Periode\Services\TahunAjaranService;
use App\Http\Modules\Tugas\Enums\CaraKumpul;
use App\Http\Modules\Tugas\Models\Assignment;
use App\Http\Modules\Tugas\Services\AssignmentService;
use App\Http\Modules\Tugas\Services\SubmissionService;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Data demo tugas untuk pengembangan lokal, di section terakhir course demo (CourseDemoSeeder,
 * kode DEMO-01): satu tugas pengumpulan berkas (berkas dan/atau teks) dengan jawaban teks dari
 * siswa1.demo, dan satu tugas luring. Tanpa berkas biner.
 *
 * Aman untuk produksi: tidak melakukan apa pun bila APP_ENV bukan `local`. Idempoten: dilewati bila
 * course demo tidak ada atau sudah punya tugas (termasuk yang terhapus).
 *
 * Manual: php artisan db:seed --class="App\Http\Modules\Tugas\Database\Seeders\TugasDemoSeeder"
 */
class TugasDemoSeeder extends Seeder
{
    public const string TIMEZONE = 'Asia/Jakarta';

    public function run(TahunAjaranService $tahunAjaran, AssignmentService $assignments, SubmissionService $submissions): void
    {
        if (! app()->environment('local')) {
            $this->command?->info('TugasDemoSeeder dilewati (hanya untuk APP_ENV=local).');

            return;
        }

        $default = $tahunAjaran->default();
        $course = $default
            ? Course::query()->where('tahun_ajaran_id', $default->id)->where('kode', CourseDemoSeeder::KODE)->first()
            : null;
        $guru = User::query()->where('email', CourseDemoSeeder::GURU_EMAIL)->first();

        if (! $course || ! $guru) {
            $this->command?->warn('TugasDemoSeeder dilewati: course demo '.CourseDemoSeeder::KODE.' atau guru demo belum ada.');

            return;
        }

        $sectionIds = CourseSection::withTrashed()->where('course_id', $course->id)->pluck('id');

        if (Assignment::withTrashed()->whereIn('section_id', $sectionIds)->exists()) {
            $this->command?->warn('Tugas demo sudah ada; tidak diubah.');

            return;
        }

        /** @var CourseSection|null $section */
        $section = CourseSection::query()->where('course_id', $course->id)->orderByDesc('urutan')->first();

        if (! $section) {
            return;
        }

        // Jam demo dimaksudkan sebagai jam dinding WIB (23.59 WIB), disimpan sebagai UTC.
        $wib = now(self::TIMEZONE);

        $tugas = $assignments->create($section, $guru, [
            'judul' => 'Ringkasan bab 1',
            'instruksi' => '<p>Tulis ringkasan bab 1 (maks. satu halaman). Unggah sebagai PDF/DOCX '
                .'atau tulis langsung di kolom jawaban.</p>',
            'cara_kumpul' => CaraKumpul::Keduanya->value,
            'tenggat' => $wib->copy()->addWeek()->setTime(23, 59)->utc()->toIso8601String(),
            'boleh_terlambat' => true,
            'batas_terlambat' => $wib->copy()->addWeeks(2)->setTime(23, 59)->utc()->toIso8601String(),
            'nilai_maks' => 100,
            'jenis_file' => ['pdf', 'doc', 'docx'],
            'maks_file' => 2,
            'terbit' => true,
        ]);

        $assignments->create($section, $guru, [
            'judul' => 'Presentasi kelompok (luring)',
            'instruksi' => '<p>Presentasi di kelas. Nilai diisi guru setelah presentasi.</p>',
            'cara_kumpul' => CaraKumpul::Luring->value,
            'tenggat' => $wib->copy()->addWeeks(3)->setTime(10, 0)->utc()->toIso8601String(),
            'nilai_maks' => 100,
            'terbit' => true,
        ]);

        $siswa1 = User::query()->where('email', array_key_first(CourseDemoSeeder::SISWA))->first();

        if ($siswa1) {
            $submissions->save($tugas, $siswa1, [
                'jawaban_teks' => "Bab 1 membahas pengenalan pembelajaran daring: tujuan, cara mengikuti course, \n"
                    .'dan cara mengumpulkan tugas tepat waktu.',
            ], [], true);
        }

        $this->command?->info('Tugas demo ditambahkan ke course '.CourseDemoSeeder::KODE.'.');
    }
}
