<?php

namespace App\Http\Modules\Course\Tests\Feature;

use App\Http\Modules\Course\Database\Seeders\CourseDemoSeeder;
use App\Http\Modules\Course\Enums\MemberRole;
use App\Http\Modules\Course\Models\Course;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

class CourseDemoSeederTest extends CourseTestCase
{
    protected function runAs(string $env, ?string $password): void
    {
        config(['roles.seed_admin_password' => $password]);
        $this->app->detectEnvironment(fn () => $env);

        try {
            // Langsung (bukan db:seed) agar tidak ada konfirmasi produksi.
            (new CourseDemoSeeder)->setContainer($this->app)->__invoke();
        } finally {
            $this->app->detectEnvironment(fn () => 'testing');
        }
    }

    public function test_it_does_nothing_outside_local(): void
    {
        $this->runAs('production', 'rahasia-lokal-123');

        $this->assertSame(0, Course::withTrashed()->count());
        $this->assertFalse(User::withTrashed()->where('email', CourseDemoSeeder::GURU_EMAIL)->exists());
    }

    public function test_it_does_nothing_without_seed_password(): void
    {
        $this->runAs('local', '');

        $this->assertSame(0, Course::withTrashed()->count());
        $this->assertSame(0, User::withTrashed()->count());
    }

    public function test_local_creates_demo_accounts_and_course_idempotently(): void
    {
        $this->runAs('local', 'rahasia-lokal-123');
        $this->runAs('local', 'kata-sandi-lain-456');

        $guru = User::where('email', CourseDemoSeeder::GURU_EMAIL)->sole();
        $this->assertTrue($guru->hasRole('guru'));
        // Kata sandi tidak ditimpa pada run kedua.
        $this->assertTrue(Hash::check('rahasia-lokal-123', $guru->password));

        $course = Course::where('kode', CourseDemoSeeder::KODE)->sole();
        $this->assertSame($this->default->id, $course->tahun_ajaran_id);
        $this->assertTrue($course->isPublished());
        $this->assertSame(2, $course->sections()->count());
        $this->assertSame(MemberRole::Guru, $course->memberRoleOf($guru));

        foreach (array_keys(CourseDemoSeeder::SISWA) as $email) {
            $siswa = User::where('email', $email)->sole();
            $this->assertTrue($siswa->hasRole('siswa'));
            $this->assertSame(MemberRole::Siswa, $course->memberRoleOf($siswa));
        }

        $this->assertSame(1, Course::withTrashed()->count());
        $this->assertSame(3, $course->members()->count());
    }
}
