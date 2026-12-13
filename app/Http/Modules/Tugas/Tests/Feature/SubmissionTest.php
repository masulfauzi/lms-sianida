<?php

namespace App\Http\Modules\Tugas\Tests\Feature;

use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Models\CourseMember;
use App\Http\Modules\Course\Models\CourseSection;
use App\Http\Modules\Tugas\Enums\CaraKumpul;
use App\Http\Modules\Tugas\Enums\SubmissionStatus;
use App\Http\Modules\Tugas\Models\Assignment;
use App\Http\Modules\Tugas\Models\Submission;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pengumpulan jawaban siswa: mesin status, aturan tenggat/terlambat, draf, cara kumpul, berkas.
 */
class SubmissionTest extends TugasTestCase
{
    protected User $guru;

    protected User $siswa;

    protected Course $course;

    protected CourseSection $section;

    protected function setUp(): void
    {
        parent::setUp();

        $this->guru = $this->guru();
        $this->siswa = $this->siswa();
        $this->course = $this->course($this->guru, [$this->siswa]);
        $this->section = $this->section($this->course);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return TestResponse<Response>
     */
    protected function save(Assignment $assignment, array $data, bool $kumpul = true): TestResponse
    {
        return $this->actingAs($this->siswa)
            ->from(route('tugas.show', $assignment))
            ->post(route('tugas.jawaban.simpan', $assignment), ['kumpul' => $kumpul, ...$data]);
    }

    protected function row(Assignment $assignment): Submission
    {
        return Submission::query()->where('assignment_id', $assignment->id)->where('siswa_id', $this->siswa->id)->firstOrFail();
    }

    protected function hasRow(Assignment $assignment): bool
    {
        return Submission::query()->where('assignment_id', $assignment->id)->where('siswa_id', $this->siswa->id)->exists();
    }

    protected function grade(Assignment $assignment, float $nilai = 80): void
    {
        $this->actingAs($this->guru)
            ->put(route('tugas.nilai', ['assignment' => $assignment, 'siswa' => $this->siswa]), ['nilai' => $nilai, 'umpan_balik' => 'Bagus'])
            ->assertSessionHasNoErrors();
    }

    protected function returnIt(Assignment $assignment, string $komentar = 'Perbaiki bagian 2'): void
    {
        $this->actingAs($this->guru)
            ->patch(route('tugas.kembalikan', ['assignment' => $assignment, 'siswa' => $this->siswa]), ['umpan_balik' => $komentar])
            ->assertSessionHasNoErrors();
    }

    public function test_submit_on_time(): void
    {
        $assignment = $this->assignment($this->section);

        $this->save($assignment, ['jawaban_teks' => '  Jawaban saya  '])->assertRedirect()->assertSessionHasNoErrors();

        $row = $this->row($assignment);
        $this->assertSame(SubmissionStatus::Dikumpulkan, $row->status);
        $this->assertSame('Jawaban saya', $row->jawaban_teks);
        $this->assertFalse($row->terlambat);
        $this->assertSame(self::NOW, $row->dikumpulkan_pada?->format('Y-m-d H:i:s'));
    }

    public function test_submit_without_deadline_is_never_late(): void
    {
        $assignment = $this->assignment($this->section, ['tenggat' => null]);
        $this->travel(1)->years();

        $this->save($assignment, ['jawaban_teks' => 'x'])->assertSessionHasNoErrors();
        $this->assertFalse($this->row($assignment)->terlambat);
    }

    public function test_late_submission_allowed_is_marked_late(): void
    {
        $assignment = $this->assignment($this->section, [
            'tenggat' => now()->subHour(), 'boleh_terlambat' => true, 'batas_terlambat' => now()->addDay(),
        ]);

        $this->save($assignment, ['jawaban_teks' => 'x'])->assertSessionHasNoErrors();

        $this->assertSame(SubmissionStatus::Dikumpulkan, $this->row($assignment)->status);
        $this->assertTrue($this->row($assignment)->terlambat);
    }

    public function test_late_allowed_without_limit_stays_open(): void
    {
        $assignment = $this->assignment($this->section, [
            'tenggat' => now()->subMonth(), 'boleh_terlambat' => true, 'batas_terlambat' => null,
        ]);

        $this->save($assignment, ['jawaban_teks' => 'x'])->assertSessionHasNoErrors();
        $this->assertTrue($this->row($assignment)->terlambat);
    }

    public function test_late_submission_forbidden_after_deadline(): void
    {
        $assignment = $this->assignment($this->section, ['tenggat' => now()->subMinute(), 'boleh_terlambat' => false]);

        $this->save($assignment, ['jawaban_teks' => 'x'])->assertSessionHasErrors('jawaban');
        $this->save($assignment, ['jawaban_teks' => 'x'], false)->assertSessionHasErrors('jawaban');
        $this->assertFalse($this->hasRow($assignment));
    }

    public function test_submission_refused_after_batas_terlambat(): void
    {
        $assignment = $this->assignment($this->section, [
            'tenggat' => now()->subDays(2), 'boleh_terlambat' => true, 'batas_terlambat' => now()->subSecond(),
        ]);

        $this->save($assignment, ['jawaban_teks' => 'x'])->assertSessionHasErrors('jawaban');
        $this->assertFalse($this->hasRow($assignment));
    }

    public function test_deadline_boundary_is_inclusive(): void
    {
        $assignment = $this->assignment($this->section, ['tenggat' => now()]);

        $this->save($assignment, ['jawaban_teks' => 'x'])->assertSessionHasNoErrors();
        $this->assertFalse($this->row($assignment)->terlambat);
    }

    public function test_resubmit_until_deadline_then_locked(): void
    {
        $assignment = $this->assignment($this->section, ['tenggat' => now()->addHour()]);
        $this->save($assignment, ['jawaban_teks' => 'Pertama'])->assertSessionHasNoErrors();

        $this->travel(30)->minutes();
        $this->save($assignment, ['jawaban_teks' => 'Kedua'])->assertSessionHasNoErrors();
        $this->assertSame('Kedua', $this->row($assignment)->jawaban_teks);
        $this->assertSame(SubmissionStatus::Dikumpulkan, $this->row($assignment)->status);

        // Setelah dikumpulkan, simpan draf saja ditolak (perubahan lewat kumpul ulang).
        $this->save($assignment, ['jawaban_teks' => 'Draf'], false)->assertSessionHasErrors('jawaban');

        $this->travel(31)->minutes();
        $this->save($assignment, ['jawaban_teks' => 'Ketiga'])->assertSessionHasErrors('jawaban');
        $this->assertSame('Kedua', $this->row($assignment)->jawaban_teks);
    }

    public function test_draft_creates_row_with_status_belum_then_submit(): void
    {
        $assignment = $this->fileAssignment($this->section);

        $this->save($assignment, ['berkas' => [$this->pdf()]], false)->assertSessionHasNoErrors();
        $row = $this->row($assignment);
        $this->assertSame(SubmissionStatus::Belum, $row->status);
        $this->assertNull($row->dikumpulkan_pada);
        $this->assertSame(1, $row->attachments()->count());

        // Draf tidak dihitung sebagai mengumpulkan di tracking.
        $this->actingAs($this->guru)->get(route('tugas.tracking', $assignment))
            ->assertInertia(fn ($page) => $page->where('counts.belum', 1)->where('counts.dikumpulkan', 0));

        $this->save($assignment, [])->assertSessionHasNoErrors();
        $this->assertSame(SubmissionStatus::Dikumpulkan, $this->row($assignment)->status);
        $this->assertSame(1, Submission::query()->count());
    }

    public function test_submit_requires_content_for_cara_kumpul(): void
    {
        $file = $this->fileAssignment($this->section);
        $this->save($file, [])->assertSessionHasErrors('jawaban');
        $this->save($file, ['jawaban_teks' => 'teks'])->assertSessionHasErrors('jawaban_teks');

        $teks = $this->assignment($this->section, ['cara_kumpul' => CaraKumpul::Teks]);
        $this->save($teks, ['jawaban_teks' => '   '])->assertSessionHasErrors('jawaban');
        $this->save($teks, ['berkas' => [$this->pdf()]])->assertSessionHasErrors('berkas');

        $keduanya = $this->assignment($this->section, ['cara_kumpul' => CaraKumpul::Keduanya]);
        $this->save($keduanya, [])->assertSessionHasErrors('jawaban');
        $this->save($keduanya, ['berkas' => [$this->pdf()]])->assertSessionHasNoErrors();

        $this->assertFalse($this->hasRow($file));
        $this->assertFalse($this->hasRow($teks));
    }

    public function test_luring_assignment_cannot_be_submitted(): void
    {
        $assignment = $this->assignment($this->section, ['cara_kumpul' => CaraKumpul::Luring]);

        $this->actingAs($this->siswa)->get(route('tugas.show', $assignment))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('can.submit', false)->where('can.edit_jawaban', false));
        $this->save($assignment, ['jawaban_teks' => 'x'])->assertForbidden();
        $this->assertFalse($this->hasRow($assignment));
    }

