<?php

namespace App\Http\Modules\Course\Database\Seeders;

use App\Enums\Role;
use App\Http\Modules\Course\Enums\CourseStatus;
use App\Http\Modules\Course\Enums\MemberRole;
use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Services\CourseMemberService;
use App\Http\Modules\Course\Services\CourseSectionService;
use App\Http\Modules\Course\Services\CourseService;
use App\Http\Modules\Periode\Services\TahunAjaranService;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Data demo untuk pengembangan lokal (didaftarkan di "seeders" module.json, dijalankan DatabaseSeeder).
 *
 * Aman untuk produksi: tidak melakukan apa pun bila APP_ENV bukan `local`. Tidak ada kata sandi
 * bawaan: akun demo memakai SEED_ADMIN_PASSWORD (sama dengan admin awal, hanya di lokal) dan
 * dilewati bila nilainya kosong. Idempoten:
 *
 * - akun guru.demo@mail.com, siswa1.demo@mail.com, siswa2.demo@mail.com dibuat bila belum ada;
 *   akun yang sudah ada tidak diubah kata sandinya, akun terhapus tidak dibuat ulang;
 * - course demo (kode DEMO-01) pada tahun ajaran default dibuat sekali beserta dua section dan
 *   kedua siswa sebagai anggota; bila course itu pernah ada (termasuk terhapus) tidak dibuat ulang.
 *
 * Manual: php artisan db:seed --class="App\Http\Modules\Course\Database\Seeders\CourseDemoSeeder"
 */
class CourseDemoSeeder extends Seeder
{
    public const string KODE = 'DEMO-01';

    public const string GURU_EMAIL = 'guru.demo@mail.com';

    /** @var array<string, string> */
    public const array SISWA = [
        'siswa1.demo@mail.com' => 'Siswa Demo 1',
        'siswa2.demo@mail.com' => 'Siswa Demo 2',
    ];

    public function run(TahunAjaranService $tahunAjaran, CourseMemberService $members, CourseSectionService $sections): void
    {
        if (! app()->environment('local')) {
            $this->command?->info('CourseDemoSeeder dilewati (hanya untuk APP_ENV=local).');

            return;
        }

        $password = (string) config('roles.seed_admin_password');

        if (trim($password) === '') {
            $this->command?->warn('CourseDemoSeeder dilewati: SEED_ADMIN_PASSWORD kosong (tidak ada kata sandi bawaan).');

            return;
        }

        $default = $tahunAjaran->default();

        if (! $default) {
            $this->command?->warn('CourseDemoSeeder dilewati: belum ada tahun ajaran default.');

            return;
        }

        $guru = $this->ensureUser(self::GURU_EMAIL, 'Guru Demo', Role::Guru, $password);
        $siswa = array_values(array_filter(array_map(
            fn (string $email, string $name) => $this->ensureUser($email, $name, Role::Siswa, $password),
            array_keys(self::SISWA),
            self::SISWA,
        )));

        if (! $guru) {
            return;
        }

        if (Course::withTrashed()->where('tahun_ajaran_id', $default->id)->where('kode', self::KODE)->exists()) {
            $this->command?->warn('Course demo '.self::KODE.' sudah ada; tidak diubah.');

            return;
        }

        DB::transaction(function () use ($guru, $siswa, $default, $members, $sections) {
            // CourseService memakai periode aktif sesi; seeder tidak punya sesi sehingga hasilnya default.
            $course = app(CourseService::class)->create($guru, [
                'nama' => 'Course Demo',
                'kode' => self::KODE,
                'deskripsi' => 'Course contoh untuk pengembangan lokal.',
                'status' => CourseStatus::Terbit->value,
            ], [$guru->id]);

            if ($course->tahun_ajaran_id !== $default->id) {
                $course->forceFill(['tahun_ajaran_id' => $default->id])->save();
            }

            $sections->create($course, ['judul' => 'Pengenalan', 'deskripsi' => 'Tujuan dan aturan belajar.', 'tampil' => true]);
            $sections->create($course, ['judul' => 'Pertemuan 1', 'deskripsi' => null, 'tampil' => true]);

            foreach ($siswa as $user) {
                $members->add($guru, $course, $user, MemberRole::Siswa);
            }

            $this->command?->info('Course demo '.self::KODE.' dibuat (kode gabung '.$course->kode_gabung.').');
        });
    }

    protected function ensureUser(string $email, string $name, Role $role, string $password): ?User
    {
        $user = User::withTrashed()->where('email', $email)->first();

        if ($user?->trashed()) {
            $this->command?->warn("Akun demo {$email} sudah dihapus; tidak dibuat ulang.");

            return null;
        }

        if (! $user) {
            $user = new User;
            $user->forceFill([
                'name' => $name,
                'email' => $email,
                'password' => $password,
                'email_verified_at' => now(),
            ])->save();
        }

        $user->assignRole($role->value);

        return $user;
    }
}
