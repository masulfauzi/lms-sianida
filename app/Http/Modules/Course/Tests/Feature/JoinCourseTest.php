<?php

namespace App\Http\Modules\Course\Tests\Feature;

use App\Http\Modules\Course\Controllers\JoinCourseController;
use App\Http\Modules\Course\Enums\CaraMasuk;
use App\Http\Modules\Course\Enums\CourseStatus;
use App\Http\Modules\Course\Enums\MemberRole;
use App\Http\Modules\Course\Models\CourseMember;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * docs/RENCANA-LMS.md "Masuk course" cara 1: kode gabung.
 */
class JoinCourseTest extends CourseTestCase
{
    public function test_only_siswa_can_open_and_use_the_join_form(): void
    {
        $course = $this->course($this->guru());

        $this->get(route('course.gabung.create'))->assertRedirect(route('login'));

        foreach ([$this->guru(), $this->admin()] as $user) {
            $this->actingAs($user)->get(route('course.gabung.create'))->assertForbidden();
            $this->actingAs($user)->post(route('course.gabung.store'), ['kode_gabung' => $course->kode_gabung])->assertForbidden();
        }

        $this->actingAs($this->siswa())->get(route('course.gabung.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Course::Join'));
    }

    public function test_siswa_joins_with_code_case_insensitive(): void
    {
        $siswa = $this->siswa();
        $course = $this->course($this->guru());

        $this->actingAs($siswa)
            ->post(route('course.gabung.store'), ['kode_gabung' => ' '.strtolower($course->kode_gabung).' '])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('course.show', $course));

        $row = CourseMember::where('user_id', $siswa->id)->sole();
        $this->assertSame(MemberRole::Siswa, $row->peran);
        $this->assertSame(CaraMasuk::Kode, $row->cara_masuk);
        $this->assertNull($row->ditambahkan_oleh);

        $this->actingAs($siswa)->get(route('course.show', $course))->assertOk();
    }

    public function test_join_is_refused_for_wrong_inactive_draft_archived_or_other_period_courses(): void
    {
        $guru = $this->guru();
        $cases = [
            'salah' => 'ZZZZZZZ',
            'nonaktif' => $this->course($guru, attributes: ['gabung_aktif' => false])->kode_gabung,
            'draft' => $this->course($guru, status: CourseStatus::Draft)->kode_gabung,
            'arsip' => $this->course($guru, status: CourseStatus::Arsip)->kode_gabung,
            'periode lain' => $this->course($guru, periode: $this->lama)->kode_gabung,
        ];
        $deleted = $this->course($guru);
        $deleted->delete();
        $cases['terhapus'] = $deleted->kode_gabung;

        foreach ($cases as $code) {
            $this->actingAs($this->siswa())
                ->post(route('course.gabung.store'), ['kode_gabung' => $code])
                ->assertSessionHasErrors(['kode_gabung' => 'Kode gabung tidak valid atau course tidak menerima anggota baru.']);
        }

        $this->assertSame(0, CourseMember::where('peran', 'siswa')->count());
    }

    public function test_already_member_is_a_friendly_no_op(): void
    {
        $siswa = $this->siswa();
        $course = $this->course($this->guru(), [$siswa]);
        $row = CourseMember::where('user_id', $siswa->id)->sole();

        $this->actingAs($siswa)
            ->post(route('course.gabung.store'), ['kode_gabung' => $course->kode_gabung])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('course.show', $course))
            ->assertInertiaFlash('toast.type', 'info');

        $this->assertSame(1, CourseMember::where('user_id', $siswa->id)->count());
        $this->assertSame(CaraMasuk::Ditambahkan, $row->fresh()->cara_masuk);
    }

    public function test_rejoin_restores_the_removed_membership(): void
    {
        $siswa = $this->siswa();
        $course = $this->course($this->guru(), [$siswa]);
        $row = CourseMember::where('user_id', $siswa->id)->sole();
        $row->delete();

        $this->actingAs($siswa)->post(route('course.gabung.store'), ['kode_gabung' => $course->kode_gabung])->assertSessionHasNoErrors();

        $this->assertSame(1, CourseMember::withTrashed()->where('user_id', $siswa->id)->count());
        $row->refresh();
        $this->assertFalse($row->trashed());
        $this->assertSame(CaraMasuk::Kode, $row->cara_masuk);
        $this->assertNull($row->ditambahkan_oleh);
    }

    public function test_join_attempts_are_rate_limited_per_user(): void
    {
        $siswa = $this->siswa();
        $course = $this->course($this->guru());

        foreach (range(1, JoinCourseController::USER_ATTEMPTS) as $i) {
            $this->actingAs($siswa)->post(route('course.gabung.store'), ['kode_gabung' => 'ZZZZZZ'.$i])
                ->assertSessionHasErrors(['kode_gabung' => 'Kode gabung tidak valid atau course tidak menerima anggota baru.']);
        }

        // Kode benar pun ditolak sampai batas waktu habis.
        $this->actingAs($siswa)->post(route('course.gabung.store'), ['kode_gabung' => $course->kode_gabung])
            ->assertSessionHasErrors('kode_gabung');
        $this->assertStringContainsString('Terlalu banyak percobaan', session('errors')->first('kode_gabung'));
        $this->assertSame(0, CourseMember::where('user_id', $siswa->id)->count());

        // Akun lain dari IP yang sama tetap bisa (batas IP lebih longgar).
        $this->actingAs($this->siswa())->post(route('course.gabung.store'), ['kode_gabung' => $course->kode_gabung])->assertSessionHasNoErrors();

        $this->travel(61)->seconds();
        $this->actingAs($siswa)->post(route('course.gabung.store'), ['kode_gabung' => $course->kode_gabung])->assertSessionHasNoErrors();
        $this->assertSame(1, CourseMember::where('user_id', $siswa->id)->count());
    }

    public function test_failed_join_attempts_are_rate_limited_per_ip(): void
    {
        $course = $this->course($this->guru());

        foreach (range(1, JoinCourseController::IP_FAILURES) as $i) {
            $this->actingAs($this->siswa())->post(route('course.gabung.store'), ['kode_gabung' => 'ZZZZZZZ']);
        }

        $this->actingAs($this->siswa())
            ->post(route('course.gabung.store'), ['kode_gabung' => $course->kode_gabung])
            ->assertSessionHasErrors('kode_gabung');
        $this->assertSame(0, CourseMember::where('peran', 'siswa')->count());

        // IP lain tidak terpengaruh.
        $this->actingAs($this->siswa())
            ->withServerVariables(['REMOTE_ADDR' => '10.0.0.99'])
            ->post(route('course.gabung.store'), ['kode_gabung' => $course->kode_gabung])
            ->assertSessionHasNoErrors();
    }

    public function test_join_validation(): void
    {
        $this->actingAs($this->siswa())->post(route('course.gabung.store'), ['kode_gabung' => ''])->assertSessionHasErrors('kode_gabung');
    }
}
