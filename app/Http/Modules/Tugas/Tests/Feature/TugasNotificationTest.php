<?php

namespace App\Http\Modules\Tugas\Tests\Feature;

use App\Http\Modules\Course\Enums\CourseStatus;
use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Models\CourseMember;
use App\Http\Modules\Course\Models\CourseSection;
use App\Http\Modules\Tugas\Enums\CaraKumpul;
use App\Http\Modules\Tugas\Enums\ReminderKind;
use App\Http\Modules\Tugas\Jobs\AnnounceAssignment;
use App\Http\Modules\Tugas\Jobs\SendDeadlineReminders;
use App\Http\Modules\Tugas\Models\Assignment;
use App\Http\Modules\Tugas\Notifications\JawabanMasukNotification;
use App\Http\Modules\Tugas\Notifications\NilaiKeluarNotification;
use App\Http\Modules\Tugas\Notifications\TugasDikembalikanNotification;
use App\Http\Modules\Tugas\Services\AssignmentNotificationService;
use App\Models\User;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

/**
 * Notifikasi modul Tugas (docs/RENCANA-FITUR-2.md Tahap B): tugas baru, nilai keluar, dikembalikan,
 * ringkasan jawaban masuk untuk guru, dan pengingat tenggat 24 jam / 3 jam.
 */
class TugasNotificationTest extends TugasTestCase
{
    protected User $guru;

    protected User $ani;

    protected User $budi;

    protected Course $course;

    protected CourseSection $section;

    protected function setUp(): void
    {
        parent::setUp();

        $this->guru = $this->guru();
        $this->ani = $this->siswa(['name' => 'Ani']);
        $this->budi = $this->siswa(['name' => 'Budi']);
        $this->course = $this->course($this->guru, [$this->ani, $this->budi], attributes: ['nama' => 'Biologi X']);
        $this->section = $this->section($this->course);
    }

    protected function notifCount(User $user, string $type): int
    {
        return $user->notifications()->where('type', $type)->count();
    }

    protected function runCommand(string $command): void
    {
        $this->assertSame(0, Artisan::call($command), "{$command} gagal");
    }

