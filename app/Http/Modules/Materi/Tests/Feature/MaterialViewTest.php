<?php

namespace App\Http\Modules\Materi\Tests\Feature;

use App\Http\Modules\Course\Models\CourseSection;
use App\Http\Modules\Materi\Models\Material;
use App\Http\Modules\Materi\Models\MaterialView;
use App\Http\Modules\Materi\Services\MaterialViewService;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Catatan siswa membuka/menyelesaikan materi: idempoten, pulihkan baris terhapus, tandai selesai.
 */
class MaterialViewTest extends MateriTestCase
{
    protected User $guru;

    protected User $siswa;

    protected CourseSection $section;

    protected Material $material;

    protected function setUp(): void
    {
        parent::setUp();

        $this->guru = $this->guru();
        $this->siswa = $this->siswa();
        $this->section = $this->section($this->course($this->guru, [$this->siswa]));
        $this->material = $this->material($this->section, [], $this->guru);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_opening_records_first_and_last_open_idempotently(): void
    {
        Carbon::setTestNow('2026-12-01 08:00:00');
        $this->actingAs($this->siswa)->get(route('materi.show', $this->material))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Materi::Show')
                ->where('can.complete', true)
                ->where('progress.selesai_pada', null));

        Carbon::setTestNow('2026-12-02 09:30:00');
        $this->actingAs($this->siswa)->get(route('materi.show', $this->material))->assertOk();

        $this->assertSame(1, MaterialView::withTrashed()->count());
        $view = MaterialView::query()->firstOrFail();
        $this->assertSame('2026-12-01 08:00:00', $view->pertama_dibuka->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-02 09:30:00', $view->terakhir_dibuka->format('Y-m-d H:i:s'));
        $this->assertNull($view->selesai_pada);
    }

    public function test_guru_and_admin_views_are_not_recorded(): void
    {
        $this->actingAs($this->guru)->get(route('materi.show', $this->material))
            ->assertInertia(fn (Assert $page) => $page->where('progress', null)->where('can.complete', false));
        $this->actingAs($this->admin())->get(route('materi.show', $this->material))->assertOk();

        $this->assertSame(0, MaterialView::withTrashed()->count());
    }

    public function test_soft_deleted_view_is_restored_instead_of_inserted(): void
    {
        Carbon::setTestNow('2026-12-01 08:00:00');
        $service = app(MaterialViewService::class);
        $view = $service->setCompleted($this->material, $this->siswa, true);
        $view->delete();

        Carbon::setTestNow('2026-12-03 10:00:00');
        $this->actingAs($this->siswa)->get(route('materi.show', $this->material))->assertOk();

        $this->assertSame(1, MaterialView::withTrashed()->count());
        $restored = MaterialView::query()->firstOrFail();
        $this->assertSame($view->id, $restored->id);
        $this->assertSame('2026-12-01 08:00:00', $restored->pertama_dibuka->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-03 10:00:00', $restored->terakhir_dibuka->format('Y-m-d H:i:s'));
    }

    public function test_database_refuses_a_second_active_row(): void
    {
        app(MaterialViewService::class)->recordOpen($this->material, $this->siswa);

        $this->expectException(UniqueConstraintViolationException::class);

        $duplicate = new MaterialView;
        $duplicate->forceFill([
            'material_id' => $this->material->id,
            'user_id' => $this->siswa->id,
            'pertama_dibuka' => now(),
            'terakhir_dibuka' => now(),
        ])->save();
    }

    public function test_mark_complete_is_toggleable(): void
    {
        $this->actingAs($this->siswa);

        Carbon::setTestNow('2026-12-01 08:00:00');
        $this->patch(route('materi.selesai', $this->material), ['aktif' => true])->assertRedirect()->assertSessionHasNoErrors();
        $view = MaterialView::query()->firstOrFail();
        $this->assertSame('2026-12-01 08:00:00', $view->selesai_pada?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-01 08:00:00', $view->pertama_dibuka->format('Y-m-d H:i:s'), 'Menandai selesai juga dihitung membuka.');

        Carbon::setTestNow('2026-12-02 08:00:00');
        $this->patch(route('materi.selesai', $this->material), ['aktif' => true]);
        $this->assertSame('2026-12-01 08:00:00', $view->fresh()?->selesai_pada?->format('Y-m-d H:i:s'), 'Menandai ulang tidak menggeser waktu selesai.');

        $this->patch(route('materi.selesai', $this->material), ['aktif' => false])->assertSessionHasNoErrors();
        $this->assertNull($view->refresh()->selesai_pada);
        $this->patch(route('materi.selesai', $this->material), ['aktif' => 'ya'])->assertSessionHasErrors('aktif');

        $this->assertSame(1, MaterialView::withTrashed()->count());
    }

    public function test_course_page_shows_siswa_progress_per_material(): void
    {
        $other = $this->material($this->section, ['urutan' => 99], $this->guru);
        $third = $this->material($this->section, ['urutan' => 100], $this->guru);
        app(MaterialViewService::class)->recordOpen($other, $this->siswa);
        app(MaterialViewService::class)->setCompleted($third, $this->siswa, true);

        $this->actingAs($this->siswa)->get(route('course.show', $this->section->course_id))
            ->assertInertia(fn (Assert $page) => $page
                ->where('sections.0.items.0.selesai', null)
                ->where('sections.0.items.1.selesai', false)
                ->where('sections.0.items.2.selesai', true));
    }
}