    public function test_file_rules_follow_jenis_file_and_maks_file(): void
    {
        $assignment = $this->fileAssignment($this->section, ['jenis_file' => ['pdf'], 'maks_file' => 2]);

        $this->save($assignment, ['berkas' => [$this->png()]])->assertSessionHasErrors('berkas.0');
        $this->save($assignment, ['berkas' => [$this->pdf('a.pdf'), $this->pdf('b.pdf'), $this->pdf('c.pdf')]])->assertSessionHasErrors('berkas');
        $this->assertFalse($this->hasRow($assignment));

        $this->save($assignment, ['berkas' => [$this->pdf('a.pdf')]], false)->assertSessionHasNoErrors();
        $this->save($assignment, ['berkas' => [$this->pdf('b.pdf')]], false)->assertSessionHasNoErrors();
        $this->save($assignment, ['berkas' => [$this->pdf('c.pdf')]], false)->assertSessionHasErrors('berkas');

        $row = $this->row($assignment);
        $this->assertSame(2, $row->attachments()->count());

        // Lepas satu lalu tambah satu dalam satu permintaan.
        $first = $row->attachments()->orderBy('nama_asli')->firstOrFail();
        $this->save($assignment, ['hapus_berkas' => [$first->id], 'berkas' => [$this->pdf('d.pdf')]])->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing(['b.pdf', 'd.pdf'], $row->attachments()->pluck('nama_asli')->all());
        $this->assertSoftDeleted($first);
    }

