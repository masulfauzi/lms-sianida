<?php

namespace App\Http\Modules\Course\Tests\Feature;

use App\Http\Modules\Course\Enums\CaraMasuk;
use App\Http\Modules\Course\Enums\CourseStatus;
use App\Http\Modules\Course\Enums\MemberRole;
use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Models\CourseMember;
use App\Http\Modules\Course\Models\CourseSection;
use App\Http\Modules\Course\Services\JoinCode;
use App\Http\Modules\Periode\Services\TahunAjaranService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\PermissionRegistrar;

class CourseManagementTest extends CourseTestCase
{
    public function test_siswa_cannot_create_courses(): void
    {
        $siswa = $this->siswa();

        $this->actingAs($siswa)->get(route('course.create'))->assertForbidden();
        $this->actingAs($siswa)->post(route('course.store'), ['nama' => 'X', 'status' => 'draft'])->assertForbidden();
        $this->assertSame(0, Course::count());
    }

    public function test_guru_creates_course_in_session_period_and_becomes_guru_member(): void
    {
        $guru = $this->guru();

        $this->actingAs($guru)->get(route('course.create'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Course::Create')->where('assignGuru', false)->where('gurus', []));

        $response = $this->actingInPeriode($guru, $this->lama)
            ->post(route('course.store'), [
                'nama' => 'Matematika XI',
                'kode' => 'MTK-XI',
                'status' => 'draft',
                // Guru tidak bisa menunjuk guru lain saat membuat course: diabaikan.
                'guru_ids' => [$this->guru()->id],
            ]);

        $course = Course::query()->sole();
        $response->assertRedirect(route('course.show', $course));

        $this->assertTrue(Str::isUuid($course->id));
        $this->assertSame($this->lama->id, $course->tahun_ajaran_id);
        $this->assertSame($guru->id, $course->dibuat_oleh);
        $this->assertSame(CourseStatus::Draft, $course->status);
        $this->assertTrue($course->gabung_aktif);
        $this->assertMatchesRegularExpression('/^['.JoinCode::ALPHABET.']{'.JoinCode::LENGTH.'}$/', $course->kode_gabung);

        $member = CourseMember::query()->sole();
        $this->assertSame($guru->id, $member->user_id);
        $this->assertSame(MemberRole::Guru, $member->peran);
        $this->assertSame(CaraMasuk::Ditambahkan, $member->cara_masuk);
    }

    public function test_admin_creates_course_with_chosen_gurus(): void
    {
        $admin = $this->admin();
        $g1 = $this->guru();
        $g2 = $this->guru();
        $siswa = $this->siswa();
        $inactive = $this->guru(['deactivated_at' => now()]);

        $this->actingAs($admin)->get(route('course.create'))
            ->assertInertia(fn (Assert $page) => $page->where('assignGuru', true)->has('gurus', 2));

        // Wajib memilih guru; harus akun guru aktif.
        $this->actingAs($admin)->post(route('course.store'), ['nama' => 'A', 'status' => 'terbit'])
            ->assertSessionHasErrors('guru_ids');
        $this->actingAs($admin)->post(route('course.store'), ['nama' => 'A', 'status' => 'terbit', 'guru_ids' => [$siswa->id]])
            ->assertSessionHasErrors('guru_ids.0');
        $this->actingAs($admin)->post(route('course.store'), ['nama' => 'A', 'status' => 'terbit', 'guru_ids' => [$inactive->id]])
            ->assertSessionHasErrors('guru_ids.0');

        $this->actingAs($admin)->post(route('course.store'), ['nama' => 'A', 'status' => 'terbit', 'guru_ids' => [$g1->id, $g2->id]])
            ->assertSessionHasNoErrors();

        $course = Course::query()->sole();
        $this->assertSame($this->default->id, $course->tahun_ajaran_id);
        $this->assertEqualsCanonicalizing([$g1->id, $g2->id], $course->members()->pluck('user_id')->all());
        $this->assertFalse($course->members()->where('user_id', $admin->id)->exists());
    }

    public function test_create_is_refused_without_any_period(): void
    {
        $this->default->forceFill(['is_default' => false])->save();
        $guru = $this->guru();

        $this->actingAs($guru)->get(route('course.create'))->assertForbidden();
    }

    public function test_create_validation(): void
    {
        $this->actingAs($this->guru())
            ->post(route('course.store'), ['nama' => '', 'status' => 'lain'])
            ->assertSessionHasErrors(['nama', 'status']);
    }

    public function test_only_teaching_guru_or_admin_can_update(): void
    {
        $guru = $this->guru();
        $coGuru = $this->guru();
        $otherGuru = $this->guru();
        $siswa = $this->siswa();
        $course = $this->course($guru, [$siswa]);
        $course->members()->forceCreate(['user_id' => $coGuru->id, 'peran' => 'guru', 'cara_masuk' => 'ditambahkan', 'bergabung_pada' => now()]);

        $payload = ['nama' => 'Baru', 'status' => 'arsip'];

        $this->actingAs($siswa)->get(route('course.edit', $course))->assertForbidden();
        $this->actingAs($siswa)->put(route('course.update', $course), $payload)->assertForbidden();
        $this->actingAs($otherGuru)->put(route('course.update', $course), $payload)->assertNotFound();

        $this->actingAs($coGuru)->get(route('course.edit', $course))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Course::Settings')->where('course.kode_gabung', $course->kode_gabung));
        $this->actingAs($coGuru)->put(route('course.update', $course), $payload)->assertSessionHasNoErrors();
        $this->assertSame('Baru', $course->refresh()->nama);
        $this->assertSame(CourseStatus::Arsip, $course->status);

        $this->actingAs($this->admin())->put(route('course.update', $course), ['nama' => 'Admin', 'status' => 'terbit'])->assertSessionHasNoErrors();
        $this->assertSame('Admin', $course->refresh()->nama);
    }

    public function test_guru_permission_is_still_required_even_as_member(): void
    {
        $guru = $this->guru();
        $course = $this->course($guru);
        $guru->syncRoles([]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($guru->fresh())->get(route('course.show', $course))->assertForbidden();
        $this->actingAs($guru->fresh())->put(route('course.update', $course), ['nama' => 'X', 'status' => 'terbit'])->assertForbidden();
    }

    public function test_regenerate_join_code_and_toggle_join(): void
    {
        $guru = $this->guru();
        $siswa = $this->siswa();
        $course = $this->course($guru, [$siswa]);
        $old = $course->kode_gabung;

        $this->actingAs($siswa)->post(route('course.kode-gabung', $course))->assertForbidden();
        $this->actingAs($siswa)->patch(route('course.gabung-aktif', $course), ['aktif' => false])->assertForbidden();

        $this->actingAs($guru)->post(route('course.kode-gabung', $course))->assertSessionHasNoErrors();
        $new = $course->refresh()->kode_gabung;
        $this->assertNotSame($old, $new);
        $this->assertSame(JoinCode::LENGTH, strlen($new));

        $this->actingAs($guru)->patch(route('course.gabung-aktif', $course), ['aktif' => false])->assertSessionHasNoErrors();
        $this->assertFalse($course->refresh()->gabung_aktif);
        $this->actingAs($guru)->patch(route('course.gabung-aktif', $course), ['aktif' => true])->assertSessionHasNoErrors();
        $this->assertTrue($course->refresh()->gabung_aktif);
        $this->actingAs($guru)->patch(route('course.gabung-aktif', $course), ['aktif' => 'x'])->assertSessionHasErrors('aktif');
    }

    public function test_join_code_alphabet_is_unambiguous_and_unique_among_active(): void
    {
        foreach (['0', 'O', '1', 'I', 'L'] as $char) {
            $this->assertStringNotContainsString($char, JoinCode::ALPHABET);
        }

        foreach (range(1, 200) as $i) {
            $this->assertMatchesRegularExpression('/^[A-HJKMNP-Z2-9]{7}$/', JoinCode::random());
        }

        $this->assertSame('ABC2345', JoinCode::normalize(' abc-2345 '));

        $a = $this->course($this->guru(), attributes: ['kode_gabung' => 'AAAAAAA']);
        $this->expectException(QueryException::class);

        try {
            $this->course($this->guru(), attributes: ['kode_gabung' => 'AAAAAAA']);
        } finally {
            // Setelah course lama dihapus, kode yang sama boleh dipakai lagi (unik hanya untuk data aktif).
            $a->delete();
            $this->course($this->guru(), attributes: ['kode_gabung' => 'AAAAAAA']);
            $this->assertSame(2, Course::withTrashed()->where('kode_gabung', 'AAAAAAA')->count());
        }
    }

    public function test_restoring_course_whose_code_was_reused_gets_a_new_code(): void
    {
        $a = $this->course($this->guru(), attributes: ['kode_gabung' => 'BBBBBBB']);
        $a->delete();
        $this->course($this->guru(), attributes: ['kode_gabung' => 'BBBBBBB']);

        $a->restore();

        $this->assertFalse($a->refresh()->trashed());
        $this->assertNotSame('BBBBBBB', $a->kode_gabung);
    }

    public function test_only_admin_deletes_and_restores_with_cascade(): void
    {
        $guru = $this->guru();
        $s1 = $this->siswa();
        $s2 = $this->siswa();
        $course = $this->course($guru, [$s1, $s2]);
        $sections = CourseSection::factory()->for($course)->count(2)->create();

        // Siswa 2 dan satu section sudah dihapus lebih dulu: tidak ikut dipulihkan.
        $earlierMember = $course->members()->where('user_id', $s2->id)->sole();
        $earlierMember->delete();
        $earlierSection = $sections[1];
        $earlierSection->delete();
        $this->travel(1)->seconds();

        $this->actingAs($guru)->delete(route('course.destroy', $course))->assertForbidden();
        $this->assertFalse($course->refresh()->trashed());

        $admin = $this->admin();
        $this->actingAs($admin)->delete(route('course.destroy', $course))->assertRedirect(route('course.index'));

        $course->refresh();
        $this->assertSoftDeleted($course);
        $this->assertSame(0, $course->members()->count());
        $this->assertSame(0, $course->sections()->count());
        $this->assertSame(
            DB::table('courses')->where('id', $course->id)->value('deleted_at'),
            DB::table('course_members')->where('user_id', $guru->id)->value('deleted_at'),
        );

        $this->actingAs($admin)->get(route('course.index', ['status' => 'deleted']))
            ->assertInertia(fn (Assert $page) => $page->has('items.data', 1)->where('items.data.0.can.restore', true));
        $this->actingAs($guru)->get(route('course.index', ['status' => 'deleted']))->assertForbidden();
        $this->actingAs($guru)->patch(route('course.restore', $course))->assertForbidden();

        $this->actingAs($admin)->patch(route('course.restore', $course))->assertSessionHasNoErrors();

        $this->assertFalse($course->refresh()->trashed());
        $this->assertEqualsCanonicalizing([$guru->id, $s1->id], $course->members()->pluck('user_id')->all());
        $this->assertSame([$sections[0]->id], $course->sections()->pluck('id')->all());
        $this->assertTrue($earlierMember->fresh()->trashed());
        $this->assertTrue($earlierSection->fresh()->trashed());
    }

    public function test_restore_is_limited_to_session_period(): void
    {
        $course = $this->course($this->guru(), periode: $this->lama);
        $course->delete();
        $admin = $this->admin();

        $this->actingAs($admin)->patch(route('course.restore', $course))->assertForbidden();
        $this->actingInPeriode($admin, $this->lama)->patch(route('course.restore', $course))->assertSessionHasNoErrors();
        $this->assertFalse($course->refresh()->trashed());
    }

    public function test_tahun_ajaran_delete_and_restore_cascades_to_courses_members_and_sections(): void
    {
        $guru = $this->guru();
        $siswa = $this->siswa();
        $course = $this->course($guru, [$siswa], $this->lama);
        CourseSection::factory()->for($course)->create();
        $earlier = $this->course($guru, periode: $this->lama);
        $earlier->delete();
        $other = $this->course($guru); // periode default, tidak terpengaruh
        $this->travel(1)->seconds();

        $service = app(TahunAjaranService::class);
        $service->delete($this->lama);

        $this->assertSoftDeleted($course->fresh());
        $this->assertSame(0, CourseMember::where('course_id', $course->id)->count());
        $this->assertSame(0, CourseSection::where('course_id', $course->id)->count());
        $this->assertFalse($other->fresh()->trashed());
        $deletedAt = DB::table('tahun_ajaran')->where('id', $this->lama->id)->value('deleted_at');
        $this->assertNotNull($deletedAt);
        $this->assertSame($deletedAt, DB::table('courses')->where('id', $course->id)->value('deleted_at'));
        $this->assertSame($deletedAt, DB::table('course_members')->where('course_id', $course->id)->value('deleted_at'));
        $this->assertSame($deletedAt, DB::table('course_sections')->where('course_id', $course->id)->value('deleted_at'));

        $service->restore($this->lama);

        $this->assertFalse($course->fresh()->trashed());
        $this->assertSame(2, CourseMember::where('course_id', $course->id)->count());
        $this->assertSame(1, CourseSection::where('course_id', $course->id)->count());
        // Course yang dihapus lebih dulu tetap terhapus.
        $this->assertTrue(Course::withTrashed()->find($earlier->id)?->trashed());
    }

    public function test_force_delete_of_course_with_children_is_rejected(): void
    {
        $course = $this->course($this->guru());

        $this->expectException(QueryException::class);
        $course->forceDelete();
    }
}
