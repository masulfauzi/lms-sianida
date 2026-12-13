<?php

namespace App\Http\Modules\Tugas\Services;

use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Services\CourseService;
use App\Http\Modules\Tugas\Enums\CaraKumpul;
use App\Http\Modules\Tugas\Enums\ReminderKind;
use App\Http\Modules\Tugas\Enums\SubmissionStatus;
use App\Http\Modules\Tugas\Jobs\AnnounceAssignment;
use App\Http\Modules\Tugas\Jobs\SendDeadlineReminders;
use App\Http\Modules\Tugas\Models\Assignment;
use App\Http\Modules\Tugas\Models\Submission;
use App\Http\Modules\Tugas\Notifications\JawabanMasukNotification;
use App\Http\Modules\Tugas\Notifications\NilaiKeluarNotification;
use App\Http\Modules\Tugas\Notifications\PengingatTenggatNotification;
use App\Http\Modules\Tugas\Notifications\TugasBaruNotification;
use App\Http\Modules\Tugas\Notifications\TugasDikembalikanNotification;
use App\Models\User;
use App\Notifications\AppNotification;
use App\Services\NotificationService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Notifikasi modul Tugas (docs/RENCANA-FITUR-2.md Tahap B). Semua aturan "terlihat siswa" di sini
 * dihitung tanpa sesi (antrean/scheduler): tugas terbit dan sudah dibuka, section tampil dan sudah
 * dibuka, course terbit di tahun ajaran default (CourseService::isOpenToSiswa/openSectionsQuery).
 *
 * - Tugas baru: diumumkan sekali (assignments.diumumkan_pada diisi atomik) saat pertama kali terlihat
 *   siswa. Terbit/buat-terbit mengantrekan AnnounceAssignment; bila saat itu belum terlihat (section
 *   tersembunyi, tampil_mulai/dibuka_pada di masa depan, course draft/bukan periode default), pemindai
 *   tiap jam (tugas:umumkan) mengumumkannya setelah terlihat. Penerima: siswa anggota aktif saat itu,
 *   dikirim per 200 di dalam job.
 * - Nilai keluar / dikembalikan: ke siswa itu saja, hanya bila tugasnya terlihat olehnya.
 * - Jawaban masuk: ringkasan per tugas per guru (JawabanMasukNotification + DigestDatabaseChannel).
 * - Pengingat tenggat: tiap jam (tugas:pengingat-tenggat), 24 jam dan 3 jam sebelum tenggat, untuk
 *   tugas daring bertenggat yang terlihat, ke siswa yang belum mengumpulkan (tanpa jawaban, draf, atau
 *   dikembalikan). Sekali per (tugas, siswa, jenis) dijamin index unik assignment_reminders.
 */
class AssignmentNotificationService
{
    public const int CHUNK = 200;

    public function __construct(
        protected CourseService $courses,
        protected NotificationService $notifications,
    ) {}

    /**
     * Setelah tugas dibuat/diubah/diterbitkan: antrekan pengumuman bila belum pernah diumumkan.
     */
    public function queueAnnouncement(Assignment $assignment): void
    {
        if ($assignment->terbit && $assignment->diumumkan_pada === null) {
            AnnounceAssignment::dispatch($assignment->id)->afterCommit();
        }
    }

    /**
     * Umumkan tugas ke siswa anggota bila sekarang terlihat dan belum pernah diumumkan.
     *
     * @return int jumlah penerima yang diproses (0 bila tidak diumumkan)
     */
    public function announce(string $assignmentId): int
    {
        return DB::transaction(function () use ($assignmentId) {
            $assignment = Assignment::query()->with('section.course')->find($assignmentId);
            $course = $assignment ? $this->openCourse($assignment) : null;

            if (! $assignment || ! $course) {
                return 0;
            }

            // Klaim atomik: hanya satu job/pemindai yang mengumumkan; terbit ulang tidak mengumumkan lagi.
            $claimed = Assignment::query()
                ->whereKey($assignment->id)
                ->whereNull('diumumkan_pada')
                ->update(['diumumkan_pada' => Date::now()]);

            if ($claimed !== 1) {
                return 0;
            }

            $notification = new TugasBaruNotification($assignment->id, $assignment->judul, $course->nama);

            return $this->sendInChunks($this->courses->activeSiswaQuery($course), $notification);
        });
    }