    public function test_jenis_file_outside_global_list_is_ignored(): void
    {
        config(['lampiran.ekstensi' => ['pdf', 'png']]);
        $assignment = $this->fileAssignment($this->section, ['jenis_file' => ['pdf', 'exe']]);

        $this->assertSame(['pdf'], $assignment->allowedExtensions());
    }

    public function test_cannot_remove_files_of_another_submission(): void
    {
        $assignment = $this->fileAssignment($this->section);
        $other = $this->siswa();
        CourseMember::factory()->for($this->course)->create(['user_id' => $other->id, 'peran' => 'siswa']);
        $foreign = $this->submit($assignment, $other, null, [$this->pdf()])->attachments()->firstOrFail();

        $this->save($assignment, ['hapus_berkas' => [$foreign->id], 'berkas' => [$this->pdf()]])->assertSessionHasNoErrors();
        $this->assertNotSoftDeleted($foreign);
    }

    public function test_graded_submission_is_locked_for_siswa(): void
    {
        $assignment = $this->assignment($this->section);
        $this->submit($assignment, $this->siswa);
        $this->grade($assignment);

        $this->save($assignment, ['jawaban_teks' => 'Ubah'])->assertSessionHasErrors('jawaban');
        $this->save($assignment, ['jawaban_teks' => 'Ubah'], false)->assertSessionHasErrors('jawaban');
        $this->assertSame(SubmissionStatus::Dinilai, $this->row($assignment)->status);
    }

