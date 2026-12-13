<?php

namespace App\Http\Modules\Materi\Tests\Feature;

use App\Http\Modules\Course\Enums\CourseStatus;
use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Models\CourseMember;
use App\Http\Modules\Course\Models\CourseSection;
use App\Http\Modules\Materi\Jobs\AnnounceMaterial;
use App\Http\Modules\Materi\Models\Material;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

/**
 * Notifikasi "materi baru" (docs/RENCANA-FITUR-2.md Tahap B).
 */
class MateriNotificationTest extends MateriTestCase
{
    protected User $guru;

    protected User $ani;

    protected Course $course;

    protected CourseSection $section;

    protected function setUp(): void
    {
        parent::setUp();

        $this->guru = $this->guru();
        $this->ani = $this->siswa();
        $this->course = $this->course($this->guru, [$this->ani], attributes: ['nama' => 'Kimia XI']);
        $this->section = $this->section($this->course);
    }

    protected function notifCount(User $user): int
    {
        return $user->notifications()->where('type', 'materi.baru')->count();
    }

    protected function runCommand(string $command): void
    {
        $this->assertSame(0, Artisan::call($command), "{$command} gagal");
    }

    protected function publish(Material $material, bool $aktif = true): void
    {
        $this->actingAs($this->guru)->patch(route('materi.terbit', $material), ['aktif' => $aktif])->assertSessionHasNoErrors();
    }

    public function test_publish_notifies_active_members_once(): void
    {
        $luar = $this->siswa();
        $nonaktif = $this->siswa(['deactivated_at' => now()]);
        CourseMember::factory()->create(['course_id' => $this->course->id, 'user_id' => $nonaktif->id]);
        $this->course(null, [$luar]);
        $material = $this->material($this->section, ['terbit' => false, 'judul' => 'Ikatan kimia'], $this->guru);

        $this->publish($material);
        $this->publish($material, false);
        $this->publish($material);
        $this->runCommand('materi:umumkan');

        $this->assertSame(1, $this->notifCount($this->ani));
        $this->assertSame(0, $this->notifCount($luar));
        $this->assertSame(0, $this->notifCount($nonaktif));
        $this->assertSame(0, $this->guru->notifications()->count());
        $data = $this->ani->notifications()->firstOrFail()->data;
        $this->assertSame('Materi baru', $data['judul']);
        $this->assertSame('Ikatan kimia — Kimia XI', $data['pesan']);
        $this->assertSame(route('materi.show', $material, false), $data['url']);
    }

    public function test_created_as_published_notifies_draft_does_not(): void
    {
        $url = route('materi.store', [$this->course, $this->section]);
        $this->actingAs($this->guru)->post($url, ['judul' => 'Draf', 'jenis' => 'teks', 'isi' => '<p>a</p>', 'terbit' => false])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->notifCount($this->ani));

        $this->actingAs($this->guru)->post($url, ['judul' => 'Terbit', 'jenis' => 'teks', 'isi' => '<p>a</p>', 'terbit' => true])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->notifCount($this->ani));
    }

    public function test_hidden_section_and_other_period_wait_for_visibility(): void
    {
        $hidden = $this->section($this->course, ['tampil' => false]);
        $future = $this->section($this->course, ['tampil_mulai' => now()->addHours(2)]);
        $old = $this->section($this->course($this->guru, [$this->ani], $this->lama));
        $draftCourse = $this->section($this->course($this->guru, [$this->ani], status: CourseStatus::Draft));
        $a = $this->material($hidden, ['terbit' => false], $this->guru);
        $b = $this->material($future, ['terbit' => false], $this->guru);
        $c = $this->material($old, ['terbit' => false], $this->guru);
        $d = $this->material($draftCourse, ['terbit' => false], $this->guru);

        $this->publish($a);
        $this->publish($b);
        $this->actingInPeriode($this->guru, $this->lama)->patch(route('materi.terbit', $c), ['aktif' => true])->assertSessionHasNoErrors();
        $this->publish($d);
        $this->runCommand('materi:umumkan');
        $this->assertSame(0, $this->notifCount($this->ani));

        $hidden->forceFill(['tampil' => true])->save();
        $this->travel(3)->hours();
        $this->runCommand('materi:umumkan');
        $this->runCommand('materi:umumkan');

        $this->assertSame(2, $this->notifCount($this->ani));
        $this->assertNull($c->fresh()?->diumumkan_pada);
        $this->assertNull($d->fresh()?->diumumkan_pada);
    }

    public function test_preference_and_queueing(): void
    {
        $this->ani->forceFill(['notification_preferences' => ['materi.baru' => false]])->save();
        $this->publish($this->material($this->section, ['terbit' => false], $this->guru));
        $this->assertSame(0, $this->notifCount($this->ani));

        Queue::fake();
        $material = $this->material($this->section, ['terbit' => false], $this->guru);
        $this->publish($material);
        Queue::assertPushed(AnnounceMaterial::class, fn (AnnounceMaterial $job) => $job->materialId === $material->id);
        $this->assertSame(0, DB::table('notifications')->count());
    }
}
