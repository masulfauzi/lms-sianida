<?php

namespace App\Http\Modules\Tugas\Database\Factories;

use App\Http\Modules\Course\Models\CourseSection;
use App\Http\Modules\Tugas\Enums\CaraKumpul;
use App\Http\Modules\Tugas\Models\Assignment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Assignment>
 */
#[UseModel(Assignment::class)]
class AssignmentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'section_id' => CourseSection::factory(),
            'judul' => ucfirst(rtrim(fake()->sentence(3), '.')),
            'instruksi' => '<p>'.fake()->sentence().'</p>',
            'cara_kumpul' => CaraKumpul::Teks,
            'dibuka_pada' => null,
            'tenggat' => now()->addWeek(),
            'boleh_terlambat' => false,
            'batas_terlambat' => null,
            'nilai_maks' => 100,
            'jenis_file' => null,
            'maks_file' => null,
            'urutan' => fake()->numberBetween(1, 100),
            'terbit' => true,
            'dibuat_oleh' => User::factory(),
        ];
    }

    public function draft(): static
    {
        return $this->state(['terbit' => false]);
    }

    public function mode(CaraKumpul $cara): static
    {
        return $this->state(['cara_kumpul' => $cara]);
    }
}
