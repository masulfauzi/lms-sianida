<?php

namespace App\Http\Modules\Tugas\Tests\Feature;

use App\Http\Modules\Course\Database\Seeders\CourseDemoSeeder;
use App\Http\Modules\Tugas\Database\Seeders\TugasDemoSeeder;
use App\Http\Modules\Tugas\Enums\CaraKumpul;
use App\Http\Modules\Tugas\Enums\SubmissionStatus;
use App\Http\Modules\Tugas\Models\Assignment;
use App\Http\Modules\Tugas\Models\Submission;
use App\Models\Attachment;

class TugasDemoSeederTest extends TugasTestCase
{
    protected function runAs(string $env): void
    {
        config(['roles.seed_admin_password' => 'rahasia-lokal-123']);
        $this->app->detectEnvironment(fn () => $env);

        try {
            (new CourseDemoSeeder)->setContainer($this->app)->__invoke();
            (new TugasDemoSeeder)->setContainer($this->app)->__invoke();
        } finally {
            $this->app->detectEnvironment(fn () => 'testing');
        }
    }

    public function test_it_does_nothing_outside_local(): void
    {
        $this->runAs('production');

        $this->assertSame(0, Assignment::withTrashed()->count());
    }

    public function test_it_adds_a_file_and_a_luring_assignment_with_one_text_submission_once(): void
    {
        $this->runAs('local');
        $this->runAs('local');

        $assignments = Assignment::query()->orderBy('urutan')->get();
        $this->assertCount(2, $assignments);
        $this->assertTrue($assignments[0]->cara_kumpul->acceptsFiles());
        $this->assertSame(CaraKumpul::Luring, $assignments[1]->cara_kumpul);
        $this->assertTrue($assignments->every(fn (Assignment $a) => $a->terbit));

        $submission = Submission::query()->sole();
        $this->assertSame($assignments[0]->id, $submission->assignment_id);
        $this->assertSame(array_key_first(CourseDemoSeeder::SISWA), $submission->siswa?->email);
        $this->assertSame(SubmissionStatus::Dikumpulkan, $submission->status);
        $this->assertNotNull($submission->jawaban_teks);
        $this->assertSame(0, Attachment::query()->count(), 'Tanpa berkas biner.');
    }

    public function test_it_is_registered_in_module_json(): void
    {
        $seeders = json_decode((string) file_get_contents(app_path('Http/Modules/Tugas/module.json')), true)['seeders'] ?? [];

        $this->assertSame([TugasDemoSeeder::class], $seeders);
    }
}
