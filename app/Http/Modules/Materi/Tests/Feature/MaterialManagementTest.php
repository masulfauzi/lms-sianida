<?php

namespace App\Http\Modules\Materi\Tests\Feature;

use App\Http\Modules\Course\Models\CourseSection;
use App\Http\Modules\Course\Services\SectionItemService;
use App\Http\Modules\Materi\Enums\MaterialType;
use App\Http\Modules\Materi\Models\Material;
use App\Models\Attachment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Buat, ubah, urutkan, terbitkan, hapus, dan pulihkan materi; halaman course menampilkan materi.
 */
class MaterialManagementTest extends MateriTestCase
{
    protected User $guru;

    protected CourseSection $section;

    protected function setUp(): void
    {
        parent::setUp();

        $this->beforeApplicationDestroyed(fn () => SectionItemService::unregister('Tugas'));
        $this->guru = $this->guru();
        $this->section = $this->section($this->course($this->guru));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function store(array $data): Material
    {
        $this->actingAs($this->guru)
            ->post(route('materi.store', [$this->section->course_id, $this->section]), $data)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('course.show', $this->section->course_id));

        return Material::query()->latest('created_at')->latest('id')->firstOrFail();
    }

    public function test_create_form_renders(): void
    {
        $this->actingAs($this->guru)
            ->get(route('materi.create', [$this->section->course_id, $this->section]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Materi::Form')
                ->where('material', null)
                ->where('section.id', $this->section->id)
                ->has('jenisOptions', 4)
                ->where('lampiran.maks_kb', 20480));
    }

    public function test_guru_creates_each_type(): void
    {
        $teks = $this->store(['judul' => 'Teks', 'jenis' => 'teks', 'isi' => '<p>Halo <strong>siswa</strong></p>', 'terbit' => true]);
        $this->assertSame(MaterialType::Teks, $teks->jenis);
        $this->assertSame('<p>Halo <strong>siswa</strong></p>', $teks->isi);
        $this->assertTrue($teks->terbit);
        $this->assertSame($this->guru->id, $teks->dibuat_oleh);

        $tautan = $this->store(['judul' => 'Tautan', 'jenis' => 'tautan', 'url' => 'https://example.com/a?b=1']);
        $this->assertSame('https://example.com/a?b=1', $tautan->url);
        $this->assertFalse($tautan->terbit, 'Bawaan: draf.');

        $video = $this->store(['judul' => 'Video', 'jenis' => 'video', 'url' => 'https://youtu.be/dQw4w9WgXcQ']);
        $this->assertSame(MaterialType::Video, $video->jenis);

        $file = $this->store(['judul' => 'Berkas', 'jenis' => 'file', 'berkas' => [$this->pdf(), $this->docx()]]);
        $this->assertSame(2, $file->attachments()->count());

        $this->assertSame([1, 2, 3, 4], Material::query()->orderBy('urutan')->pluck('urutan')->all());
    }

    public function test_validation_per_type(): void
    {
        $url = route('materi.store', [$this->section->course_id, $this->section]);
        $this->actingAs($this->guru);

        $this->post($url, ['judul' => '', 'jenis' => 'lain'])->assertSessionHasErrors(['judul', 'jenis']);
        $this->post($url, ['judul' => 'a', 'jenis' => 'teks', 'isi' => ''])->assertSessionHasErrors('isi');
        $this->post($url, ['judul' => 'a', 'jenis' => 'teks', 'isi' => '<script>alert(1)</script><p> </p>'])->assertSessionHasErrors('isi');
        $this->post($url, ['judul' => 'a', 'jenis' => 'file'])->assertSessionHasErrors('berkas');
        $this->post($url, ['judul' => 'a', 'jenis' => 'teks', 'isi' => '<p>x</p>', 'berkas' => [$this->pdf()]])->assertSessionHasErrors('berkas');
        $this->post($url, ['judul' => 'a', 'jenis' => 'teks', 'isi' => '<p>x</p>', 'url' => 'https://example.com'])->assertSessionHasErrors('url');
        $this->post($url, ['judul' => 'a', 'jenis' => 'tautan'])->assertSessionHasErrors('url');

        foreach (['javascript:alert(1)', 'ftp://example.com/a', 'data:text/html,hi', '//example.com', 'bukan url'] as $bad) {
            $this->post($url, ['judul' => 'a', 'jenis' => 'tautan', 'url' => $bad])->assertSessionHasErrors('url');
        }

        $this->assertSame(0, Material::withTrashed()->count());
    }

    public function test_video_url_must_be_youtube_or_vimeo(): void
    {
        $url = route('materi.store', [$this->section->course_id, $this->section]);
        $this->actingAs($this->guru);

        foreach ([
            'https://example.com/video.mp4',
            'https://youtube.com.evil.test/watch?v=dQw4w9WgXcQ',
            'https://www.youtube.com/watch?v=pendek',
            'https://vimeo.com/channels/staffpicks',
            'javascript:alert(1)//youtube.com/watch?v=dQw4w9WgXcQ',
            'http://user@www.youtube.com/watch?v=dQw4w9WgXcQ',
        ] as $bad) {
            $this->post($url, ['judul' => 'v', 'jenis' => 'video', 'url' => $bad])->assertSessionHasErrors('url');
        }

        $video = $this->store(['judul' => 'v', 'jenis' => 'video', 'url' => 'https://vimeo.com/76979871']);

        $this->get(route('materi.show', $video))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Materi::Show')
                ->where('material.embed_url', 'https://player.vimeo.com/video/76979871?dnt=1'));
    }

