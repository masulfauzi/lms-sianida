<?php

namespace App\Http\Modules\Tugas\Database\Factories;

use App\Http\Modules\Tugas\Enums\SubmissionStatus;
use App\Http\Modules\Tugas\Models\Assignment;
use App\Http\Modules\Tugas\Models\Submission;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Submission>
 */
#[UseModel(Submission::class)]
class SubmissionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'assignment_id' => Assignment::factory(),
            'siswa_id' => User::factory(),
            'status' => SubmissionStatus::Dikumpulkan,
            'jawaban_teks' => fake()->paragraph(),
            'dikumpulkan_pada' => now(),
            'pertama_dikumpulkan_pada' => now(),
            'terlambat' => false,
        ];
    }
}
