<?php

namespace App\Http\Modules\Tugas\Tests\Feature;

use App\Http\Modules\Course\Models\Course;
use App\Services\AttachmentService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Soft delete/pulih berantai: section -> tugas -> lampiran tugas, jawaban -> lampiran jawaban.
 */
class AssignmentCascadeTest extends TugasTestCase
{
    public function test_section_delete_and_restore_cascades_to_assignments_submissions_and_files(): void
    {
        $guru = $this->guru();
        $siswa = $this->siswa();
        $course = $this->course($guru, [$siswa]);
        $section = $this->section($course);
        $assignment = $this->fileAssignment($section);
        $instruction = app(AttachmentService::class)->store($assignment, $this->pdf('soal.pdf'), $guru);
        $submission = $this->submit($assignment, $siswa, null, [$this->pdf('jawab.pdf')]);
        $answerFile = $submission->attachments()->firstOrFail();
        $other = $this->assignment($section);

        // Tugas yang dihapus lebih dulu tidak ikut dipulihkan.
        Carbon::setTestNow('2026-12-10 11:00:00');
        $other->delete();

        Carbon::setTestNow('2026-12-10 12:00:00');
        $this->actingAs($guru)->delete(route('course.section.destroy', [$course, $section]))->assertRedirect();

        foreach ([$section, $assignment, $instruction, $submission, $answerFile, $other] as $model) {
            $this->assertSoftDeleted($model);
        }
        Storage::disk('lampiran')->assertExists($answerFile->path);

        $section->refresh()->restore();

        foreach ([$section, $assignment, $instruction, $submission, $answerFile] as $model) {
            $this->assertNotSoftDeleted($model);
        }
        $this->assertSoftDeleted($other);
    }

    public function test_assignment_delete_and_restore_cascades_to_submissions(): void
    {
        $guru = $this->guru();
        $siswa = $this->siswa();
        $section = $this->section($this->course($guru, [$siswa]));
        $assignment = $this->fileAssignment($section);
        $submission = $this->submit($assignment, $siswa, null, [$this->pdf()]);
        $file = $submission->attachments()->firstOrFail();

        $this->actingAs($guru)->delete(route('tugas.destroy', $assignment));
        $this->assertSoftDeleted($submission);
        $this->assertSoftDeleted($file);

        $this->actingAs($guru)->patch(route('tugas.restore', $assignment))->assertRedirect();
        $this->assertNotSoftDeleted($submission);
        $this->assertNotSoftDeleted($file);
    }

    public function test_course_delete_cascades_down_to_submission_files(): void
    {
        $guru = $this->guru();
        $siswa = $this->siswa();
        $course = $this->course($guru, [$siswa]);
        $assignment = $this->fileAssignment($this->section($course));
        $file = $this->submit($assignment, $siswa, null, [$this->pdf()])->attachments()->firstOrFail();

        $course->delete();
        $this->assertSoftDeleted($assignment);
        $this->assertSoftDeleted($file);

        Course::withTrashed()->findOrFail($course->id)->restore();
        $this->assertNotSoftDeleted($assignment);
        $this->assertNotSoftDeleted($file);
    }

    public function test_force_delete_with_children_is_restricted(): void
    {
        $siswa = $this->siswa();
        $section = $this->section($this->course($this->guru(), [$siswa]));
        $assignment = $this->assignment($section);
        $this->submit($assignment, $siswa);

        try {
            $assignment->forceDelete();
            $this->fail('Hapus permanen tugas berjawaban seharusnya ditolak.');
        } catch (QueryException) {
            $this->assertNotNull($assignment->fresh());
        }

        $this->expectException(QueryException::class);
        $section->forceDelete();
    }

    public function test_restore_is_refused_when_section_is_deleted(): void
    {
        $guru = $this->guru();
        $course = $this->course($guru);
        $section = $this->section($course);
        $assignment = $this->assignment($section);
        $assignment->delete();
        $this->travel(1)->minutes();
        $section->delete();

        $this->actingAs($guru)->patch(route('tugas.restore', $assignment))->assertNotFound();
        $this->actingAs($guru)->get(route('tugas.terhapus', $course))
            ->assertInertia(fn ($page) => $page->has('items', 0));
    }
}
