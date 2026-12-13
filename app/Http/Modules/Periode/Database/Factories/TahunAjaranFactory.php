<?php

namespace App\Http\Modules\Periode\Database\Factories;

use App\Http\Modules\Periode\Models\TahunAjaran;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TahunAjaran>
 */
#[UseModel(TahunAjaran::class)]
class TahunAjaranFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        // Di luar tahun yang dipakai test secara eksplisit (tahun(2020..2030)) agar tidak bentrok nama unik.
        $year = fake()->unique()->numberBetween(2040, 2999);

        return [
            'nama' => $year.'/'.($year + 1),
            'mulai' => "{$year}-07-01",
            'selesai' => ($year + 1).'-06-30',
            'is_default' => false,
        ];
    }

    /**
     * Tahun ajaran tertentu, mis. tahun(2026) => "2026/2027".
     */
    public function tahun(int $year): static
    {
        return $this->state([
            'nama' => $year.'/'.($year + 1),
            'mulai' => "{$year}-07-01",
            'selesai' => ($year + 1).'-06-30',
        ]);
    }

    /**
     * Jadikan default. Hanya untuk test/seeder yang memastikan belum ada default lain.
     */
    public function default(): static
    {
        return $this->state(['is_default' => true]);
    }
}
