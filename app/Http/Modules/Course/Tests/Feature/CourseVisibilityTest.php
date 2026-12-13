<?php

namespace App\Http\Modules\Course\Tests\Feature;

use App\Http\Modules\Course\Enums\CourseStatus;
use App\Http\Modules\Course\Models\CourseSection;
use App\Http\Modules\Course\Services\CourseService;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * docs/RENCANA-LMS.md "Course" -> Tampil: per peran dan periode, di daftar maupun lewat URL langsung.
 */
class CourseVisibilityTest extends CourseTestCase
{
    /**
     * @param  list<string>  $expectedIds
     */
    protected function assertIndexShows(User $user, array $expectedIds, ?string $periodeId = null): void
    {
        $request = $periodeId ? $this->actingInPeriode($user, $periodeId === $this->lama->id ? $this->lama : $this->default) : $this->actingAs($user);

        $request->get(route('course.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Course::Index')
                ->where('items.data', fn (Collection $items) => $items->pluck('id')->sort()->values()->all() === collect($expectedIds)->sort()->values()->all()));
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $course = $this->course();

        $this->get(route('course.index'))->assertRedirect(route('login'));
        $this->get(route('course.show', $course))->assertRedirect(route('login'));
    }

    public function test_users_without_role_are_forbidden(): void
    {
        $user = $this->userWithRole(null);
        $course = $this->course();

        $this->actingAs($user)->get(route('course.index'))->assertForbidden();
        $this->actingAs($user)->get(route('course.show', $course))->assertForbidden();
    }

    public function test_siswa_sees_only_published_member_courses_in_default_period(): void
    {
        $siswa = $this->siswa();
        $guru = $this->guru();

        $visible = $this->course($guru, [$siswa]);
        $draft = $this->course($guru, [$siswa], status: CourseStatus::Draft);
        $arsip = $this->course($guru, [$siswa], status: CourseStatus::Arsip);
        $notMember = $this->course($guru);
        $pastPeriod = $this->course($guru, [$siswa], $this->lama);

        $this->assertIndexShows($siswa, [$visible->id]);

        $this->actingAs($siswa)->get(route('course.show', $visible))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Course::Show')->where('course.id', $visible->id)
                ->where('can.update', false)->where('can.manageSections', false));

