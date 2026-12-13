<?php

namespace App\Http\Modules\Materi\Tests\Feature;

use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Models\CourseMember;
use App\Http\Modules\Materi\Models\Material;
use App\Http\Modules\Materi\Services\MaterialViewService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Tracking per materi dan progress per siswa per course.
 */
class MaterialTrackingTest extends MateriTestCase
{
    protected User $guru;

    /** @var list<User> */
    protected array $siswa;

    protected Course $course;

    protected function setUp(): void
    {
        parent::setUp();

        $this->guru = $this->guru();
        $this->siswa = [
            $this->siswa(['name' => 'Ani']),
            $this->siswa(['name' => 'Budi']),
            $this->siswa(['name' => 'Citra']),
            $this->siswa(['name' => 'Dodi']),
        ];
        $this->course = $this->course($this->guru, $this->siswa);
    }

    public function test_per_material_lists_who_opened_and_completed_with_counts(): void
    {
        $material = $this->material($this->section($this->course), [], $this->guru);
        $views = app(MaterialViewService::class);
        $views->recordOpen($material, $this->siswa[0]);
        $views->setCompleted($material, $this->siswa[1], true);

        // Siswa yang dikeluarkan dan akun terhapus tidak dihitung; guru tidak termasuk.
        CourseMember::query()->where('user_id', $this->siswa[3]->id)->firstOrFail()->delete();
        $views->recordOpen($material, $this->siswa[3]);

        $this->actingAs($this->guru)->get(route('materi.tracking', $material))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Materi::Tracking')
                ->where('counts', ['siswa' => 3, 'dibuka' => 2, 'belum_dibuka' => 1, 'selesai' => 1])
                ->has('rows', 3)
                ->where('rows.0.name', 'Ani')
                ->where('rows.0.status', 'dibuka')
                ->where('rows.1.name', 'Budi')
                ->where('rows.1.status', 'selesai')
                ->where('rows.2.name', 'Citra')
                ->where('rows.2.status', 'belum')
                ->where('rows.2.pertama_dibuka', null));
    }

    public function test_course_progress_counts_completed_over_published_visible_materials(): void
    {
        $open = $this->section($this->course, ['urutan' => 1]);
        $hidden = $this->section($this->course, ['urutan' => 2, 'tampil' => false]);
        $a = $this->material($open);
        $b = $this->material($open);
        $c = $this->material($open);
        $this->material($open, ['terbit' => false]);
        $hiddenMaterial = $this->material($hidden);
        $deleted = $this->material($open);

        $views = app(MaterialViewService::class);
        $views->setCompleted($a, $this->siswa[0], true);
        $views->setCompleted($b, $this->siswa[0], true);
        $views->recordOpen($c, $this->siswa[0]);
        $views->setCompleted($hiddenMaterial, $this->siswa[0], true);
        $views->setCompleted($deleted, $this->siswa[0], true);
        $deleted->delete();
        $views->setCompleted($a, $this->siswa[1], true);

        $this->actingAs($this->guru)->get(route('materi.progress', $this->course))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Materi::Progress')
                ->where('total', 3)
                ->has('rows', 4)
                ->where('rows.0', ['user_id' => $this->siswa[0]->id, 'name' => 'Ani', 'email' => $this->siswa[0]->email, 'dibuka' => 3, 'selesai' => 2, 'persen' => 66])
                ->where('rows.1.selesai', 1)
                ->where('rows.1.persen', 33)
                ->where('rows.2.selesai', 0)
                ->where('rows.2.dibuka', 0));
    }

    public function test_progress_with_no_materials(): void
    {
        $this->actingAs($this->guru)->get(route('materi.progress', $this->course))
            ->assertInertia(fn (Assert $page) => $page->where('total', 0)->where('rows.0.persen', 0));
    }

    public function test_tracking_queries_do_not_grow_with_students_or_materials(): void
    {
        $section = $this->section($this->course);
        $material = $this->material($section);
        $count = function (string $url) {
            $this->actingAs($this->guru)->get($url)->assertOk();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->guru)->get($url)->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        $trackingBefore = $count(route('materi.tracking', $material));
        $progressBefore = $count(route('materi.progress', $this->course));

        foreach (range(1, 6) as $i) {
            $siswa = $this->siswa();
            CourseMember::factory()->create(['course_id' => $this->course->id, 'user_id' => $siswa->id, 'peran' => 'siswa']);
            $m = $this->material($section);
            app(MaterialViewService::class)->setCompleted($m, $siswa, true);
            app(MaterialViewService::class)->recordOpen($material, $siswa);
        }

        $this->assertSame($trackingBefore, $count(route('materi.tracking', $material)));
        $this->assertSame($progressBefore, $count(route('materi.progress', $this->course)));
    }

    public function test_siswa_cannot_see_tracking(): void
    {
        $material = $this->material($this->section($this->course));

        $this->actingAs($this->siswa[0])->get(route('materi.tracking', $material))->assertForbidden();
        $this->actingAs($this->siswa[0])->get(route('materi.progress', $this->course))->assertForbidden();
        $this->assertInstanceOf(Material::class, $material);
    }
}
