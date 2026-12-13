<?php

namespace App\Http\Modules\Course\Tests\Feature;

use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Models\CourseSection;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Section: CRUD, urutan, tampil, dan tampil_mulai (siswa tidak melihat yang tersembunyi/belum dibuka).
 */
class CourseSectionTest extends CourseTestCase
{
    /**
     * @return list<string>
     */
    protected function orderedJudul(Course $course): array
    {
        /** @var list<string> */
        return $course->sections()->orderBy('urutan')->pluck('judul')->all();
    }

    public function test_guru_creates_sections_appended_in_order(): void
    {
        $guru = $this->guru();
        $course = $this->course($guru);

        foreach (['Satu', 'Dua', 'Tiga'] as $judul) {
            $this->actingAs($guru)
                ->post(route('course.section.store', $course), ['judul' => $judul, 'tampil' => true])
                ->assertSessionHasNoErrors();
        }

        $this->assertSame(['Satu', 'Dua', 'Tiga'], $this->orderedJudul($course));
        $this->assertSame([1, 2, 3], $course->sections()->orderBy('urutan')->pluck('urutan')->all());
    }

    public function test_section_validation(): void
    {
        $guru = $this->guru();
        $course = $this->course($guru);

        $this->actingAs($guru)
            ->post(route('course.section.store', $course), ['judul' => '', 'tampil' => 'x', 'tampil_mulai' => 'bukan tanggal'])
            ->assertSessionHasErrors(['judul', 'tampil', 'tampil_mulai']);

        $this->assertSame(0, $course->sections()->count());
    }

    public function test_guru_updates_toggles_and_deletes_section(): void
    {
        $guru = $this->guru();
        $course = $this->course($guru);
        $section = CourseSection::factory()->for($course)->create(['judul' => 'Lama', 'urutan' => 1]);

        $this->actingAs($guru)
            ->put(route('course.section.update', [$course, $section]), [
                'judul' => 'Baru',
                'deskripsi' => 'Isi',
                'tampil' => true,
                'tampil_mulai' => '2027-01-10T07:00:00Z',
            ])
            ->assertSessionHasNoErrors();

        $section->refresh();
        $this->assertSame('Baru', $section->judul);
        $this->assertSame('2027-01-10 07:00:00', $section->tampil_mulai?->utc()->format('Y-m-d H:i:s'));

        $this->actingAs($guru)->patch(route('course.section.tampil', [$course, $section]), ['aktif' => false])
            ->assertSessionHasNoErrors();
        $this->assertFalse($section->fresh()?->tampil);

        $this->actingAs($guru)->delete(route('course.section.destroy', [$course, $section]))->assertRedirect();
        $this->assertSoftDeleted($section);
    }

    public function test_only_teaching_guru_and_admin_manage_sections(): void
    {
        $guru = $this->guru();
        $siswa = $this->siswa();
        $course = $this->course($guru, [$siswa]);
        $section = CourseSection::factory()->for($course)->create(['urutan' => 1]);

        // Siswa anggota melihat course, tetapi tidak boleh mengelola section (403, sebelum validasi).
        $this->actingAs($siswa)->post(route('course.section.store', $course), [])->assertForbidden();
        $this->actingAs($siswa)->put(route('course.section.update', [$course, $section]), ['judul' => 'X', 'tampil' => true])->assertForbidden();
        $this->actingAs($siswa)->patch(route('course.section.tampil', [$course, $section]), ['aktif' => false])->assertForbidden();
        $this->actingAs($siswa)->patch(route('course.section.pindah', [$course, $section]), ['arah' => 'turun'])->assertForbidden();
        $this->actingAs($siswa)->delete(route('course.section.destroy', [$course, $section]))->assertForbidden();

        // Guru lain (bukan pengampu) tidak melihat course: 404.
        $this->actingAs($this->guru())->post(route('course.section.store', $course), [])->assertNotFound();

        $this->actingAs($this->admin())
            ->post(route('course.section.store', $course), ['judul' => 'Dari admin', 'tampil' => true])
            ->assertSessionHasNoErrors();

        $this->assertSame(2, $course->sections()->count());
        $this->assertNotSoftDeleted($section);
    }

