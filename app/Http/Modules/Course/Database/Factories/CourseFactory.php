<?php

namespace App\Http\Modules\Course\Database\Factories;

use App\Http\Modules\Course\Enums\CaraMasuk;
use App\Http\Modules\Course\Enums\CourseStatus;
use App\Http\Modules\Course\Enums\MemberRole;
use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Models\CourseMember;
use App\Http\Modules\Course\Services\JoinCode;
use App\Http\Modules\Periode\Models\TahunAjaran;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Course>
 */
#[UseModel(Course::class)]
class CourseFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tahun_ajaran_id' => TahunAjaran::factory(),
            'nama' => ucfirst(rtrim(fake()->sentence(3), '.')),
            'kode' => strtoupper(fake()->bothify('???-##')),
            'deskripsi' => fake()->optional()->sentence(),
            'cover' => null,
            'dibuat_oleh' => User::factory(),
            'status' => CourseStatus::Terbit,
            'kode_gabung' => fn () => JoinCode::random(),
            'gabung_aktif' => true,
        ];
    }

    public function inPeriode(TahunAjaran $tahunAjaran): static
    {
        return $this->state(['tahun_ajaran_id' => $tahunAjaran->id]);
    }

    public function status(CourseStatus $status): static
    {
        return $this->state(['status' => $status]);
    }

    public function draft(): static
    {
        return $this->status(CourseStatus::Draft);
    }

    /**
     * Tambahkan anggota aktif setelah dibuat.
     */
    public function withMember(User $user, MemberRole $peran): static
    {
        return $this->afterCreating(function (Course $course) use ($user, $peran) {
            $member = new CourseMember;
            $member->forceFill([
                'course_id' => $course->id,
                'user_id' => $user->id,
                'peran' => $peran,
                'cara_masuk' => CaraMasuk::Ditambahkan,
                'ditambahkan_oleh' => null,
                'bergabung_pada' => now(),
            ])->save();
        });
    }
}