    public function test_text_is_sanitized_on_save(): void
    {
        $material = $this->store([
            'judul' => 'XSS',
            'jenis' => 'teks',
            'isi' => '<p onclick="x()">Aman<script>alert(1)</script><img src=x onerror=alert(1)><a href="javascript:alert(1)">j</a><a href="https://ok.test">ok</a></p><iframe src="https://evil.test"></iframe>',
        ]);

        $this->assertSame(
            '<p>Aman<a rel="noopener noreferrer nofollow" target="_blank">j</a><a href="https://ok.test" rel="noopener noreferrer nofollow" target="_blank">ok</a></p>',
            $material->isi,
        );

        $this->put(route('materi.update', $material), ['judul' => 'XSS', 'isi' => '<svg onload=alert(1)><circle r="1"/></svg><p>teks</p>'])
            ->assertSessionHasNoErrors();
        $this->assertSame('<p>teks</p>', $material->fresh()?->isi);
    }

    public function test_guru_updates_but_cannot_change_type(): void
    {
        $material = $this->store(['judul' => 'Lama', 'jenis' => 'tautan', 'url' => 'https://example.com']);

        $this->put(route('materi.update', $material), ['judul' => 'x', 'jenis' => 'teks', 'url' => 'https://example.com'])
            ->assertSessionHasErrors('jenis');

        $this->put(route('materi.update', $material), ['judul' => 'Baru', 'url' => 'https://example.org', 'isi' => '<p>ket</p>', 'terbit' => true])
            ->assertRedirect(route('materi.show', $material))
            ->assertSessionHasNoErrors();

        $material->refresh();
        $this->assertSame('Baru', $material->judul);
        $this->assertSame('https://example.org', $material->url);
        $this->assertSame('<p>ket</p>', $material->isi);
        $this->assertSame(MaterialType::Tautan, $material->jenis);
        $this->assertTrue($material->terbit);
    }

    public function test_edit_form_renders_without_storage_paths(): void
    {
        [$material, $attachment] = $this->fileMaterial($this->section, $this->guru);

        $response = $this->actingAs($this->guru)->get(route('materi.edit', $material))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Materi::Form')
                ->where('material.id', $material->id)
                ->where('material.lampiran.0.id', $attachment->id)
                ->where('material.lampiran.0.url', route('lampiran.unduh', $attachment, false))
                ->missing('material.lampiran.0.path')
                ->missing('material.lampiran.0.disk'));