    /**
     * Tugas terbit yang belum diumumkan dan kini terlihat siswa (dipanggil pemindai tiap jam).
     *
     * @return int jumlah job yang diantrekan
     */
    public function queuePendingAnnouncements(): int
    {
        $ids = $this->visibleQuery(Date::now())->whereNull('diumumkan_pada')->pluck('id');

        $ids->each(fn (string $id) => AnnounceAssignment::dispatch($id));

        return $ids->count();
    }

    /**
     * Antrekan pengingat yang jatuh tempo pada $now (dipanggil scheduler tiap jam).
     *
     * @return int jumlah job yang diantrekan
     */
    public function queueDueReminders(CarbonInterface $now): int
    {
        $assignments = $this->visibleQuery($now)
            ->where('cara_kumpul', '!=', CaraKumpul::Luring->value)
            ->whereNotNull('tenggat')
            ->where('tenggat', '>', $now)
            ->where('tenggat', '<=', $now->copy()->addHours(ReminderKind::H24->hours()))
            ->get(['id', 'tenggat']);

        $queued = 0;

        foreach ($assignments as $assignment) {
            $kind = $this->dueKind($assignment, $now);

            if ($kind) {
                SendDeadlineReminders::dispatch($assignment->id, $kind);
                $queued++;
            }
        }

        return $queued;
    }

    /**
     * Kirim pengingat $kind untuk satu tugas ke siswa yang belum mengumpulkan. Diperiksa ulang saat job
     * berjalan: masih terlihat, masih sebelum tenggat, dan $kind masih jenis yang jatuh tempo.
     *
     * @return int jumlah pengingat yang benar-benar dibuat
     */
    public function sendReminders(string $assignmentId, ReminderKind $kind): int
    {
        $now = Date::now();
        $assignment = Assignment::query()->with('section.course')->find($assignmentId);
        $course = $assignment ? $this->openCourse($assignment) : null;

        if (! $assignment || ! $course || ! $assignment->cara_kumpul->isOnline() || $this->dueKind($assignment, $now) !== $kind) {
            return 0;
        }

        $tenggat = $assignment->tenggat;

        if ($tenggat === null) {
            return 0;
        }

        $notification = new PengingatTenggatNotification(
            $assignment->id,
            $assignment->judul,
            $course->nama,
            $tenggat->toIso8601String(),
            $kind,
        );

        $submitted = Submission::query()
            ->where('assignment_id', $assignment->id)
            ->whereIn('status', [SubmissionStatus::Dikumpulkan->value, SubmissionStatus::Dinilai->value])
            ->select('siswa_id');

        $sent = 0;

        $this->courses->activeSiswaQuery($course)
            ->whereNotIn('id', $submitted)
            ->chunkById(self::CHUNK, function (Collection $users) use ($assignment, $kind, $notification, $now, &$sent) {
                foreach ($users as $user) {
                    /** @var User $user */
                    if (! $this->notifications->deliverable($user, PengingatTenggatNotification::type())) {
                        continue;
                    }

                    // Catatan + notifikasi dalam satu transaksi: bila pembuatan notifikasi gagal, catatannya
                    // ikut batal sehingga job yang diulang masih bisa mengirimnya (tetap sekali saja).
                    $sent += DB::transaction(function () use ($assignment, $user, $kind, $notification, $now) {
                        $inserted = DB::table('assignment_reminders')->insertOrIgnore([
                            'id' => (string) Str::uuid7(),
                            'assignment_id' => $assignment->id,
                            'siswa_id' => $user->id,
                            'jenis' => $kind->value,
                            'dikirim_pada' => $now,
                        ]);

                        if ($inserted !== 1) {
                            return 0;
                        }

                        Notification::sendNow($user, $notification);

                        return 1;
                    });
                }
            });

        return $sent;
    }