    public function test_returned_submission_reopens_editing_after_deadline_until_graded_again(): void
    {
        $assignment = $this->assignment($this->section, ['tenggat' => now()->addHour()]);
        $this->submit($assignment, $this->siswa, 'Awal');
        $this->grade($assignment, 60);

        $this->travel(2)->days(); // lewat tenggat
        $this->returnIt($assignment);

        $row = $this->row($assignment);
        $this->assertSame(SubmissionStatus::Dikembalikan, $row->status);
        $this->assertNull($row->nilai);
        $this->assertSame('Perbaiki bagian 2', $row->umpan_balik);

        // Draf revisi tetap berstatus dikembalikan.
        $this->save($assignment, ['jawaban_teks' => 'Revisi draf'], false)->assertSessionHasNoErrors();
        $this->assertSame(SubmissionStatus::Dikembalikan, $this->row($assignment)->status);

        // Kumpul ulang setelah tenggat: diterima; status terlambat tetap dari pengumpulan awal.
        $this->save($assignment, ['jawaban_teks' => 'Revisi'])->assertSessionHasNoErrors();
        $row = $this->row($assignment);
        $this->assertSame(SubmissionStatus::Dikumpulkan, $row->status);
        $this->assertFalse($row->terlambat);
        $this->assertSame('Revisi', $row->jawaban_teks);

        // Setelah dikumpulkan lagi dan tenggat lewat: terkunci lagi.
        $this->save($assignment, ['jawaban_teks' => 'Lagi'])->assertSessionHasErrors('jawaban');

        $this->grade($assignment, 90);
        $this->assertSame('90.00', $this->row($assignment)->nilai);
    }

    public function test_return_without_prior_submission_computes_lateness_on_submit(): void
    {
        $assignment = $this->assignment($this->section, ['tenggat' => now()->subDay()]);
        $this->grade($assignment, 0); // tanpa jawaban
        $this->returnIt($assignment, 'Silakan kumpulkan');

        $this->save($assignment, ['jawaban_teks' => 'Akhirnya'])->assertSessionHasNoErrors();
        $this->assertTrue($this->row($assignment)->terlambat);
    }

    public function test_return_is_only_allowed_from_dikumpulkan_or_dinilai(): void
    {
        $assignment = $this->assignment($this->section);
        $route = route('tugas.kembalikan', ['assignment' => $assignment, 'siswa' => $this->siswa]);

        // Tanpa baris.
        $this->actingAs($this->guru)->patch($route, ['umpan_balik' => 'x'])->assertSessionHasErrors('umpan_balik');
        $this->assertFalse($this->hasRow($assignment));

        // Draf (belum).
        $this->submit($assignment, $this->siswa, 'draf', [], false);
        $this->actingAs($this->guru)->patch($route, ['umpan_balik' => 'x'])->assertSessionHasErrors('umpan_balik');
        $this->assertSame(SubmissionStatus::Belum, $this->row($assignment)->status);

        // Dikumpulkan: komentar wajib.
        $this->submit($assignment, $this->siswa);
        $this->actingAs($this->guru)->patch($route, ['umpan_balik' => ''])->assertSessionHasErrors('umpan_balik');
        $this->returnIt($assignment);

        // Sudah dikembalikan: tidak bisa dikembalikan lagi.
        $this->actingAs($this->guru)->patch($route, ['umpan_balik' => 'x'])->assertSessionHasErrors('umpan_balik');
        $this->assertSame(SubmissionStatus::Dikembalikan, $this->row($assignment)->status);
    }

