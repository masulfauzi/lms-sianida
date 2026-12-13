<?php

namespace Tests\Feature\Modules;

use App\Http\Modules\Course\Models\CourseSection;
use App\Http\Modules\Course\Tests\Feature\CourseTestCase;
use App\Http\Modules\Materi\Models\Material;
use App\Http\Modules\Tugas\Models\Assignment;

/**
 * Integrasi dua modul saudara yang tidak saling mengimpor: materi dan tugas berbagi ruang `urutan`
 * per section (SectionItemService modul Course) dan ikut terhapus/dipulihkan bersama section.
 * Test ini sengaja berada di luar kedua modul.
 */
class MateriTugasIntegrationTest extends CourseTestCase
{
    public function test_materials_and_assignments_share_ordering_on_course_page(): void
    {
        $guru = $this->guru();
        $siswa = $this->siswa();
        $course = $this->course($guru, [$siswa]);
        $section = CourseSection::factory()->for($course)->create(['urutan' => 1]);
        $this->actingAs($guru);

        $this->post(route('materi.store', [$course, $section]), ['judul' => 'Materi A', 'jenis' => 'tautan', 'url' => 'https://example.com', 'terbit' => true])->assertSessionHasNoErrors();
        $this->post(route('tugas.store', [$course, $section]), ['judul' => 'Tugas B', 'cara_kumpul' => 'teks', 'nilai_maks' => 100, 'terbit' => true])->assertSessionHasNoErrors();
        $this->post(route('materi.store', [$course, $section]), ['judul' => 'Materi C', 'jenis' => 'tautan', 'url' => 'https://example.org', 'terbit' => true])->assertSessionHasNoErrors();

        $titles = fn () => collect($this->actingAs($siswa)->get(route('course.show', $course))->viewData('page')['props']['sections'][0]['items'])
            ->map(fn (array $item) => $item['modul'].':'.$item['judul'])->all();

        $this->assertSame(['Materi:Materi A', 'Tugas:Tugas B', 'Materi:Materi C'], $titles());

        $tugas = Assignment::query()->sole();
        $this->actingAs($guru)->patch(route('tugas.pindah', $tugas), ['arah' => 'naik'])->assertRedirect();
        $this->assertSame(['Tugas:Tugas B', 'Materi:Materi A', 'Materi:Materi C'], $titles());

        $materiC = Material::query()->where('judul', 'Materi C')->sole();
        $this->actingAs($guru)->patch(route('materi.pindah', $materiC), ['arah' => 'naik'])->assertRedirect();
        $this->assertSame(['Tugas:Tugas B', 'Materi:Materi C', 'Materi:Materi A'], $titles());

        // Urutan dinormalkan 1..n lintas modul.
        $this->assertSame(1, $tugas->fresh()?->urutan);
        $this->assertSame([2, 3], Material::query()->orderBy('urutan')->pluck('urutan')->all());
    }

    public function test_section_delete_and_restore_cascades_to_both_modules(): void
    {
        $guru = $this->guru();
        $course = $this->course($guru);
        $section = CourseSection::factory()->for($course)->create(['urutan' => 1]);
        $material = Material::factory()->create(['section_id' => $section->id, 'urutan' => 1]);
        $assignment = Assignment::factory()->create(['section_id' => $section->id, 'urutan' => 2]);

        $this->actingAs($guru)->delete(route('course.section.destroy', [$course, $section]))->assertRedirect();
        $this->assertSoftDeleted($material);
        $this->assertSoftDeleted($assignment);

        $section->refresh()->restore();
        $this->assertNotSoftDeleted($material);
        $this->assertNotSoftDeleted($assignment);
    }
}