    /**
     * Siswa mengumpulkan jawaban: ringkasan ke guru course (diantrekan).
     */
    public function submissionReceived(Assignment $assignment, User $siswa): void
    {
        $course = $this->courseOf($assignment);

        if (! $course) {
            return;
        }

        $gurus = $this->courses->activeGuruQuery($course)->get();

        if ($gurus->isNotEmpty()) {
            Notification::send($gurus, (new JawabanMasukNotification(
                $assignment->id,
                $assignment->judul,
                $course->nama,
                $siswa->name,
                Date::now()->toIso8601String(),
            ))->afterCommit());
        }
    }

    public function graded(Assignment $assignment, User $siswa): void
    {
        $this->notifySiswa($assignment, $siswa, fn (Course $course) => new NilaiKeluarNotification($assignment->id, $assignment->judul, $course->nama));
    }

    public function returned(Assignment $assignment, User $siswa): void
    {
        $this->notifySiswa($assignment, $siswa, fn (Course $course) => new TugasDikembalikanNotification($assignment->id, $assignment->judul, $course->nama));
    }

    /**
     * Pengingat yang jatuh tempo untuk tugas ini pada $now (null bila tidak ada / sudah lewat tenggat).
     */
    public function dueKind(Assignment $assignment, CarbonInterface $now): ?ReminderKind
    {
        if ($assignment->tenggat === null) {
            return null;
        }

        return ReminderKind::dueFor($now->diffInSeconds($assignment->tenggat, false) / 3600);
    }

    /**
     * Course tugas bila tugas ini sekarang terlihat oleh siswa anggota (tanpa sesi), selain itu null.
     */
    public function openCourse(Assignment $assignment): ?Course
    {
        $section = $assignment->section;
        $course = $section?->course;

        if ($assignment->trashed() || ! $assignment->terbit || ! $assignment->isOpened() || ! $section || ! $course) {
            return null;
        }

        return $section->isVisibleToSiswa() && $this->courses->isOpenToSiswa($course) ? $course : null;
    }

    /**
     * @param  callable(Course): AppNotification  $make
     */
    protected function notifySiswa(Assignment $assignment, User $siswa, callable $make): void
    {
        $assignment->loadMissing('section.course');
        $course = $this->openCourse($assignment);

        if (! $course || ! $this->courses->activeSiswaQuery($course)->whereKey($siswa->id)->exists()) {
            return;
        }

        $siswa->notify($make($course)->afterCommit());
    }

    protected function courseOf(Assignment $assignment): ?Course
    {
        $assignment->loadMissing('section.course');

        return $assignment->section?->course;
    }

    /**
     * Tugas terbit yang terlihat siswa pada $now.
     *
     * @return Builder<Assignment>
     */
    protected function visibleQuery(CarbonInterface $now): Builder
    {
        return Assignment::query()
            ->where('terbit', true)
            ->where(fn (Builder $q) => $q->whereNull('dibuka_pada')->orWhere('dibuka_pada', '<=', $now))
            ->whereIn('section_id', $this->courses->openSectionsQuery()->select('course_sections.id'));
    }

    /**
     * Kirim langsung (sudah di dalam job antrean) per CHUNK penerima.
     *
     * @param  Builder<User>  $recipients
     */
    protected function sendInChunks(Builder $recipients, AppNotification $notification): int
    {
        $count = 0;

        $recipients->chunkById(self::CHUNK, function (Collection $users) use ($notification, &$count) {
            Notification::sendNow($users, $notification);
            $count += $users->count();
        });

        return $count;
    }
}
