<?php

namespace App\Http\Modules\Tugas\Tests\Feature;

use App\Http\Modules\Course\Enums\CourseStatus;
use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Models\CourseMember;
use App\Http\Modules\Course\Models\CourseSection;
use App\Http\Modules\Tugas\Enums\CaraKumpul;
use App\Http\Modules\Tugas\Models\Assignment;
use App\Models\Attachment;
use App\Models\User;
use App\Services\AttachmentService;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Otorisasi setiap route tugas (dan unduh lampiran tugas/jawaban) untuk setiap peran.
 */
class AssignmentAuthorizationTest extends TugasTestCase
{
    protected User $guru;

    protected User $siswa;

    protected Course $course;

    protected CourseSection $section;

    protected Assignment $assignment;

    protected Attachment $attachment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->guru = $this->guru();
        $this->siswa = $this->siswa();
        $this->course = $this->course($this->guru, [$this->siswa]);
        $this->section = $this->section($this->course);
        $this->assignment = $this->assignment($this->section, ['cara_kumpul' => CaraKumpul::Keduanya]);
        $this->attachment = app(AttachmentService::class)->store($this->assignment, $this->pdf('soal.pdf'), $this->guru);
    }

    /** Route yang hanya boleh dipakai pengelola (tugas.kelola). */
    protected const array MANAGE = ['create', 'store', 'edit', 'update', 'terbit', 'pindah', 'lampiran.destroy', 'terhapus', 'destroy'];

    /** Route penilaian (tugas.nilai). */
    protected const array GRADE = ['rekap', 'rekap.excel', 'tracking', 'jawaban.show', 'nilai', 'kembalikan'];

    /**
     * Semua route tugas: [method, url, data]. destroy terakhir.
     *
     * @return array<string, array{0: string, 1: string, 2?: array<string, mixed>}>
     */
    protected function routes(?Assignment $assignment = null, ?Attachment $attachment = null): array
    {
        $assignment ??= $this->assignment;
        $attachment ??= $this->attachment;
        $section = $assignment->section ?? $this->section;
        $course = $section->course ?? $this->course;
        $siswa = ['assignment' => $assignment, 'siswa' => $this->siswa];

        return [
            'show' => ['get', route('tugas.show', $assignment)],
            'jawaban.simpan' => ['post', route('tugas.jawaban.simpan', $assignment), ['kumpul' => false, 'jawaban_teks' => 'Draf']],
            'create' => ['get', route('tugas.create', [$course, $section])],
            'store' => ['post', route('tugas.store', [$course, $section]), ['judul' => 'Baru', 'cara_kumpul' => 'teks', 'nilai_maks' => 100]],
            'edit' => ['get', route('tugas.edit', $assignment)],
            'update' => ['put', route('tugas.update', $assignment), ['judul' => 'Ubah', 'cara_kumpul' => 'keduanya', 'nilai_maks' => 100, 'tenggat' => now()->addDays(3)->toIso8601String()]],
            'terbit' => ['patch', route('tugas.terbit', $assignment), ['aktif' => true]],
            'pindah' => ['patch', route('tugas.pindah', $assignment), ['arah' => 'turun']],
            'lampiran.destroy' => ['delete', route('tugas.lampiran.destroy', [$assignment, $attachment])],
            'terhapus' => ['get', route('tugas.terhapus', $course)],
            'rekap' => ['get', route('tugas.rekap', $course)],
            'rekap.excel' => ['get', route('tugas.rekap.excel', $course)],
            'tracking' => ['get', route('tugas.tracking', $assignment)],
            'jawaban.show' => ['get', route('tugas.jawaban.show', $siswa)],
            'nilai' => ['put', route('tugas.nilai', $siswa), ['nilai' => 80]],
            'kembalikan' => ['patch', route('tugas.kembalikan', $siswa), ['umpan_balik' => 'Perbaiki']],
            'destroy' => ['delete', route('tugas.destroy', $assignment)],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return TestResponse<Response>
     */
    protected function hit(string $method, string $url, array $data = []): TestResponse
    {
        return $this->{$method}($url, $data);
    }

    public function test_guests_are_redirected_to_login(): void
    {
        foreach ($this->routes() as $route) {
            $this->hit(...$route)->assertRedirect(route('login'));
        }

        $this->patch(route('tugas.restore', $this->assignment))->assertRedirect(route('login'));
        $this->get(route('lampiran.unduh', $this->attachment))->assertRedirect(route('login'));
    }

    public function test_users_without_role_are_denied(): void
    {
        $this->actingAs($this->userWithRole(null));

        foreach ($this->routes() as $name => $route) {
            $this->assertContains($this->hit(...$route)->getStatusCode(), [403, 404], "Route {$name} seharusnya ditolak.");
        }

        $this->get(route('lampiran.unduh', $this->attachment))->assertNotFound();
    }

    public function test_siswa_member_can_view_submit_and_download_but_not_manage_or_grade(): void
    {
        $this->actingAs($this->siswa);

        $this->get(route('tugas.show', $this->assignment))->assertOk();
        $this->get(route('lampiran.unduh', $this->attachment))->assertOk();
        $this->post(route('tugas.jawaban.simpan', $this->assignment), ['kumpul' => false, 'jawaban_teks' => 'Draf'])
            ->assertRedirect()->assertSessionHasNoErrors();

        foreach ($this->routes() as $name => $route) {
            if (in_array($name, ['show', 'jawaban.simpan'], true)) {
                continue;
            }

            $this->hit(...$route)->assertForbidden();
        }

        $this->patch(route('tugas.restore', $this->assignment))->assertNotFound(); // belum terhapus
        $this->assertNotSoftDeleted($this->assignment);
    }

    public function test_teaching_guru_and_admin_can_use_every_manage_and_grade_route(): void
    {
        foreach ([$this->guru, $this->admin()] as $user) {
            $assignment = $this->assignment($this->section, ['cara_kumpul' => CaraKumpul::Keduanya]);
            $attachment = app(AttachmentService::class)->store($assignment, $this->pdf(), $this->guru);
            $this->submit($assignment, $this->siswa);
            $this->actingAs($user);

            foreach ($this->routes($assignment, $attachment) as $name => $route) {
                if ($name === 'jawaban.simpan') {
                    continue;
                }

                $response = $this->hit(...$route);
                $this->assertContains($response->getStatusCode(), [200, 302], "Route {$name} untuk {$user->email}: {$response->getStatusCode()}");
                $response->assertSessionHasNoErrors();
            }

            $this->assertSoftDeleted($assignment);
            $this->patch(route('tugas.restore', $assignment))->assertRedirect();
            $this->assertNotSoftDeleted($assignment);
        }
    }

    public function test_staff_cannot_submit_answers(): void
    {
        foreach ([$this->guru, $this->admin()] as $user) {
            $this->actingAs($user)
                ->post(route('tugas.jawaban.simpan', $this->assignment), ['kumpul' => true, 'jawaban_teks' => 'x'])
                ->assertForbidden();
        }
    }

    public function test_guru_of_another_course_gets_404_everywhere(): void
    {
        $other = $this->guru();
        $this->course($other);
        $this->actingAs($other);

        foreach ($this->routes() as $name => $route) {
            $this->assertSame(404, $this->hit(...$route)->getStatusCode(), "Route {$name}");
        }

        $this->get(route('lampiran.unduh', $this->attachment))->assertNotFound();
    }

    public function test_siswa_of_another_course_gets_404(): void
    {
        $other = $this->siswa();
        $this->course($this->guru(), [$other]);
        $this->actingAs($other);

        $this->get(route('tugas.show', $this->assignment))->assertNotFound();
        $this->post(route('tugas.jawaban.simpan', $this->assignment), ['kumpul' => true, 'jawaban_teks' => 'x'])->assertNotFound();
        $this->get(route('lampiran.unduh', $this->attachment))->assertNotFound();
    }

    public function test_unpublished_assignment_is_hidden_from_siswa(): void
    {
        $this->assignment->forceFill(['terbit' => false])->save();
        $this->actingAs($this->siswa);

        $this->get(route('tugas.show', $this->assignment))->assertNotFound();
        $this->post(route('tugas.jawaban.simpan', $this->assignment), ['kumpul' => true, 'jawaban_teks' => 'x'])->assertNotFound();
        $this->get(route('lampiran.unduh', $this->attachment))->assertNotFound();

        $this->actingAs($this->guru)->get(route('tugas.show', $this->assignment))->assertOk();
    }

    public function test_assignment_before_dibuka_pada_is_hidden_from_siswa(): void
    {
        $this->assignment->forceFill(['dibuka_pada' => now()->addHour()])->save();
        $this->actingAs($this->siswa);

        $this->get(route('tugas.show', $this->assignment))->assertNotFound();
        $this->post(route('tugas.jawaban.simpan', $this->assignment), ['kumpul' => true, 'jawaban_teks' => 'x'])->assertNotFound();
        $this->get(route('lampiran.unduh', $this->attachment))->assertNotFound();

        $this->actingAs($this->guru)->get(route('tugas.show', $this->assignment))->assertOk();

        $this->travel(2)->hours();
        $this->actingAs($this->siswa)->get(route('tugas.show', $this->assignment))->assertOk();
    }

    public function test_assignment_in_hidden_or_not_yet_open_section_is_hidden_from_siswa(): void
    {
        foreach ([['tampil' => false], ['tampil' => true, 'tampil_mulai' => now()->addDay()]] as $state) {
            $this->section->forceFill($state)->save();
            $this->actingAs($this->siswa);

            $this->get(route('tugas.show', $this->assignment))->assertNotFound();
            $this->get(route('lampiran.unduh', $this->attachment))->assertNotFound();

            $this->actingAs($this->guru)->get(route('tugas.show', $this->assignment))->assertOk();
        }
    }

    public function test_draft_course_hides_assignments_from_siswa(): void
    {
        $this->course->forceFill(['status' => CourseStatus::Draft])->save();

        $this->actingAs($this->siswa)->get(route('tugas.show', $this->assignment))->assertNotFound();
    }

    public function test_removed_member_loses_access_to_assignment_and_own_submission(): void
    {
        $submission = $this->submit($this->assignment, $this->siswa, 'Jawaban', [$this->pdf()]);
        $file = $submission->attachments()->firstOrFail();
        CourseMember::query()->where('course_id', $this->course->id)->where('user_id', $this->siswa->id)->firstOrFail()->delete();
        $this->actingAs($this->siswa);

        $this->get(route('tugas.show', $this->assignment))->assertNotFound();
        $this->post(route('tugas.jawaban.simpan', $this->assignment), ['kumpul' => true, 'jawaban_teks' => 'x'])->assertNotFound();
        $this->get(route('lampiran.unduh', $this->attachment))->assertNotFound();
        $this->get(route('lampiran.unduh', $file))->assertNotFound();

        // Guru tidak bisa membuka/menilai jawaban bekas anggota lewat URL.
        $this->actingAs($this->guru)->get(route('tugas.jawaban.show', ['assignment' => $this->assignment, 'siswa' => $this->siswa]))->assertNotFound();
        $this->actingAs($this->guru)->put(route('tugas.nilai', ['assignment' => $this->assignment, 'siswa' => $this->siswa]), ['nilai' => 50])->assertNotFound();
    }

    public function test_submission_files_are_only_for_owner_course_guru_and_admin(): void
    {
        $classmate = $this->siswa();
        CourseMember::factory()->for($this->course)->create(['user_id' => $classmate->id, 'peran' => 'siswa']);
        $submission = $this->submit($this->assignment, $this->siswa, 'Jawaban', [$this->pdf()]);
        $file = $submission->attachments()->firstOrFail();

        $this->actingAs($this->siswa)->get(route('lampiran.unduh', $file))->assertOk();
        $this->actingAs($this->guru)->get(route('lampiran.unduh', $file))->assertOk();
        $this->actingAs($this->admin())->get(route('lampiran.unduh', $file))->assertOk();

        // Teman sekelas boleh melihat tugas dan berkas instruksinya, tetapi tidak jawaban siswa lain.
        $this->actingAs($classmate)->get(route('lampiran.unduh', $this->attachment))->assertOk();
        $this->actingAs($classmate)->get(route('lampiran.unduh', $file))->assertNotFound();
        $this->actingAs($classmate)->get(route('tugas.jawaban.show', ['assignment' => $this->assignment, 'siswa' => $this->siswa]))->assertForbidden();
        $this->actingAs($classmate)->put(route('tugas.nilai', ['assignment' => $this->assignment, 'siswa' => $classmate]), ['nilai' => 100])->assertForbidden();

        // Guru course lain tidak.
        $other = $this->guru();
        $this->course($other);
        $this->actingAs($other)->get(route('lampiran.unduh', $file))->assertNotFound();
    }

    public function test_siswa_never_sees_other_siswa_data_on_show_page(): void
    {
        $classmate = $this->siswa();
        CourseMember::factory()->for($this->course)->create(['user_id' => $classmate->id, 'peran' => 'siswa']);
        $this->submit($this->assignment, $this->siswa, 'Rahasia siswa satu');

        $this->actingAs($classmate)->get(route('tugas.show', $this->assignment))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Tugas::Show')
                ->where('submission', null)
                ->where('counts', null))
            ->assertDontSee('Rahasia siswa satu');
    }

    public function test_guru_manages_and_grades_in_past_period_after_switching(): void
    {
        $siswa = $this->siswa();
        $past = $this->course($this->guru, [$siswa], $this->lama);
        $section = $this->section($past);
        $assignment = $this->assignment($section, ['tenggat' => now()->subMonths(6)]);

        // Periode default: course lama tidak terlihat.
        $this->actingAs($this->guru)->get(route('tugas.show', $assignment))->assertNotFound();

        $this->actingInPeriode($this->guru, $this->lama)->get(route('tugas.edit', $assignment))->assertOk();
        $this->actingInPeriode($this->guru, $this->lama)
            ->put(route('tugas.update', $assignment), ['judul' => 'Diperbarui', 'cara_kumpul' => 'teks', 'nilai_maks' => 100])
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->assertSame('Diperbarui', $assignment->fresh()?->judul);

        $this->actingInPeriode($this->guru, $this->lama)
            ->post(route('tugas.store', [$past, $section]), ['judul' => 'Baru', 'cara_kumpul' => 'luring', 'nilai_maks' => 100])
            ->assertSessionHasNoErrors();
        $this->actingInPeriode($this->guru, $this->lama)
            ->put(route('tugas.nilai', ['assignment' => $assignment, 'siswa' => $siswa]), ['nilai' => 77.5])
            ->assertSessionHasNoErrors();
        $this->actingInPeriode($this->guru, $this->lama)->get(route('tugas.rekap', $past))->assertOk();

        // Siswa selalu di periode default: tugas periode lama tidak terlihat.
        $this->actingInPeriode($siswa, $this->lama)->get(route('tugas.show', $assignment))->assertNotFound();
    }

    public function test_deleted_assignment_section_or_course_is_not_found(): void
    {
        $this->actingAs($this->guru);
        $this->assignment->delete();
        $this->get(route('tugas.show', $this->assignment))->assertNotFound();
        $this->get(route('lampiran.unduh', $this->attachment))->assertNotFound();

        $this->assignment->restore();
        $this->section->delete();
        $this->get(route('tugas.show', $this->assignment))->assertNotFound();
        $this->patch(route('tugas.restore', $this->assignment))->assertNotFound();
    }

    public function test_attachment_of_another_assignment_is_not_found_on_scoped_route(): void
    {
        $other = $this->assignment($this->section);
        $otherAttachment = app(AttachmentService::class)->store($other, $this->pdf(), $this->guru);

        $this->actingAs($this->guru)
            ->delete(route('tugas.lampiran.destroy', [$this->assignment, $otherAttachment]))
            ->assertNotFound();
        $this->assertNotSoftDeleted($otherAttachment);
    }

    public function test_section_of_another_course_is_not_found_on_create(): void
    {
        $otherSection = $this->section($this->course($this->guru));

        $this->actingAs($this->guru)->get(route('tugas.create', [$this->course, $otherSection]))->assertNotFound();
        $this->actingAs($this->guru)
            ->post(route('tugas.store', [$this->course, $otherSection]), ['judul' => 'x', 'cara_kumpul' => 'teks', 'nilai_maks' => 100])
            ->assertNotFound();
    }

    public function test_grading_a_user_who_is_not_a_siswa_member_is_not_found(): void
    {
        $outsider = $this->siswa();

        $this->actingAs($this->guru)
            ->put(route('tugas.nilai', ['assignment' => $this->assignment, 'siswa' => $outsider]), ['nilai' => 90])
            ->assertNotFound();
        $this->actingAs($this->guru)
            ->put(route('tugas.nilai', ['assignment' => $this->assignment, 'siswa' => $this->guru]), ['nilai' => 90])
            ->assertNotFound();
    }
}
