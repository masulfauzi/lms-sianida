<?php

namespace App\Http\Modules\Course\Database\Factories;

use App\Http\Modules\Course\Enums\CaraMasuk;
use App\Http\Modules\Course\Enums\MemberRole;
use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Models\CourseMember;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CourseMember>
 */
#[UseModel(CourseMember::class)]
class CourseMemberFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'course_id' => Course::factory(),
            'user_id' => User::factory(),
            'peran' => MemberRole::Siswa,
            'cara_masuk' => CaraMasuk::Ditambahkan,
            'ditambahkan_oleh' => null,
            'bergabung_pada' => now(),
        ];
    }
}