    protected function publish(Assignment $assignment, bool $aktif = true): void
    {
        $this->actingAs($this->guru)->patch(route('tugas.terbit', $assignment), ['aktif' => $aktif])->assertRedirect();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function draft(?CourseSection $section = null, array $attributes = []): Assignment
    {
        return $this->assignment($section ?? $this->section, ['terbit' => false, ...$attributes], $this->guru);
    }

    // ---- Tugas baru -------------------------------------------------------------------------

    public function test_publishing_notifies_only_active_siswa_members_once(): void
    {
        $luar = $this->siswa();
        $nonaktif = $this->siswa(['deactivated_at' => now()]);
        $terhapus = $this->siswa();
        $keluar = $this->siswa();
        $guru2 = $this->guru();
        $course = $this->course($this->guru, [$this->ani, $nonaktif, $terhapus, $keluar]);
        CourseMember::factory()->create(['course_id' => $course->id, 'user_id' => $guru2->id, 'peran' => 'guru']);
        $this->course(null, [$luar]);
        $terhapus->delete();
        CourseMember::query()->where('course_id', $course->id)->where('user_id', $keluar->id)->firstOrFail()->delete();
        $assignment = $this->draft($this->section($course), ['judul' => 'Esai sel']);

        $this->publish($assignment);

        $this->assertSame(1, $this->notifCount($this->ani, 'tugas.baru'));
        foreach ([$luar, $nonaktif, $terhapus, $keluar, $guru2, $this->guru] as $other) {
            $this->assertSame(0, $other->notifications()->count());
        }
        $data = $this->ani->notifications()->firstOrFail()->data;
        $this->assertSame('Tugas baru', $data['judul']);
        $this->assertStringContainsString('Esai sel', $data['pesan']);
        $this->assertSame(route('tugas.show', $assignment, false), $data['url']);
        $this->assertNotNull($assignment->fresh()?->diumumkan_pada);

        // Terbit ulang tidak mengumumkan lagi.
        $this->publish($assignment, false);
        $this->publish($assignment);
        $this->runCommand('tugas:umumkan');
        $this->assertSame(1, $this->notifCount($this->ani, 'tugas.baru'));
    }

    public function test_created_as_published_notifies_but_draft_does_not(): void
    {
        $data = ['judul' => 'Tugas A', 'cara_kumpul' => 'teks', 'tenggat' => now()->addDays(3)->toIso8601String(), 'nilai_maks' => 100];

        $this->actingAs($this->guru)->post(route('tugas.store', [$this->course, $this->section]), [...$data, 'terbit' => false])->assertRedirect();
        $this->assertSame(0, $this->notifCount($this->ani, 'tugas.baru'));

        $this->actingAs($this->guru)->post(route('tugas.store', [$this->course, $this->section]), [...$data, 'judul' => 'Tugas B', 'terbit' => true])->assertRedirect();
        $this->assertSame(1, $this->notifCount($this->ani, 'tugas.baru'));
        $this->assertSame(1, $this->notifCount($this->budi, 'tugas.baru'));

        // Menerbitkan draf lewat form ubah juga mengumumkan.
        $draft = Assignment::query()->where('judul', 'Tugas A')->firstOrFail();
        $this->actingAs($this->guru)->put(route('tugas.update', $draft), [...$data, 'terbit' => true])->assertRedirect();
        $this->assertSame(2, $this->notifCount($this->ani, 'tugas.baru'));
    }

    public function test_fan_out_is_queued_not_inline(): void
    {
        Queue::fake();
        $assignment = $this->draft();

        $this->publish($assignment);

        Queue::assertPushed(AnnounceAssignment::class, fn (AnnounceAssignment $job) => $job->assignmentId === $assignment->id);
        $this->assertSame(0, DB::table('notifications')->count());
    }

    public function test_hidden_or_not_yet_open_items_are_announced_by_the_hourly_sweep_once_visible(): void
    {
        $hidden = $this->section($this->course, ['tampil' => false]);
        $later = $this->section($this->course, ['tampil_mulai' => now()->addDay()]);
        $a = $this->draft($hidden);
        $b = $this->draft($later);
        $c = $this->draft(null, ['dibuka_pada' => now()->addHours(5)]);

        foreach ([$a, $b, $c] as $assignment) {
            $this->publish($assignment);
        }
        $this->runCommand('tugas:umumkan');
        $this->assertSame(0, $this->notifCount($this->ani, 'tugas.baru'));

        $hidden->forceFill(['tampil' => true])->save();
        $this->runCommand('tugas:umumkan');
        $this->assertSame(1, $this->notifCount($this->ani, 'tugas.baru'));

        $this->travel(6)->hours();
        $this->runCommand('tugas:umumkan');
        $this->assertSame(2, $this->notifCount($this->ani, 'tugas.baru'));

        $this->travel(1)->days();
        $this->runCommand('tugas:umumkan');
        $this->runCommand('tugas:umumkan');
        $this->assertSame(3, $this->notifCount($this->ani, 'tugas.baru'));
        $this->assertSame(3, $this->notifCount($this->budi, 'tugas.baru'));
    }

    public function test_draft_course_and_non_default_period_are_not_announced(): void
    {
        $draftCourse = $this->course($this->guru, [$this->ani], status: CourseStatus::Draft);
        $oldCourse = $this->course($this->guru, [$this->ani], $this->lama);
        $a = $this->draft($this->section($draftCourse));
        $b = $this->draft($this->section($oldCourse));

        $this->publish($a);
        $this->actingInPeriode($this->guru, $this->lama)->patch(route('tugas.terbit', $b), ['aktif' => true])->assertRedirect();
        $this->runCommand('tugas:umumkan');
        $this->assertSame(0, $this->notifCount($this->ani, 'tugas.baru'));

        // Course draft diterbitkan: pemindai mengumumkan tugas terbitnya; periode lama tetap tidak.
        $draftCourse->forceFill(['status' => CourseStatus::Terbit])->save();
        $this->runCommand('tugas:umumkan');
        $this->assertSame(1, $this->notifCount($this->ani, 'tugas.baru'));
        $this->assertNull($b->fresh()?->diumumkan_pada);
    }

    public function test_disabled_preference_skips_only_that_user(): void
    {
        $this->ani->forceFill(['notification_preferences' => ['tugas.baru' => false]])->save();

        $this->publish($this->draft());

        $this->assertSame(0, $this->notifCount($this->ani, 'tugas.baru'));
        $this->assertSame(1, $this->notifCount($this->budi, 'tugas.baru'));
    }

    // ---- Nilai keluar / dikembalikan ---------------------------------------------------------

    public function test_grade_and_return_notify_the_siswa_only(): void
    {
        $assignment = $this->assignment($this->section, [], $this->guru);
        $this->submit($assignment, $this->ani);

        $this->actingAs($this->guru)->put(route('tugas.nilai', ['assignment' => $assignment, 'siswa' => $this->ani]), ['nilai' => 80])->assertRedirect();
        $this->assertSame(1, $this->notifCount($this->ani, 'tugas.nilai'));
        $this->assertSame(0, $this->notifCount($this->budi, 'tugas.nilai'));
        $this->assertStringNotContainsString('80', $this->ani->notifications()->where('type', 'tugas.nilai')->firstOrFail()->data['pesan']);

        $this->actingAs($this->guru)->patch(route('tugas.kembalikan', ['assignment' => $assignment, 'siswa' => $this->ani]), ['umpan_balik' => 'Revisi bagian 2'])->assertRedirect();
        $this->assertSame(1, $this->notifCount($this->ani, 'tugas.dikembalikan'));
        $this->assertSame(0, $this->notifCount($this->budi, 'tugas.dikembalikan'));

        // Gagal validasi: tidak ada notifikasi.
        $this->actingAs($this->guru)->patch(route('tugas.kembalikan', ['assignment' => $assignment, 'siswa' => $this->budi]), ['umpan_balik' => 'x'])->assertSessionHasErrors();
        $this->assertSame(0, $this->budi->notifications()->count());
    }

    public function test_grade_on_hidden_assignment_or_with_disabled_preference_sends_nothing(): void
    {
        $hidden = $this->assignment($this->section($this->course, ['tampil' => false]), [], $this->guru);
        $draft = $this->draft();
        $this->budi->forceFill(['notification_preferences' => ['tugas.nilai' => false]])->save();
        $visible = $this->assignment($this->section, ['cara_kumpul' => CaraKumpul::Luring], $this->guru);

        foreach ([$hidden, $draft] as $assignment) {
            $this->actingAs($this->guru)->put(route('tugas.nilai', ['assignment' => $assignment, 'siswa' => $this->ani]), ['nilai' => 70])->assertRedirect();
        }
        $this->actingAs($this->guru)->put(route('tugas.nilai', ['assignment' => $visible, 'siswa' => $this->budi]), ['nilai' => 70])->assertRedirect();

        $this->assertSame(0, $this->ani->notifications()->count());
        $this->assertSame(0, $this->budi->notifications()->count());
    }

    public function test_siswa_notifications_are_queued(): void
    {
        Notification::fake();
        $assignment = $this->assignment($this->section, [], $this->guru);

        $this->actingAs($this->guru)->put(route('tugas.nilai', ['assignment' => $assignment, 'siswa' => $this->ani]), ['nilai' => 80]);
        $this->actingAs($this->guru)->put(route('tugas.nilai', ['assignment' => $assignment, 'siswa' => $this->budi]), ['nilai' => 80]);
        $this->actingAs($this->guru)->patch(route('tugas.kembalikan', ['assignment' => $assignment, 'siswa' => $this->budi]), ['umpan_balik' => 'Lagi']);

        Notification::assertSentTo($this->ani, NilaiKeluarNotification::class);
        Notification::assertSentTo($this->budi, TugasDikembalikanNotification::class);
        $this->assertInstanceOf(ShouldQueue::class, new NilaiKeluarNotification('x', 'y', 'z'));
    }

    // ---- Ringkasan jawaban masuk (guru) -------------------------------------------------------

    public function test_submissions_merge_into_one_unread_digest_per_assignment_per_guru(): void
    {
        $guru2 = $this->guru();
        CourseMember::factory()->create(['course_id' => $this->course->id, 'user_id' => $guru2->id, 'peran' => 'guru']);
        $citra = $this->siswa(['name' => 'Citra']);
        CourseMember::factory()->create(['course_id' => $this->course->id, 'user_id' => $citra->id, 'peran' => 'siswa']);
        $a = $this->assignment($this->section, ['judul' => 'Esai'], $this->guru);
        $b = $this->assignment($this->section, ['judul' => 'Kuis'], $this->guru);

        $this->submit($a, $this->ani, final: false); // draf: tidak dihitung
        $this->assertSame(0, $this->guru->notifications()->count());

        $this->submit($a, $this->ani);
        $this->travel(5)->minutes();
        $this->submit($a, $this->budi);
        $this->travel(5)->minutes();
        $this->submit($a, $citra);
        $this->submit($b, $this->ani);

        foreach ([$this->guru, $guru2] as $guru) {
            $digests = $guru->unreadNotifications()->where('type', 'tugas.jawaban_masuk')->get();
            $this->assertCount(2, $digests);
            $forA = $digests->first(fn ($n) => $n->data['assignment_id'] === $a->id);
            $this->assertSame(3, $forA->data['jumlah']);
            $this->assertStringContainsString('Citra', $forA->data['pesan']);
            $this->assertSame(now()->toIso8601String(), $forA->data['terakhir_pada']);
            $this->assertSame(route('tugas.tracking', $a, false), $forA->data['url']);
        }
        $this->assertSame(0, $this->ani->notifications()->where('type', 'tugas.jawaban_masuk')->count());

        // Setelah dibaca, jawaban berikutnya membuat ringkasan baru.
        $this->guru->unreadNotifications()->update(['read_at' => now()]);
        $this->submit($a, $this->budi);
        $this->assertSame(1, $this->guru->unreadNotifications()->count());
        $this->assertSame(1, $this->guru->unreadNotifications()->firstOrFail()->data['jumlah']);
        $this->assertSame(4, $guru2->unreadNotifications()->where('data->kunci', $a->id)->firstOrFail()->data['jumlah']);
    }

    public function test_digest_is_queued_and_respects_preferences(): void
    {
        $this->guru->forceFill(['notification_preferences' => ['tugas.jawaban_masuk' => false]])->save();
        $a = $this->assignment($this->section, [], $this->guru);

        $this->submit($a, $this->ani);
        $this->assertSame(0, $this->guru->notifications()->count());

        Notification::fake();
        $guru2 = $this->guru();
        CourseMember::factory()->create(['course_id' => $this->course->id, 'user_id' => $guru2->id, 'peran' => 'guru']);
        $this->submit($a, $this->budi);
        Notification::assertSentTo($guru2, JawabanMasukNotification::class);
        Notification::assertNotSentTo($this->ani, JawabanMasukNotification::class);
    }

    // ---- Pengingat tenggat ------------------------------------------------------------------

    public function test_reminders_are_sent_at_24h_and_3h_exactly_once_and_never_after_tenggat(): void
    {
        // Sekarang 2026-12-10 10:00; tenggat 2026-12-11 10:30 (24,5 jam lagi).
        $assignment = $this->assignment($this->section, ['tenggat' => now()->addHours(24)->addMinutes(30)], $this->guru);
        $this->submit($assignment, $this->budi);

        $run = fn () => $this->runCommand('tugas:pengingat-tenggat');

        $run();
        $this->assertSame(0, $this->notifCount($this->ani, 'tugas.pengingat'));

        $this->travelTo('2026-12-10 11:00:00');
        $run();
        $run();
        $this->assertSame(1, $this->notifCount($this->ani, 'tugas.pengingat'));
        $this->assertSame(0, $this->notifCount($this->budi, 'tugas.pengingat'));
        $data = $this->ani->notifications()->firstOrFail()->data;
        $this->assertSame('24j', $data['pengingat']);
        $this->assertStringContainsString('17.30 WIB', $data['pesan']); // 10:30 UTC = 17.30 WIB

        $this->travelTo('2026-12-11 07:00:00'); // 3,5 jam lagi
        $run();
        $this->assertSame(1, $this->notifCount($this->ani, 'tugas.pengingat'));

        $this->travelTo('2026-12-11 08:00:00'); // 2,5 jam lagi
        $run();
        $run();
        $this->assertSame(2, $this->notifCount($this->ani, 'tugas.pengingat'));
        $this->assertSame(['24j', '3j'], DB::table('assignment_reminders')->where('siswa_id', $this->ani->id)->orderBy('dikirim_pada')->pluck('jenis')->all());

        $this->travelTo('2026-12-11 10:30:01');
        $run();
        $this->assertSame(2, $this->notifCount($this->ani, 'tugas.pengingat'));
        $this->assertSame(0, $this->notifCount($this->budi, 'tugas.pengingat'));
    }

    public function test_missed_24h_window_sends_only_3h_and_returned_siswa_are_reminded(): void
    {
        $assignment = $this->assignment($this->section, ['tenggat' => now()->addDays(3)], $this->guru);
        $this->submit($assignment, $this->budi);
        $this->actingAs($this->guru)->patch(route('tugas.kembalikan', ['assignment' => $assignment, 'siswa' => $this->budi]), ['umpan_balik' => 'Revisi'])->assertRedirect();

        // Server mati sampai 2 jam sebelum tenggat.
        $this->travelTo($assignment->tenggat?->subHours(2));
        $this->runCommand('tugas:pengingat-tenggat');

        foreach ([$this->ani, $this->budi] as $siswa) {
            $this->assertSame(1, $this->notifCount($siswa, 'tugas.pengingat'));
            $this->assertSame('3j', $siswa->notifications()->where('type', 'tugas.pengingat')->firstOrFail()->data['pengingat']);
        }
    }

    public function test_reminders_skip_invisible_offline_graded_and_opted_out(): void
    {
        $tenggat = now()->addHours(10);
        $hidden = $this->assignment($this->section($this->course, ['tampil' => false]), ['tenggat' => $tenggat], $this->guru);
        $draft = $this->draft(null, ['tenggat' => $tenggat]);
        $luring = $this->assignment($this->section, ['cara_kumpul' => CaraKumpul::Luring, 'tenggat' => $tenggat], $this->guru);
        $notOpen = $this->assignment($this->section, ['dibuka_pada' => now()->addHours(12), 'tenggat' => now()->addHours(20)], $this->guru);
        $old = $this->assignment($this->section($this->course($this->guru, [$this->ani], $this->lama)), ['tenggat' => $tenggat], $this->guru);
        $graded = $this->assignment($this->section, ['tenggat' => $tenggat], $this->guru);
        $this->actingAs($this->guru)->put(route('tugas.nilai', ['assignment' => $graded, 'siswa' => $this->ani]), ['nilai' => 90]);
        $this->budi->forceFill(['notification_preferences' => ['tugas.pengingat' => false]])->save();

        $this->runCommand('tugas:pengingat-tenggat');

        $this->assertSame(0, $this->notifCount($this->ani, 'tugas.pengingat'));
        $this->assertSame(0, $this->notifCount($this->budi, 'tugas.pengingat'));
        $this->assertSame(0, DB::table('assignment_reminders')->count());
        unset($hidden, $draft, $luring, $notOpen, $old);
    }

    public function test_reminder_job_is_idempotent_when_runs_overlap(): void
    {
        $assignment = $this->assignment($this->section, ['tenggat' => now()->addHours(2)], $this->guru);

        Queue::fake();
        $this->runCommand('tugas:pengingat-tenggat');
        Queue::assertPushed(SendDeadlineReminders::class, 1);
        $this->assertSame(0, DB::table('notifications')->count());

        $job = new SendDeadlineReminders($assignment->id, ReminderKind::H3);
        $job->handle(app(AssignmentNotificationService::class));
        $job->handle(app(AssignmentNotificationService::class));

        $this->assertSame(1, $this->notifCount($this->ani, 'tugas.pengingat'));
        $this->assertSame(1, $this->notifCount($this->budi, 'tugas.pengingat'));

        // Jenis yang tidak jatuh tempo lagi tidak dikirim (24j saat tinggal 2 jam).
        (new SendDeadlineReminders($assignment->id, ReminderKind::H24))
            ->handle(app(AssignmentNotificationService::class));
        $this->assertSame(1, $this->notifCount($this->ani, 'tugas.pengingat'));
    }

    public function test_commands_are_scheduled_hourly_without_overlapping(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->mapWithKeys(fn (Event $e) => [(string) preg_replace('/^.*artisan[\'"]?\s+/', '', (string) $e->command) => $e]);

        foreach (['tugas:umumkan', 'tugas:pengingat-tenggat', 'materi:umumkan'] as $command) {
            $this->assertTrue($events->has($command), "{$command} tidak terjadwal");
            $this->assertSame('0 * * * *', $events[$command]->expression);
            $this->assertTrue($events[$command]->withoutOverlapping);
        }
    }

    // ---- Tautan memeriksa ulang otorisasi -------------------------------------------------------

    public function test_notification_link_rechecks_authorisation_on_target(): void
    {
        $assignment = $this->draft();
        $this->publish($assignment);
        $notification = $this->ani->notifications()->firstOrFail();

        CourseMember::query()->where('course_id', $this->course->id)->where('user_id', $this->ani->id)->firstOrFail()->delete();

        $this->actingAs($this->ani)->get(route('notifikasi.buka', $notification->id))
            ->assertRedirect(route('tugas.show', $assignment, false));
        $this->actingAs($this->ani)->get(route('tugas.show', $assignment))->assertNotFound();
    }
}
