<?php

namespace App\Http\Modules\Course\Tests\Feature;

use App\Http\Modules\Course\Enums\CaraMasuk;
use App\Http\Modules\Course\Enums\MemberRole;
use App\Http\Modules\Course\Models\CourseMember;
use Inertia\Testing\AssertableInertia as Assert;

class CourseMemberTest extends CourseTestCase
{
    public function test_members_page_lists_gurus_and_siswa_for_managers_only(): void
    {
        $guru = $this->guru(['name' => 'Bu Guru']);
        $siswa = $this->siswa(['name' => 'Andi']);
        $deleted = $this->siswa(['name' => 'Terhapus']);
        $course = $this->course($guru, [$siswa, $deleted]);
        $deleted->delete();

        $this->actingAs($siswa)->get(route('course.anggota.index', $course))->assertForbidden();
        $this->actingAs($this->guru())->get(route('course.anggota.index', $course))->assertNotFound();

        $this->actingAs($guru)->get(route('course.anggota.index', $course))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Course::Members')
                ->has('members', 2)
                ->where('members.0.name', 'Bu Guru')
                ->where('members.0.peran', 'guru')
                ->where('members.1.name', 'Andi')
                ->missing('kandidat'));
    }

    public function test_candidates_are_active_non_member_accounts_with_the_role(): void
    {
        $guru = $this->guru();
        $member = $this->siswa(['name' => 'Anggota Siswa']);
        $course = $this->course($guru, [$member]);
        $free = $this->siswa(['name' => 'Budi Siswa']);
        $this->siswa(['name' => 'Budi Nonaktif', 'deactivated_at' => now()]);
        $this->siswa(['name' => 'Budi Terhapus'])->delete();
        $this->guru(['name' => 'Budi Guru']);

        $this->actingAs($guru)
            ->get(route('course.anggota.index', [$course, 'peran' => 'siswa', 'cari' => 'Budi']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->reloadOnly('kandidat', fn (Assert $reload) => $reload
                ->has('kandidat', 1)
                ->where('kandidat.0.id', $free->id)
                ->where('kandidat.0.name', 'Budi Siswa')
                ->where('kandidat.0.email', $free->email)));

        $this->actingAs($guru)
            ->get(route('course.anggota.index', [$course, 'peran' => 'guru', 'cari' => 'Budi']))
            ->assertInertia(fn (Assert $page) => $page->reloadOnly('kandidat', fn (Assert $reload) => $reload
                ->has('kandidat', 1)
                ->where('kandidat.0.name', 'Budi Guru')));
    }

    public function test_guru_adds_siswa_and_co_guru(): void
    {
        $guru = $this->guru();
        $course = $this->course($guru);
        $siswa = $this->siswa();
        $coGuru = $this->guru();

        $this->actingAs($guru)->post(route('course.anggota.store', $course), ['user_id' => $siswa->id, 'peran' => 'siswa'])
            ->assertSessionHasNoErrors();
        $this->actingAs($guru)->post(route('course.anggota.store', $course), ['user_id' => $coGuru->id, 'peran' => 'guru'])
            ->assertSessionHasNoErrors();

        $row = CourseMember::where('user_id', $siswa->id)->sole();
        $this->assertSame(MemberRole::Siswa, $row->peran);
        $this->assertSame(CaraMasuk::Ditambahkan, $row->cara_masuk);
        $this->assertSame($guru->id, $row->ditambahkan_oleh);
        $this->assertSame(MemberRole::Guru, CourseMember::where('user_id', $coGuru->id)->sole()->peran);

        // Guru pendamping kini ikut mengelola course.
        $this->actingAs($coGuru)->get(route('course.anggota.index', $course))->assertOk();
    }

    public function test_add_member_validation(): void
    {
        $guru = $this->guru();
        $siswa = $this->siswa();
        $course = $this->course($guru, [$siswa]);
        $inactive = $this->siswa(['deactivated_at' => now()]);
        $deleted = $this->siswa();
        $deleted->delete();
        $otherGuru = $this->guru();

        $cases = [
            [['user_id' => $otherGuru->id, 'peran' => 'siswa'], 'user_id'], // peran tidak cocok
            [['user_id' => $inactive->id, 'peran' => 'siswa'], 'user_id'],
            [['user_id' => $deleted->id, 'peran' => 'siswa'], 'user_id'],
            [['user_id' => $this->siswa()->id, 'peran' => 'admin'], 'peran'],
            [['user_id' => 'bukan-uuid', 'peran' => 'siswa'], 'user_id'],
            [['user_id' => $siswa->id, 'peran' => 'siswa'], 'user_id'], // sudah anggota
        ];

        foreach ($cases as [$payload, $field]) {
            $this->actingAs($guru)->post(route('course.anggota.store', $course), $payload)->assertSessionHasErrors($field);
        }

        $this->assertSame(2, $course->members()->count());
    }

    public function test_only_teaching_guru_and_admin_manage_members(): void
    {
        $guru = $this->guru();
        $siswa = $this->siswa();
        $course = $this->course($guru, [$siswa]);
        $new = $this->siswa();
        $member = $course->members()->where('user_id', $siswa->id)->sole();

        $this->actingAs($siswa)->post(route('course.anggota.store', $course), ['user_id' => $new->id, 'peran' => 'siswa'])->assertForbidden();
        $this->actingAs($siswa)->delete(route('course.anggota.destroy', [$course, $member]))->assertForbidden();
        $this->actingAs($this->guru())->post(route('course.anggota.store', $course), ['user_id' => $new->id, 'peran' => 'siswa'])->assertNotFound();

        $this->actingAs($this->admin())->post(route('course.anggota.store', $course), ['user_id' => $new->id, 'peran' => 'siswa'])->assertSessionHasNoErrors();
        $this->assertSame(3, $course->members()->count());
    }

    public function test_remove_is_soft_delete_and_readd_restores_the_old_row(): void
    {
        $guru = $this->guru();
        $siswa = $this->siswa();
        $course = $this->course($guru);
        $admin = $this->admin();

        // Masuk lewat kode, dikeluarkan, lalu ditambahkan admin: baris lama dipulihkan, cara_masuk diperbarui.
        $this->actingAs($siswa)->post(route('course.gabung.store'), ['kode_gabung' => $course->kode_gabung])->assertSessionHasNoErrors();
        $row = CourseMember::where('user_id', $siswa->id)->sole();
        $this->assertSame(CaraMasuk::Kode, $row->cara_masuk);
        $this->assertNull($row->ditambahkan_oleh);

        $this->actingAs($guru)->delete(route('course.anggota.destroy', [$course, $row]))->assertSessionHasNoErrors();
        $this->assertSoftDeleted($row);

        $this->actingAs($admin)->post(route('course.anggota.store', $course), ['user_id' => $siswa->id, 'peran' => 'siswa'])->assertSessionHasNoErrors();

        $this->assertSame(1, CourseMember::withTrashed()->where('user_id', $siswa->id)->count());
        $row->refresh();
        $this->assertFalse($row->trashed());
        $this->assertSame(CaraMasuk::Ditambahkan, $row->cara_masuk);
        $this->assertSame($admin->id, $row->ditambahkan_oleh);
    }

    public function test_member_of_another_course_cannot_be_removed_through_this_course(): void
    {
        $guru = $this->guru();
        $course = $this->course($guru, [$this->siswa()]);
        $other = $this->course($this->guru(), [$this->siswa()]);
        $foreign = $other->members()->where('peran', 'siswa')->sole();

        $this->actingAs($guru)->delete(route('course.anggota.destroy', [$course, $foreign]))->assertNotFound();
        $this->assertFalse($foreign->fresh()->trashed());
    }

    public function test_last_guru_cannot_be_removed(): void
    {
        $guru = $this->guru();
        $course = $this->course($guru);
        $guruRow = $course->members()->sole();

        $this->actingAs($guru)->delete(route('course.anggota.destroy', [$course, $guruRow]))->assertSessionHasErrors('member');
        $this->actingAs($this->admin())->delete(route('course.anggota.destroy', [$course, $guruRow]))->assertSessionHasErrors('member');
        $this->assertFalse($guruRow->fresh()->trashed());

        // Guru yang akunnya sudah dihapus tidak dihitung sebagai guru tersisa.
        $ghost = $this->guru();
        $course->members()->forceCreate(['user_id' => $ghost->id, 'peran' => 'guru', 'cara_masuk' => 'ditambahkan', 'bergabung_pada' => now()]);
        $ghost->delete();
        $this->actingAs($guru)->delete(route('course.anggota.destroy', [$course, $guruRow]))->assertSessionHasErrors('member');

        // Dengan guru lain yang aktif, guru boleh mengeluarkan dirinya lalu kehilangan akses.
        $coGuru = $this->guru();
        $this->actingAs($guru)->post(route('course.anggota.store', $course), ['user_id' => $coGuru->id, 'peran' => 'guru'])->assertSessionHasNoErrors();
        $this->actingAs($guru)->delete(route('course.anggota.destroy', [$course, $guruRow]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('course.index'));
        $this->assertSoftDeleted($guruRow);
        $this->actingAs($guru)->get(route('course.show', $course))->assertNotFound();
    }
}
