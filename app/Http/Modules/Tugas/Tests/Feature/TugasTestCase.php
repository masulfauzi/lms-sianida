<?php

namespace App\Http\Modules\Tugas\Tests\Feature;

use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Models\CourseSection;
use App\Http\Modules\Course\Tests\Feature\CourseTestCase;
use App\Http\Modules\Tugas\Enums\CaraKumpul;
use App\Http\Modules\Tugas\Models\Assignment;
use App\Http\Modules\Tugas\Models\Submission;
use App\Http\Modules\Tugas\Services\SubmissionService;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Dasar test modul Tugas: periode dari CourseTestCase, disk lampiran palsu, dan waktu tetap
 * (2026-12-10 10:00) agar aturan tenggat bisa diuji. Tidak memakai kelas modul Materi.
 */
abstract class TugasTestCase extends CourseTestCase
{
    /** PDF minimal (dideteksi finfo sebagai application/pdf). */
    protected const string PDF = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";

    /** PNG 1x1. */
    protected const string PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    protected const string NOW = '2026-12-10 10:00:00';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('lampiran');
        Carbon::setTestNow(self::NOW);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function section(Course $course, array $attributes = []): CourseSection
    {
        return CourseSection::factory()->for($course)->create(['urutan' => 1, ...$attributes]);
    }

    /**
     * Tugas terbit, cara kumpul teks, tenggat 2 hari lagi (bisa ditimpa).
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function assignment(CourseSection $section, array $attributes = [], ?User $creator = null): Assignment
    {
        return Assignment::factory()->create([
            'section_id' => $section->id,
            'dibuat_oleh' => $creator === null ? User::factory() : $creator->id,
            'tenggat' => now()->addDays(2),
            ...$attributes,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function fileAssignment(CourseSection $section, array $attributes = []): Assignment
    {
        return $this->assignment($section, ['cara_kumpul' => CaraKumpul::File, ...$attributes]);
    }

    /**
     * Kumpulkan (atau simpan draf) lewat service, tanpa HTTP.
     *
     * @param  list<UploadedFile>  $files
     */
    protected function submit(Assignment $assignment, User $siswa, ?string $text = 'Jawaban saya', array $files = [], bool $final = true): Submission
    {
        $data = $text === null ? [] : ['jawaban_teks' => $text];

        return app(SubmissionService::class)->save($assignment, $siswa, $data, $files, $final);
    }

    protected function pdf(string $name = 'jawaban.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, self::PDF);
    }

    protected function png(string $name = 'gambar.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, (string) base64_decode(self::PNG_BASE64));
    }
}
