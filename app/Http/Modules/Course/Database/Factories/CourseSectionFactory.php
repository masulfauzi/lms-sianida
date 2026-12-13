<?php

namespace App\Http\Modules\Course\Database\Factories;

use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Models\CourseSection;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CourseSection>
 */
#[UseModel(CourseSection::class)]
class CourseSectionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'course_id' => Course::factory(),
            'judul' => ucfirst(rtrim(fake()->sentence(2), '.')),
            'deskripsi' => null,
            'urutan' => fake()->numberBetween(1, 100),
            'tampil' => true,
            'tampil_mulai' => null,
        ];
    }
}
