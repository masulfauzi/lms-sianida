<?php

namespace App\Http\Modules\Tugas\Tests\Feature;

use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Models\CourseSection;
use App\Http\Modules\Tugas\Enums\CaraKumpul;
use App\Http\Modules\Tugas\Models\Assignment;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Buat, ubah, validasi waktu dan nilai, terbit, urutan, berkas instruksi, hapus dan pulihkan.
 */
class AssignmentManagementTest extends TugasTestCase
{
    protected User $guru;

    protected Course $course;

    protected CourseSection $section;

    protected function setUp(): void
    {
        parent::setUp();

        $this->guru = $this->guru();
        $this->course = $this->course($this->guru, [$this->siswa()]);
        $this->section = $this->section($this->course);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function payload(array $overrides = []): array
    {
        return [
            'judul' => 'Laporan praktikum',
            'instruksi' => '<p>Kerjakan <strong>semua</strong> soal.</p><script>alert(1)</script>',
            'cara_kumpul' => 'file',
            'dibuka_pada' => now()->addHour()->toIso8601String(),
            'tenggat' => now()->addDays(7)->toIso8601String(),
            'boleh_terlambat' => true,
            'batas_terlambat' => now()->addDays(9)->toIso8601String(),
            'nilai_maks' => 100,
            'jenis_file' => ['pdf', 'docx'],
            'maks_file' => 3,
            'terbit' => true,
            ...$overrides,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return TestResponse<Response>
     */
    protected function store(array $data): TestResponse
    {
        return $this->actingAs($this->guru)->post(route('tugas.store', [$this->course, $this->section]), $data);
    }

    public function test_create_page_renders(): void
    {
        $this->actingAs($this->guru)->get(route('tugas.create', [$this->course, $this->section]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Tugas::Form')->where('assignment', null)->has('caraOptions', 4));
    }

    public function test_guru_creates_assignment_with_files_and_sanitized_instructions(): void
    {
        $response = $this->store($this->payload(['berkas' => [$this->pdf('soal.pdf')]]));

        $assignment = Assignment::query()->firstOrFail();
        $response->assertRedirect(route('tugas.show', $assignment))->assertSessionHasNoErrors();

        $this->assertSame('Laporan praktikum', $assignment->judul);
        $this->assertStringNotContainsString('<script', (string) $assignment->instruksi);
        $this->assertStringContainsString('<strong>semua</strong>', (string) $assignment->instruksi);
        $this->assertSame(CaraKumpul::File, $assignment->cara_kumpul);
        $this->assertTrue($assignment->boleh_terlambat);
        $this->assertNotNull($assignment->batas_terlambat);
        $this->assertSame(['pdf', 'docx'], $assignment->jenis_file);
        $this->assertSame(3, $assignment->maks_file);
        $this->assertSame($this->guru->id, $assignment->dibuat_oleh);
        $this->assertSame(1, $assignment->urutan);
        $this->assertTrue($assignment->terbit);

        $attachment = $assignment->attachments()->firstOrFail();
        $this->assertSame('tugas', $attachment->attachable_type);
        Storage::disk('lampiran')->assertExists($attachment->path);
    }

    public function test_new_assignment_is_draft_unless_published_and_defaults_nilai_maks(): void
    {
        $this->store(['judul' => 'Draf', 'cara_kumpul' => 'teks', 'nilai_maks' => 100])->assertSessionHasNoErrors();

        $assignment = Assignment::query()->firstOrFail();
        $this->assertFalse($assignment->terbit);
        $this->assertSame(100, $assignment->nilai_maks);
        $this->assertNull($assignment->tenggat);
    }

    public function test_time_order_is_validated(): void
    {
        $at = fn (int $hours) => now()->addHours($hours)->toIso8601String();

        // tenggat harus setelah dibuka_pada
        $this->store($this->payload(['dibuka_pada' => $at(5), 'tenggat' => $at(5)]))->assertSessionHasErrors('tenggat');
        $this->store($this->payload(['dibuka_pada' => $at(5), 'tenggat' => $at(4)]))->assertSessionHasErrors('tenggat');
        // batas_terlambat harus setelah tenggat
        $this->store($this->payload(['tenggat' => $at(10), 'batas_terlambat' => $at(10)]))->assertSessionHasErrors('batas_terlambat');
        $this->store($this->payload(['tenggat' => $at(10), 'batas_terlambat' => $at(9)]))->assertSessionHasErrors('batas_terlambat');
        // boleh terlambat butuh tenggat
        $this->store($this->payload(['tenggat' => null, 'batas_terlambat' => null]))->assertSessionHasErrors('tenggat');
        // tanggal tidak valid
        $this->store($this->payload(['dibuka_pada' => 'besok']))->assertSessionHasErrors('dibuka_pada');

        $this->assertSame(0, Assignment::query()->count());

        // Hanya sebagian diisi: tetap valid.
        $this->store($this->payload(['dibuka_pada' => null, 'boleh_terlambat' => false, 'batas_terlambat' => $at(1)]))->assertSessionHasNoErrors();
        $this->assertNull(Assignment::query()->firstOrFail()->batas_terlambat, 'batas_terlambat diabaikan bila tidak boleh terlambat.');
    }

    public function test_other_field_rules(): void
    {
        $this->store($this->payload(['judul' => '']))->assertSessionHasErrors('judul');
        $this->store($this->payload(['cara_kumpul' => 'pos']))->assertSessionHasErrors('cara_kumpul');
        $this->store($this->payload(['nilai_maks' => 0]))->assertSessionHasErrors('nilai_maks');
        $this->store($this->payload(['nilai_maks' => 1001]))->assertSessionHasErrors('nilai_maks');
        $this->store($this->payload(['nilai_maks' => 10.5]))->assertSessionHasErrors('nilai_maks');
        $this->store($this->payload(['jenis_file' => ['exe']]))->assertSessionHasErrors('jenis_file.0');
        $this->store($this->payload(['maks_file' => 0]))->assertSessionHasErrors('maks_file');
        $this->store($this->payload(['berkas' => [UploadedFile::fake()->createWithContent('virus.exe', 'MZ')]]))->assertSessionHasErrors('berkas.0');

        $this->assertSame(0, Assignment::query()->count());
    }

    public function test_irrelevant_fields_are_cleared_for_cara_kumpul(): void
    {
        $this->store($this->payload(['cara_kumpul' => 'luring']))->assertSessionHasNoErrors();

        $luring = Assignment::query()->firstOrFail();
        $this->assertNull($luring->jenis_file);
        $this->assertNull($luring->maks_file);
        $this->assertFalse($luring->boleh_terlambat);
        $this->assertNull($luring->batas_terlambat);
    }

    public function test_update_edit_page_and_fields(): void
    {
        $assignment = $this->assignment($this->section, [], $this->guru);

        $this->actingAs($this->guru)->get(route('tugas.edit', $assignment))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Tugas::Form')->where('assignment.id', $assignment->id));

        $this->actingAs($this->guru)
            ->put(route('tugas.update', $assignment), $this->payload(['judul' => 'Baru', 'cara_kumpul' => 'keduanya', 'nilai_maks' => 20]))
            ->assertRedirect(route('tugas.show', $assignment))
            ->assertSessionHasNoErrors();

        $assignment->refresh();
        $this->assertSame('Baru', $assignment->judul);
        $this->assertSame(CaraKumpul::Keduanya, $assignment->cara_kumpul);
        $this->assertSame(20, $assignment->nilai_maks);
        $this->assertTrue($assignment->terbit);
    }

    public function test_publish_toggle(): void
    {
        $assignment = $this->assignment($this->section, ['terbit' => true], $this->guru);

        $this->actingAs($this->guru)->patch(route('tugas.terbit', $assignment), ['aktif' => false])->assertRedirect();
        $this->assertFalse($assignment->refresh()->terbit);
        $this->actingAs($this->guru)->patch(route('tugas.terbit', $assignment), ['aktif' => true])->assertRedirect();
        $this->assertTrue($assignment->refresh()->terbit);
        $this->actingAs($this->guru)->patch(route('tugas.terbit', $assignment), ['aktif' => 'mungkin'])->assertSessionHasErrors('aktif');
    }

    public function test_move_reorders_within_section(): void
    {
        $this->store(['judul' => 'Satu', 'cara_kumpul' => 'teks', 'nilai_maks' => 100]);
        $this->store(['judul' => 'Dua', 'cara_kumpul' => 'teks', 'nilai_maks' => 100]);
        $this->store(['judul' => 'Tiga', 'cara_kumpul' => 'teks', 'nilai_maks' => 100]);
        $order = fn () => Assignment::query()->orderBy('urutan')->pluck('judul')->all();
        $this->assertSame(['Satu', 'Dua', 'Tiga'], $order());

        $tiga = Assignment::query()->where('judul', 'Tiga')->firstOrFail();
        $this->actingAs($this->guru)->patch(route('tugas.pindah', $tiga), ['arah' => 'naik'])->assertRedirect();
        $this->assertSame(['Satu', 'Tiga', 'Dua'], $order());
        $this->assertSame([1, 2, 3], Assignment::query()->orderBy('urutan')->pluck('urutan')->all());

        $this->actingAs($this->guru)->patch(route('tugas.pindah', $tiga), ['arah' => 'samping'])->assertSessionHasErrors('arah');
    }

    public function test_remove_instruction_file(): void
    {
        $this->store($this->payload(['berkas' => [$this->pdf('a.pdf'), $this->pdf('b.pdf')]]));
        $assignment = Assignment::query()->firstOrFail();
        $file = $assignment->attachments()->where('nama_asli', 'a.pdf')->firstOrFail();

        $this->actingAs($this->guru)->delete(route('tugas.lampiran.destroy', [$assignment, $file]))->assertRedirect();

        $this->assertSoftDeleted($file);
        Storage::disk('lampiran')->assertExists($file->path);
        $this->assertSame(['b.pdf'], $assignment->attachments()->pluck('nama_asli')->all());
    }

    public function test_delete_trash_tab_and_restore(): void
    {
        $assignment = $this->assignment($this->section, ['judul' => 'Hapus saya'], $this->guru);

        $this->actingAs($this->guru)->delete(route('tugas.destroy', $assignment))->assertRedirect(route('course.show', $this->course));
        $this->assertSoftDeleted($assignment);

        $this->actingAs($this->guru)->get(route('tugas.terhapus', $this->course))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Tugas::Trashed')->has('items', 1)->where('items.0.judul', 'Hapus saya'));

        $this->actingAs($this->guru)->patch(route('tugas.restore', $assignment))->assertRedirect();
        $this->assertNotSoftDeleted($assignment);
    }

    public function test_course_page_lists_assignments_for_siswa_only_when_visible(): void
    {
        $siswa = $this->siswa();
        $course = $this->course($this->guru, [$siswa]);
        $section = $this->section($course);
        $visible = $this->assignment($section, ['judul' => 'Terlihat', 'urutan' => 1]);
        $this->assignment($section, ['judul' => 'Draf', 'urutan' => 2, 'terbit' => false]);
        $this->assignment($section, ['judul' => 'Nanti', 'urutan' => 3, 'dibuka_pada' => now()->addDay()]);
        $this->submit($visible, $siswa);

        $this->actingAs($siswa)->get(route('course.show', $course))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('sections.0.items', 1)
                ->where('sections.0.items.0.modul', 'Tugas')
                ->where('sections.0.items.0.judul', 'Terlihat')
                ->where('sections.0.items.0.status', 'dikumpulkan')
                ->where('sections.0.items.0.kelola', false));

        $this->actingAs($this->guru)->get(route('course.show', $course))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('sections.0.items', 3)
                ->where('sections.0.items.0.status', null)
                ->where('sections.0.items.0.kelola', true)
                ->where('tugasCourse', ['kelola' => true, 'nilai' => true]));
    }
}
