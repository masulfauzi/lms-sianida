<?php

namespace App\Http\Modules\Materi\Tests\Feature;

use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Materi\Models\MaterialView;
use App\Http\Modules\Materi\Services\MaterialViewService;
use App\Services\AttachmentService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Soft delete/pulih berantai: section -> materi -> lampiran dan catatan baca (juga dari course).
 */
class MaterialCascadeTest extends MateriTestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_section_delete_and_restore_cascades_to_materials_attachments_and_views(): void
    {
        $guru = $this->guru();
        $siswa = $this->siswa();
        $course = $this->course($guru, [$siswa]);
        $section = $this->section($course);
        [$material, $attachment] = $this->fileMaterial($section, $guru);
        $other = $this->material($section, [], $guru);
        $view = app(MaterialViewService::class)->setCompleted($material, $siswa, true);

        // Materi yang dihapus lebih dulu tidak ikut dipulihkan.
        Carbon::setTestNow('2026-12-01 07:00:00');
        $other->delete();

        Carbon::setTestNow('2026-12-01 08:00:00');
        $this->actingAs($guru)->delete(route('course.section.destroy', [$course, $section]))->assertRedirect();

        foreach ([$section, $material, $attachment, $view, $other] as $model) {
            $this->assertSoftDeleted($model);
        }
        Storage::disk('lampiran')->assertExists($attachment->path);

        $section->refresh()->restore();

        foreach ([$section, $material, $attachment, $view] as $model) {
            $this->assertNotSoftDeleted($model);
        }
        $this->assertSoftDeleted($other);
    }

    public function test_course_delete_cascades_down_to_attachments(): void
    {
        $guru = $this->guru();
        $course = $this->course($guru);
        [$material, $attachment] = $this->fileMaterial($this->section($course), $guru);

        $course->delete();
        $this->assertSoftDeleted($material);
        $this->assertSoftDeleted($attachment);

        Course::withTrashed()->findOrFail($course->id)->restore();
        $this->assertNotSoftDeleted($material);
        $this->assertNotSoftDeleted($attachment);
    }

    public function test_material_restore_only_restores_rows_deleted_with_it(): void
    {
        $guru = $this->guru();
        $siswa = $this->siswa();
        $section = $this->section($this->course($guru, [$siswa]));
        [$material, $first] = $this->fileMaterial($section, $guru);
        $second = app(AttachmentService::class)->store($material, $this->pdf('dua.pdf'), $guru);

        Carbon::setTestNow('2026-12-01 07:00:00');
        $first->delete();
        Carbon::setTestNow('2026-12-01 08:00:00');
        $material->delete();
        $material->restore();

        $this->assertSoftDeleted($first);
        $this->assertNotSoftDeleted($second);
    }

    public function test_force_delete_of_material_with_children_is_restricted(): void
    {
        $guru = $this->guru();
        $siswa = $this->siswa();
        $section = $this->section($this->course($guru, [$siswa]));
        $material = $this->material($section, [], $guru);
        app(MaterialViewService::class)->recordOpen($material, $siswa);

        $this->assertSame(1, MaterialView::query()->count());
        $this->expectException(QueryException::class);
        $material->forceDelete();
    }

    public function test_force_delete_of_section_with_materials_is_restricted(): void
    {
        $section = $this->section($this->course($this->guru()));
        $this->material($section);

        $this->expectException(QueryException::class);
        $section->forceDelete();
    }
}