    public function test_luring_cannot_be_returned(): void
    {
        $assignment = $this->assignment($this->section, ['cara_kumpul' => CaraKumpul::Luring]);
        $this->grade($assignment);

        $this->actingAs($this->guru)
            ->patch(route('tugas.kembalikan', ['assignment' => $assignment, 'siswa' => $this->siswa]), ['umpan_balik' => 'x'])
            ->assertSessionHasErrors('umpan_balik');
        $this->assertSame(SubmissionStatus::Dinilai, $this->row($assignment)->status);
    }

    public function test_changing_tenggat_recomputes_lateness(): void
    {
        $assignment = $this->assignment($this->section, ['tenggat' => now()->subHour(), 'boleh_terlambat' => true]);
        $this->submit($assignment, $this->siswa);
        $this->assertTrue($this->row($assignment)->terlambat);

        $this->actingAs($this->guru)->put(route('tugas.update', $assignment), [
            'judul' => $assignment->judul, 'cara_kumpul' => 'teks', 'nilai_maks' => 100,
            'tenggat' => now()->addDay()->toIso8601String(),
        ])->assertSessionHasNoErrors();

        $this->assertFalse($this->row($assignment)->terlambat);
    }

    public function test_soft_deleted_submission_is_restored_not_duplicated(): void
    {
        $assignment = $this->assignment($this->section);
        $first = $this->submit($assignment, $this->siswa, 'Awal');
        $first->delete();

        $this->submit($assignment, $this->siswa, 'Baru');

        $this->assertSame(1, Submission::withTrashed()->count());
        $this->assertSame('Baru', $this->row($assignment)->jawaban_teks);
    }

    public function test_database_allows_one_active_submission_per_siswa_and_assignment(): void
    {
        $assignment = $this->assignment($this->section);
        $first = Submission::factory()->create(['assignment_id' => $assignment->id, 'siswa_id' => $this->siswa->id]);

        try {
            Submission::factory()->create(['assignment_id' => $assignment->id, 'siswa_id' => $this->siswa->id]);
            $this->fail('Baris aktif kedua seharusnya ditolak index unik.');
        } catch (UniqueConstraintViolationException) {
            $this->assertSame(1, Submission::query()->count());
        }

        // Baris terhapus tidak memblokir.
        $first->delete();
        Submission::factory()->create(['assignment_id' => $assignment->id, 'siswa_id' => $this->siswa->id]);
        $this->assertSame(2, Submission::withTrashed()->count());
    }

    public function test_show_page_reports_siswa_state(): void
    {
        $assignment = $this->assignment($this->section);
        $this->submit($assignment, $this->siswa);
        $this->grade($assignment, 85.5);

        $this->actingAs($this->siswa)->get(route('tugas.show', $assignment))
            ->assertInertia(fn ($page) => $page
                ->component('Tugas::Show')
                ->where('submission.status', 'dinilai')
                ->where('submission.nilai', '85.50')
                ->where('submission.umpan_balik', 'Bagus')
                ->where('can.submit', true)
                ->where('can.edit_jawaban', false));
    }

    public function test_grade_and_feedback_are_hidden_until_graded(): void
    {
        $assignment = $this->assignment($this->section);
        $submission = $this->submit($assignment, $this->siswa);
        // Data lama/aneh: nilai ada tetapi status belum dinilai -> tidak dikirim ke siswa.
        $submission->forceFill(['nilai' => '50.00', 'umpan_balik' => 'Draf komentar guru'])->save();

        $this->actingAs($this->siswa)->get(route('tugas.show', $assignment))
            ->assertInertia(fn ($page) => $page
                ->where('submission.status', 'dikumpulkan')
                ->where('submission.nilai', null)
                ->where('submission.umpan_balik', null));
    }
}
