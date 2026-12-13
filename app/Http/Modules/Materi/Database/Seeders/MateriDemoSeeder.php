<?php

namespace App\Http\Modules\Materi\Database\Seeders;

use App\Http\Modules\Course\Database\Seeders\CourseDemoSeeder;
use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Models\CourseSection;
use App\Http\Modules\Materi\Enums\MaterialType;
use App\Http\Modules\Materi\Models\Material;
use App\Http\Modules\Materi\Services\MaterialService;
use App\Http\Modules\Periode\Services\TahunAjaranService;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Data demo materi untuk pengembangan lokal: satu materi teks dan satu materi tautan di section
 * pertama course demo (CourseDemoSeeder, kode DEMO-01). Tanpa berkas biner.
 *
 * Aman untuk produksi: tidak melakukan apa pun bila APP_ENV bukan `local`. Idempoten: dilewati
 * bila course demo tidak ada atau sudah punya materi (termasuk yang terhapus).
 *
 * Manual: php artisan db:seed --class="App\Http\Modules\Materi\Database\Seeders\MateriDemoSeeder"
 */
class MateriDemoSeeder extends Seeder
{
    public function run(TahunAjaranService $tahunAjaran, MaterialService $materials): void
    {
        if (! app()->environment('local')) {
            $this->command?->info('MateriDemoSeeder dilewati (hanya untuk APP_ENV=local).');

            return;
        }

        $default = $tahunAjaran->default();
        $course = $default
            ? Course::query()->where('tahun_ajaran_id', $default->id)->where('kode', CourseDemoSeeder::KODE)->first()
            : null;
        $guru = User::query()->where('email', CourseDemoSeeder::GURU_EMAIL)->first();

        if (! $course || ! $guru) {
            $this->command?->warn('MateriDemoSeeder dilewati: course demo '.CourseDemoSeeder::KODE.' atau guru demo belum ada.');

            return;
        }

        $sectionIds = CourseSection::withTrashed()->where('course_id', $course->id)->pluck('id');

        if (Material::withTrashed()->whereIn('section_id', $sectionIds)->exists()) {
            $this->command?->warn('Materi demo sudah ada; tidak diubah.');

            return;
        }

        /** @var CourseSection|null $section */
        $section = CourseSection::query()->where('course_id', $course->id)->orderBy('urutan')->first();

        if (! $section) {
            return;
        }

        $materials->create($section, $guru, [
            'judul' => 'Selamat datang',
            'jenis' => MaterialType::Teks->value,
            'isi' => '<h2>Selamat datang di Course Demo</h2>'
                .'<p>Materi ini contoh <strong>materi teks</strong>. Baca sampai selesai, lalu tekan '
                .'<em>Tandai selesai</em>.</p><ul><li>Ikuti setiap section berurutan.</li>'
                .'<li>Kerjakan tugas sebelum tenggat.</li></ul>',
            'terbit' => true,
        ]);

        $materials->create($section, $guru, [
            'judul' => 'Panduan belajar daring',
            'jenis' => MaterialType::Tautan->value,
            'isi' => '<p>Contoh materi tautan ke sumber luar.</p>',
            'url' => 'https://id.wikipedia.org/wiki/Pembelajaran_elektronik',
            'terbit' => true,
        ]);

        $this->command?->info('Materi demo ditambahkan ke course '.CourseDemoSeeder::KODE.'.');
    }
}
