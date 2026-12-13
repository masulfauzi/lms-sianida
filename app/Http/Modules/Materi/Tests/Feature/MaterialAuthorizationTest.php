<?php

namespace App\Http\Modules\Materi\Tests\Feature;

use App\Http\Modules\Course\Enums\CourseStatus;
use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Models\CourseMember;
use App\Http\Modules\Course\Models\CourseSection;
use App\Http\Modules\Materi\Models\Material;
use App\Models\Attachment;
use App\Models\User;
use App\Services\AttachmentService;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Otorisasi setiap route materi (dan unduh lampiran) untuk setiap peran.
 */
class MaterialAuthorizationTest extends MateriTestCase
{
    protected User $guru;

    protected User $siswa;

    protected Course $course;

    protected CourseSection $section;

    protected Material $material;

    protected Attachment $attachment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->guru = $this->guru();
        $this->siswa = $this->siswa();
        $this->course = $this->course($this->guru, [$this->siswa]);
        $this->section = $this->section($this->course);
        [$this->material, $this->attachment] = $this->fileMaterial($this->section, $this->guru);
    }

    /**
     * Semua route materi: [method, url, data].
     *
     * @return array<string, array{0: string, 1: string, 2?: array<string, mixed>}>
     */
    protected function routes(?Material $material = null, ?Attachment $attachment = null): array
    {
        $material ??= $this->material;
        $attachment ??= $this->attachment;
        $section = $material->section ?? $this->section;
        $course = $section->course ?? $this->course;

        return [
            'create' => ['get', route('materi.create', [$course, $section])],
            'store' => ['post', route('materi.store', [$course, $section]), ['judul' => 'Baru', 'jenis' => 'tautan', 'url' => 'https://example.com']],
            'show' => ['get', route('materi.show', $material)],
            'edit' => ['get', route('materi.edit', $material)],
            'update' => ['put', route('materi.update', $material), ['judul' => 'Ubah']],
            'terbit' => ['patch', route('materi.terbit', $material), ['aktif' => false]],
            'pindah' => ['patch', route('materi.pindah', $material), ['arah' => 'turun']],
            'tracking' => ['get', route('materi.tracking', $material)],
            'lampiran.store' => ['post', route('materi.lampiran.store', $material), ['berkas' => [$this->pdf()]]],
            'lampiran.destroy' => ['delete', route('materi.lampiran.destroy', [$material, $attachment])],
            'terhapus' => ['get', route('materi.terhapus', $course)],
            'progress' => ['get', route('materi.progress', $course)],
            'destroy' => ['delete', route('materi.destroy', $material)],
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
        foreach ($this->routes() as $name => $route) {
            $this->hit(...$route)->assertRedirect(route('login'));
        }

        $this->get(route('lampiran.unduh', $this->attachment))->assertRedirect(route('login'));
        $this->patch(route('materi.selesai', $this->material), ['aktif' => true])->assertRedirect(route('login'));
    }

    public function test_users_without_role_get_403_or_404(): void
    {
        $this->actingAs($this->userWithRole(null));

        foreach ($this->routes() as $name => $route) {
            $status = $this->hit(...$route)->status();
            $this->assertContains($status, [403, 404], "Route {$name} seharusnya ditolak.");
        }

        $this->get(route('lampiran.unduh', $this->attachment))->assertNotFound();
    }

    public function test_siswa_member_can_view_and_download_but_not_manage(): void
    {
        $this->actingAs($this->siswa);

        $this->get(route('materi.show', $this->material))->assertOk();
        $this->get(route('lampiran.unduh', $this->attachment))->assertOk();

        foreach ($this->routes() as $name => $route) {
            if (in_array($name, ['show'], true)) {
                continue;
            }

            $this->hit(...$route)->assertForbidden();
        }

        $this->assertNotSoftDeleted($this->material);
    }

    public function test_guru_of_another_course_gets_404_everywhere(): void
    {
        $other = $this->guru();
        $this->course($other);
        $this->actingAs($other);

        foreach ($this->routes() as $name => $route) {
            $this->hit(...$route)->assertNotFound();
        }

        $this->get(route('lampiran.unduh', $this->attachment))->assertNotFound();
        $this->patch(route('materi.selesai', $this->material), ['aktif' => true])->assertNotFound();
    }

    public function test_siswa_of_another_course_gets_404(): void
    {
        $other = $this->siswa();
        $this->course($this->guru(), [$other]);
        $this->actingAs($other);

        $this->get(route('materi.show', $this->material))->assertNotFound();
        $this->get(route('lampiran.unduh', $this->attachment))->assertNotFound();
        $this->patch(route('materi.selesai', $this->material), ['aktif' => true])->assertNotFound();
    }

    public function test_teaching_guru_and_admin_can_use_every_manage_route(): void
    {
        foreach ([$this->guru, $this->admin()] as $user) {
            [$material, $attachment] = $this->fileMaterial($this->section, $this->guru);
            app(AttachmentService::class)->store($material, $this->pdf('kedua.pdf'), $this->guru);
            $this->actingAs($user);

            foreach ($this->routes($material, $attachment) as $name => $route) {
                $response = $this->hit(...$route);
                $this->assertContains($response->status(), [200, 302], "Route {$name} untuk {$user->email}: {$response->status()}");
                $response->assertSessionHasNoErrors();
            }

            $this->assertSoftDeleted($material);
            $this->patch(route('materi.restore', $material))->assertRedirect();
            $this->assertNotSoftDeleted($material);
            $this->get(route('lampiran.unduh', $this->attachment))->assertOk();
        }
    }

    public function test_only_siswa_members_can_mark_complete(): void
    {
        $this->actingAs($this->guru)->patch(route('materi.selesai', $this->material), ['aktif' => true])->assertForbidden();
        $this->actingAs($this->admin())->patch(route('materi.selesai', $this->material), ['aktif' => true])->assertForbidden();
        $this->actingAs($this->siswa)->patch(route('materi.selesai', $this->material), ['aktif' => true])->assertRedirect();
    }

    public function test_unpublished_material_is_hidden_from_siswa(): void
    {
        $this->material->forceFill(['terbit' => false])->save();
        $this->actingAs($this->siswa);

        $this->get(route('materi.show', $this->material))->assertNotFound();
        $this->get(route('lampiran.unduh', $this->attachment))->assertNotFound();
        $this->patch(route('materi.selesai', $this->material), ['aktif' => true])->assertNotFound();

        $this->actingAs($this->guru)->get(route('materi.show', $this->material))->assertOk();
    }

    public function test_material_in_hidden_or_not_yet_open_section_is_hidden_from_siswa(): void
    {
        foreach ([['tampil' => false], ['tampil' => true, 'tampil_mulai' => now()->addDay()]] as $state) {
            $this->section->forceFill($state)->save();
            $this->actingAs($this->siswa);

            $this->get(route('materi.show', $this->material))->assertNotFound();
            $this->get(route('lampiran.unduh', $this->attachment))->assertNotFound();

            $this->actingAs($this->guru)->get(route('materi.show', $this->material))->assertOk();
        }
    }

    public function test_removed_member_loses_access(): void
    {
        CourseMember::query()->where('course_id', $this->course->id)->where('user_id', $this->siswa->id)->firstOrFail()->delete();
        $this->actingAs($this->siswa);

        $this->get(route('materi.show', $this->material))->assertNotFound();
        $this->get(route('lampiran.unduh', $this->attachment))->assertNotFound();
    }

    public function test_draft_course_hides_materials_from_siswa(): void
    {
        $this->course->forceFill(['status' => CourseStatus::Draft])->save();

        $this->actingAs($this->siswa)->get(route('materi.show', $this->material))->assertNotFound();
        $this->actingAs($this->siswa)->get(route('lampiran.unduh', $this->attachment))->assertNotFound();
    }

    public function test_guru_manages_materials_in_past_period_after_switching(): void
    {
        $siswa = $this->siswa();
        $past = $this->course($this->guru, [$siswa], $this->lama);
        $section = $this->section($past);
        $material = $this->material($section, [], $this->guru);

        // Periode default: course lama tidak terlihat.
        $this->actingAs($this->guru)->get(route('materi.show', $material))->assertNotFound();

        $this->actingInPeriode($this->guru, $this->lama)->get(route('materi.edit', $material))->assertOk();
        $this->actingInPeriode($this->guru, $this->lama)
            ->put(route('materi.update', $material), ['judul' => 'Diperbarui', 'isi' => '<p>Isi</p>'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->assertSame('Diperbarui', $material->fresh()?->judul);

        $this->actingInPeriode($this->guru, $this->lama)
            ->post(route('materi.store', [$past, $section]), ['judul' => 'Baru', 'jenis' => 'tautan', 'url' => 'https://example.com'])
            ->assertSessionHasNoErrors();

        // Siswa selalu di periode default: materi periode lama tidak terlihat.
        $this->actingInPeriode($siswa, $this->lama)->get(route('materi.show', $material))->assertNotFound();
    }

    public function test_deleted_material_section_or_course_is_not_found(): void
    {
        $this->actingAs($this->guru);
        $this->material->delete();
        $this->get(route('materi.show', $this->material))->assertNotFound();
        $this->get(route('lampiran.unduh', $this->attachment))->assertNotFound();

        $this->material->restore();
        $this->section->delete();
        $this->get(route('materi.show', $this->material))->assertNotFound();
        $this->patch(route('materi.restore', $this->material))->assertNotFound();
    }

    public function test_attachment_of_another_material_is_not_found_on_scoped_route(): void
    {
        [, $otherAttachment] = $this->fileMaterial($this->section, $this->guru);

        $this->actingAs($this->guru)
            ->delete(route('materi.lampiran.destroy', [$this->material, $otherAttachment]))
            ->assertNotFound();
    }

    public function test_section_of_another_course_is_not_found_on_create(): void
    {
        $otherSection = $this->section($this->course($this->guru));

        $this->actingAs($this->guru)->get(route('materi.create', [$this->course, $otherSection]))->assertNotFound();
        $this->actingAs($this->guru)
            ->post(route('materi.store', [$this->course, $otherSection]), ['judul' => 'x', 'jenis' => 'tautan', 'url' => 'https://example.com'])
            ->assertNotFound();
    }
}