        $this->assertStringNotContainsString($attachment->path, (string) $response->getContent());
    }

    public function test_add_and_remove_files_keeps_at_least_one(): void
    {
        [$material, $first] = $this->fileMaterial($this->section, $this->guru);
        $this->actingAs($this->guru);

        $this->delete(route('materi.lampiran.destroy', [$material, $first]))->assertSessionHasErrors('berkas');
        $this->assertNotSoftDeleted($first);

        $this->post(route('materi.lampiran.store', $material), ['berkas' => [$this->png()]])->assertSessionHasNoErrors();
        $this->put(route('materi.update', $material), ['judul' => $material->judul, 'berkas' => [$this->docx()]])->assertSessionHasNoErrors();
        $this->assertSame(3, $material->attachments()->count());

        $this->delete(route('materi.lampiran.destroy', [$material, $first]))->assertSessionHasNoErrors();
        $this->assertSoftDeleted($first);
        Storage::disk('lampiran')->assertExists($first->path);
        $this->assertSame(2, $material->attachments()->count());
    }

    public function test_files_only_for_file_type(): void
    {
        $material = $this->store(['judul' => 'T', 'jenis' => 'tautan', 'url' => 'https://example.com']);

        $this->post(route('materi.lampiran.store', $material), ['berkas' => [$this->pdf()]])->assertSessionHasErrors('berkas');
        $this->put(route('materi.update', $material), ['judul' => 'T', 'url' => 'https://example.com', 'berkas' => [$this->pdf()]])->assertSessionHasErrors('berkas');
        $this->assertSame(0, Attachment::query()->count());
    }

    public function test_publish_toggle(): void
    {
        $material = $this->material($this->section, ['terbit' => false], $this->guru);
        $this->actingAs($this->guru);

        $this->patch(route('materi.terbit', $material), ['aktif' => true])->assertSessionHasNoErrors();
        $this->assertTrue($material->refresh()->terbit);
        $this->patch(route('materi.terbit', $material), ['aktif' => false])->assertSessionHasNoErrors();
        $this->assertFalse($material->refresh()->terbit);
        $this->patch(route('materi.terbit', $material), ['aktif' => 'x'])->assertSessionHasErrors('aktif');
    }

    public function test_reorder_within_section(): void
    {
        $a = $this->store(['judul' => 'A', 'jenis' => 'tautan', 'url' => 'https://a.test']);
        $b = $this->store(['judul' => 'B', 'jenis' => 'tautan', 'url' => 'https://b.test']);
        $c = $this->store(['judul' => 'C', 'jenis' => 'tautan', 'url' => 'https://c.test']);
        $order = fn () => Material::query()->orderBy('urutan')->pluck('judul')->all();

        $this->patch(route('materi.pindah', $c), ['arah' => 'naik'])->assertSessionHasNoErrors();
        $this->assertSame(['A', 'C', 'B'], $order());

        $this->patch(route('materi.pindah', $a), ['arah' => 'naik'])->assertSessionHasNoErrors();
        $this->assertSame(['A', 'C', 'B'], $order(), 'Paling atas tidak bergerak.');

        $this->patch(route('materi.pindah', $a), ['arah' => 'turun']);
        $this->assertSame(['C', 'A', 'B'], $order());
        $this->assertSame([1, 2, 3], Material::query()->orderBy('urutan')->pluck('urutan')->all());

        $this->patch(route('materi.pindah', $a), ['arah' => 'kiri'])->assertSessionHasErrors('arah');

        // Section lain tidak terpengaruh.
        $other = $this->material($this->section($this->section->course()->firstOrFail()), ['urutan' => 1]);
        $this->patch(route('materi.pindah', $b), ['arah' => 'naik']);
        $this->assertSame(1, $other->fresh()?->urutan);
        $this->assertSame(['C', 'B', 'A'], Material::query()->where('section_id', $this->section->id)->orderBy('urutan')->pluck('judul')->all());
    }

    public function test_ordering_is_shared_with_other_section_item_sources(): void
    {
        // Sumber item tiruan (mis. tugas tahap 5) di ruang urutan yang sama.
        FakeSectionItems::$positions = ['tugas-1' => 2];
        SectionItemService::register('Tugas', FakeSectionItems::class);

        $a = $this->store(['judul' => 'A', 'jenis' => 'tautan', 'url' => 'https://a.test']);
        $this->assertSame(3, $a->urutan, 'Item baru ditaruh sesudah item sumber lain.');

        $this->patch(route('materi.pindah', $a), ['arah' => 'naik'])->assertSessionHasNoErrors();
        $this->assertSame(1, $a->fresh()?->urutan);
        $this->assertSame(['tugas-1' => 2], FakeSectionItems::$positions);

        $this->get(route('course.show', $this->section->course_id))
            ->assertInertia(fn (Assert $page) => $page
                ->where('sections.0.items.0.modul', 'Materi')
                ->where('sections.0.items.1.modul', 'Tugas'));
    }

    public function test_delete_and_restore(): void
    {
        [$material, $attachment] = $this->fileMaterial($this->section, $this->guru);
        $this->actingAs($this->guru);

        $this->delete(route('materi.destroy', $material))->assertRedirect(route('course.show', $this->section->course_id));
        $this->assertSoftDeleted($material);
        $this->assertSoftDeleted($attachment);
        Storage::disk('lampiran')->assertExists($attachment->path);

        $this->get(route('materi.terhapus', $this->section->course_id))
            ->assertInertia(fn (Assert $page) => $page->component('Materi::Trashed')->has('items', 1)->where('items.0.id', $material->id));

        $this->patch(route('materi.restore', $material))->assertRedirect();
        $this->assertNotSoftDeleted($material);
        $this->assertNotSoftDeleted($attachment);

        $this->patch(route('materi.restore', $material))->assertNotFound();
    }

    public function test_course_page_lists_materials_in_order_with_visibility(): void
    {
        $siswa = $this->siswa();
        $course = $this->course($this->guru, [$siswa]);
        $open = $this->section($course, ['urutan' => 1]);
        $hidden = $this->section($course, ['urutan' => 2, 'tampil' => false]);
        $empty = $this->section($course, ['urutan' => 3]);

        $this->material($open, ['judul' => 'Kedua', 'urutan' => 2]);
        $this->material($open, ['judul' => 'Pertama', 'urutan' => 1]);
        $this->material($open, ['judul' => 'Draf', 'urutan' => 3, 'terbit' => false]);
        $this->material($hidden, ['judul' => 'Tersembunyi', 'urutan' => 1]);

        $this->actingAs($this->guru)->get(route('course.show', $course))
            ->assertInertia(fn (Assert $page) => $page->has('sections', 3)
                ->where('sections.0.items.0.judul', 'Pertama')
                ->where('sections.0.items.1.judul', 'Kedua')
                ->where('sections.0.items.2.judul', 'Draf')
                ->where('sections.0.items.0.kelola', true)
                ->where('sections.1.items.0.judul', 'Tersembunyi')
                ->where('sections.2.items', [])
                ->where('materiCourse.kelola', true)
                ->where('materiCourse.tracking', true));

        $this->actingAs($siswa)->get(route('course.show', $course))
            ->assertInertia(fn (Assert $page) => $page
                ->has('sections', 2)
                ->has('sections.0.items', 2)
                ->where('sections.0.items.0.judul', 'Pertama')
                ->where('sections.0.items.0.selesai', null)
                ->where('sections.0.items.0.kelola', false)
                ->where('sections.1.items', [])
                ->where('materiCourse.kelola', false)
                ->where('materiCourse.tracking', false));

        $this->assertSame($empty->id, $empty->id);
    }

    public function test_course_page_has_no_n_plus_one_for_materials(): void
    {
        $siswa = $this->siswa();
        $course = $this->course($this->guru, [$siswa]);
        $countQueries = function () use ($course, $siswa) {
            $this->actingAs($siswa);
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('course.show', $course))->assertOk();
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $count;
        };

        $section = $this->section($course);
        $this->material($section);
        $countQueries(); // pemanasan cache permission
        $before = $countQueries();

        foreach (range(1, 5) as $i) {
            $s = $this->section($course, ['urutan' => $i + 1]);
            $this->material($s);
            $this->material($s);
        }

        $this->assertSame($before, $countQueries());
    }
}
