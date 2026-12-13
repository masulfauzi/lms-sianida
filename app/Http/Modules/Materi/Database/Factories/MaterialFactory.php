<?php

namespace App\Http\Modules\Materi\Database\Factories;

use App\Http\Modules\Course\Models\CourseSection;
use App\Http\Modules\Materi\Enums\MaterialType;
use App\Http\Modules\Materi\Models\Material;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Material>
 */
#[UseModel(Material::class)]
class MaterialFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'section_id' => CourseSection::factory(),
            'judul' => ucfirst(rtrim(fake()->sentence(3), '.')),
            'jenis' => MaterialType::Teks,
            'isi' => '<p>'.fake()->sentence().'</p>',
            'url' => null,
            'urutan' => fake()->numberBetween(1, 100),
            'terbit' => true,
            'dibuat_oleh' => User::factory(),
        ];
    }

    public function draft(): static
    {
        return $this->state(['terbit' => false]);
    }

    public function tautan(string $url = 'https://example.com/bacaan'): static
    {
        return $this->state(['jenis' => MaterialType::Tautan, 'isi' => null, 'url' => $url]);
    }

    public function file(): static
    {
        return $this->state(['jenis' => MaterialType::File, 'isi' => null, 'url' => null]);
    }
}