    public function test_section_of_another_course_is_not_found(): void
    {
        $guru = $this->guru();
        $course = $this->course($guru);
        $other = $this->course($guru);
        $foreign = CourseSection::factory()->for($other)->create();

        $this->actingAs($guru)->delete(route('course.section.destroy', [$course, $foreign]))->assertNotFound();
        $this->actingAs($guru)->patch(route('course.section.pindah', [$course, $foreign]), ['arah' => 'naik'])->assertNotFound();
        $this->assertNotSoftDeleted($foreign);
    }

    public function test_move_up_and_down_normalises_order_and_is_validated(): void
    {
        $guru = $this->guru();
        $course = $this->course($guru);
        $a = CourseSection::factory()->for($course)->create(['judul' => 'A', 'urutan' => 1]);
        $b = CourseSection::factory()->for($course)->create(['judul' => 'B', 'urutan' => 5]);
        $c = CourseSection::factory()->for($course)->create(['judul' => 'C', 'urutan' => 9]);

        $this->actingAs($guru)->patch(route('course.section.pindah', [$course, $c]), ['arah' => 'naik'])->assertSessionHasNoErrors();
        $this->assertSame(['A', 'C', 'B'], $this->orderedJudul($course));
        $this->assertSame([1, 2, 3], $course->sections()->orderBy('urutan')->pluck('urutan')->all());

        $this->actingAs($guru)->patch(route('course.section.pindah', [$course, $a]), ['arah' => 'turun'])->assertSessionHasNoErrors();
        $this->assertSame(['C', 'A', 'B'], $this->orderedJudul($course));

        // Sudah paling atas/bawah: tidak berubah.
        $this->actingAs($guru)->patch(route('course.section.pindah', [$course, $c]), ['arah' => 'naik']);
        $this->actingAs($guru)->patch(route('course.section.pindah', [$course, $b]), ['arah' => 'turun']);
        $this->assertSame(['C', 'A', 'B'], $this->orderedJudul($course));

        $this->actingAs($guru)->patch(route('course.section.pindah', [$course, $b]), ['arah' => 'samping'])
            ->assertSessionHasErrors('arah');
    }

    public function test_siswa_sees_only_visible_and_open_sections_guru_sees_all(): void
    {
        $this->travelTo(now()->startOfMinute());

        $guru = $this->guru();
        $siswa = $this->siswa();
        $course = $this->course($guru, [$siswa]);
        CourseSection::factory()->for($course)->create(['judul' => 'Terbuka', 'urutan' => 1]);
        CourseSection::factory()->for($course)->create(['judul' => 'Tersembunyi', 'urutan' => 2, 'tampil' => false]);
        CourseSection::factory()->for($course)->create(['judul' => 'Nanti', 'urutan' => 3, 'tampil_mulai' => now()->addDay()]);
        CourseSection::factory()->for($course)->create(['judul' => 'Sudah dibuka', 'urutan' => 4, 'tampil_mulai' => now()->subMinute()]);

        $this->actingAs($siswa)->get(route('course.show', $course))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Course::Show')
                ->where('sections', fn (Collection $sections) => $sections->pluck('judul')->all() === ['Terbuka', 'Sudah dibuka'])
                ->where('can.manageSections', false));

        $this->actingAs($guru)->get(route('course.show', $course))
            ->assertInertia(fn (Assert $page) => $page
                ->where('sections', fn (Collection $sections) => $sections->pluck('judul')->all() === ['Terbuka', 'Tersembunyi', 'Nanti', 'Sudah dibuka'])
                ->where('sections.2.terlihat_siswa', false)
                ->where('can.manageSections', true));

        // Setelah waktunya tiba, siswa ikut melihat section terjadwal.
        $this->travel(2)->days();
        $this->actingAs($siswa)->get(route('course.show', $course))
            ->assertInertia(fn (Assert $page) => $page
                ->where('sections', fn (Collection $sections) => $sections->pluck('judul')->all() === ['Terbuka', 'Nanti', 'Sudah dibuka']));
    }
}