        foreach ([$draft, $arsip, $notMember, $pastPeriod] as $hidden) {
            $this->actingAs($siswa)->get(route('course.show', $hidden))->assertNotFound();
        }
    }

    public function test_siswa_never_switches_period_even_with_session_value(): void
    {
        $siswa = $this->siswa();
        $past = $this->course($this->guru(), [$siswa], $this->lama);
        $current = $this->course($this->guru(), [$siswa]);

        $this->actingInPeriode($siswa, $this->lama)->get(route('course.index'))
            ->assertInertia(fn (Assert $page) => $page->has('items.data', 1)->where('items.data.0.id', $current->id));
        $this->actingInPeriode($siswa, $this->lama)->get(route('course.show', $past))->assertNotFound();
    }

    public function test_removed_siswa_loses_access(): void
    {
        $siswa = $this->siswa();
        $course = $this->course($this->guru(), [$siswa]);

        $course->members()->where('user_id', $siswa->id)->sole()->delete();

        $this->assertIndexShows($siswa, []);
        $this->actingAs($siswa)->get(route('course.show', $course))->assertNotFound();
    }

    public function test_guru_sees_taught_courses_in_session_period_including_draft(): void
    {
        $guru = $this->guru();
        $other = $this->guru();

        $published = $this->course($guru);
        $draft = $this->course($guru, status: CourseStatus::Draft);
        $arsip = $this->course($guru, status: CourseStatus::Arsip);
        $notTeaching = $this->course($other);
        $pastTaught = $this->course($guru, periode: $this->lama);

        $this->assertIndexShows($guru, [$published->id, $draft->id, $arsip->id]);
        $this->actingAs($guru)->get(route('course.show', $draft))->assertOk();
        $this->actingAs($guru)->get(route('course.show', $notTeaching))->assertNotFound();
        // Periode lama tidak terlihat sebelum guru berpindah periode.
        $this->actingAs($guru)->get(route('course.show', $pastTaught))->assertNotFound();
    }

    public function test_guru_switched_to_past_period_sees_and_can_edit_past_courses_only(): void
    {
        $guru = $this->guru();
        $current = $this->course($guru);
        $past = $this->course($guru, periode: $this->lama, status: CourseStatus::Arsip);

        $this->assertIndexShows($guru, [$past->id], $this->lama->id);
        $this->actingInPeriode($guru, $this->lama)->get(route('course.show', $past))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('can.update', true)->where('can.manageSections', true)->where('can.manageMembers', true));
        $this->actingInPeriode($guru, $this->lama)->get(route('course.show', $current))->assertNotFound();

        // Periode lama: guru tetap boleh mengubah apa pun.
        $this->actingInPeriode($guru, $this->lama)
            ->put(route('course.update', $past), ['nama' => 'Diubah', 'status' => 'terbit'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Diubah', $past->refresh()->nama);

        $this->actingInPeriode($guru, $this->lama)
            ->post(route('course.section.store', $past), ['judul' => 'Remedial', 'tampil' => true])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, $past->sections()->count());
    }

    public function test_admin_sees_all_courses_in_session_period_only(): void
    {
        $admin = $this->admin();
        $a = $this->course($this->guru());
        $b = $this->course($this->guru(), status: CourseStatus::Draft);
        $past = $this->course($this->guru(), periode: $this->lama);

        $this->assertIndexShows($admin, [$a->id, $b->id]);
        $this->actingAs($admin)->get(route('course.show', $b))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('can.update', true)->where('can.delete', true));
        $this->actingAs($admin)->get(route('course.show', $past))->assertNotFound();

        $this->assertIndexShows($admin, [$past->id], $this->lama->id);
        $this->actingInPeriode($admin, $this->lama)->get(route('course.show', $past))->assertOk();
        $this->actingInPeriode($admin, $this->lama)->get(route('course.show', $a))->assertNotFound();
    }

    public function test_hidden_course_is_refused_for_every_course_route(): void
    {
        $siswa = $this->siswa();
        $guru = $this->guru();
        $course = $this->course($this->guru(), status: CourseStatus::Draft);
        $section = CourseSection::factory()->for($course)->create();

        foreach ([$siswa, $guru] as $user) {
            $this->actingAs($user)->get(route('course.edit', $course))->assertNotFound();
            $this->actingAs($user)->get(route('course.anggota.index', $course))->assertNotFound();
            $this->actingAs($user)->put(route('course.update', $course), ['nama' => 'X', 'status' => 'terbit'])->assertNotFound();
            $this->actingAs($user)->post(route('course.kode-gabung', $course))->assertNotFound();
            $this->actingAs($user)->post(route('course.section.store', $course), ['judul' => 'X', 'tampil' => true])->assertNotFound();
            $this->actingAs($user)->delete(route('course.section.destroy', [$course, $section]))->assertNotFound();
        }
    }

    public function test_deleted_course_is_not_found(): void
    {
        $guru = $this->guru();
        $course = $this->course($guru);
        $course->delete();

        $this->actingAs($guru)->get(route('course.show', $course))->assertNotFound();
        $this->actingAs($this->admin())->get(route('course.show', $course))->assertNotFound();
    }

    public function test_non_uuid_course_id_is_not_found(): void
    {
        $this->actingAs($this->admin())->get('/course/bukan-uuid')->assertNotFound();
    }

    public function test_visible_query_and_policy_agree(): void
    {
        $siswa = $this->siswa();
        $guru = $this->guru();
        $courses = [
            $this->course($guru, [$siswa]),
            $this->course($guru, [$siswa], status: CourseStatus::Draft),
            $this->course($this->guru(), [$siswa], $this->lama),
            $this->course($this->guru()),
        ];

        foreach ([$siswa, $guru, $this->admin()] as $user) {
            $this->actingAs($user);
            $service = app(CourseService::class);
            $visibleIds = $service->visibleQuery($user)->pluck('id')->all();

            foreach ($courses as $course) {
                $this->assertSame(in_array($course->id, $visibleIds, true), $service->isVisibleTo($user, $course->fresh()));
            }
        }
    }

    public function test_index_has_no_n_plus_one(): void
    {
        $admin = $this->admin();

        foreach (range(1, 3) as $i) {
            $this->course($this->guru(), [$this->siswa(), $this->siswa()]);
        }

        $count = function () use ($admin): int {
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->actingAs($admin)->get(route('course.index'))->assertOk();

            return count(DB::getQueryLog());
        };

        $count(); // pemanasan cache permission
        $few = $count();

        foreach (range(1, 5) as $i) {
            $this->course($this->guru(), [$this->siswa()]);
        }

        $this->assertSame($few, $count());
    }

    public function test_dashboard_slot_lists_my_courses(): void
    {
        $siswa = $this->siswa();
        $course = $this->course($this->guru(), [$siswa]);
        $this->course($this->guru(), [$siswa], status: CourseStatus::Draft);

        $this->actingAs($siswa)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('courseSaya.semua', false)
                ->has('courseSaya.items', 1)
                ->where('courseSaya.items.0.id', $course->id));

        // Prop hanya dihitung di dashboard.
        $this->actingAs($siswa)->get(route('course.index'))
            ->assertInertia(fn (Assert $page) => $page->where('courseSaya', null));
    }
}
