<?php

namespace App\Http\Modules\Tugas\Support;

use App\Http\Modules\Course\Services\CourseService;
use App\Http\Modules\Kalender\Contracts\CalendarEventSource;
use App\Http\Modules\Kalender\Support\CalendarEvent;
use App\Http\Modules\Tugas\Models\Assignment;
use App\Http\Modules\Tugas\Models\Submission;
use App\Http\Modules\Tugas\Services\AssignmentTrackingService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Sumber kalender modul Tugas: satu kejadian "tenggat" per tugas bertenggat di rentang yang diminta,
 * dengan aturan tampil yang sama dengan halaman course/tugas (AssignmentPolicy), pada periode aktif sesi:
 *
 * - course yang dikelola (guru pengampu; admin semua course): semua tugas termasuk draf (bertanda draf)
 *   dan section tersembunyi, plus jumlah jawaban menunggu dinilai (status dikumpulkan);
 * - course tempat pengguna anggota siswa: hanya tugas terbit di section tampil dan sudah dibuka, course
 *   terbit di periode default, dan sudah dibuka (`dibuka_pada`). Tugas yang belum dibuka tidak tampil
 *   sama sekali (halaman tugasnya 404 untuk siswa, sehingga judulnya juga tidak dibocorkan di kalender);
 *   status jawaban sendiri belum/dikumpulkan/terlambat/dinilai/dikembalikan.
 *
 * Jumlah query tetap: course dikelola dan course siswa (subquery), tugas + section + course, status siswa,
 * serta anggota dan jawaban menunggu dinilai.
 */
class AssignmentCalendarEvents implements CalendarEventSource
{
    /** Label status jawaban siswa di kalender (Submission::trackingStatus). */
    public const array STATUS_LABELS = [
        'belum' => 'Belum dikumpulkan',
        'dikumpulkan' => 'Sudah dikumpulkan',
        'terlambat' => 'Dikumpulkan terlambat',
        'dikembalikan' => 'Dikembalikan untuk revisi',
        'dinilai' => 'Dinilai',
    ];

    public function __construct(
        protected CourseService $courses,
        protected AssignmentTrackingService $tracking,
    ) {}

    public function eventsFor(User $user, CarbonImmutable $from, CarbonImmutable $to): iterable
    {
        if (! $user->can('tugas.lihat')) {
            return [];
        }

        /** @var list<string> $managedIds */
        $managedIds = $this->courses->managedQuery($user)->pluck('courses.id')->all();
        /** @var list<string> $siswaIds */
        $siswaIds = array_values(array_diff(
            $this->courses->siswaCoursesQuery($user)->pluck('courses.id')->all(),
            $managedIds,
        ));

        return [
            ...$this->staffEvents($managedIds, $from, $to),
            ...$this->siswaEvents($user, $siswaIds, $from, $to),
        ];
    }

    /**
     * @param  list<string>  $courseIds
     * @return array<int, CalendarEvent>
     */
    protected function staffEvents(array $courseIds, CarbonImmutable $from, CarbonImmutable $to): array
    {
        if ($courseIds === []) {
            return [];
        }

        $assignments = $this->query($from, $to)
            ->whereHas('section', fn (Builder $s) => $s->whereIn('course_id', $courseIds))
            ->get();

        $waiting = $this->tracking->waitingCounts($assignments);

        return $assignments
            ->map(fn (Assignment $a) => $this->event($a, draf: ! $a->terbit, menunggu: $waiting[$a->id] ?? 0))
            ->values()
            ->all();
    }

    /**
     * @param  list<string>  $courseIds
     * @return array<int, CalendarEvent>
     */
    protected function siswaEvents(User $user, array $courseIds, CarbonImmutable $from, CarbonImmutable $to): array
    {
        if ($courseIds === []) {
            return [];
        }

        $now = now();

        /** @var Collection<int, Assignment> $assignments */
        $assignments = $this->query($from, $to)
            ->where('terbit', true)
            ->where(fn (Builder $q) => $q->whereNull('dibuka_pada')->orWhere('dibuka_pada', '<=', $now))
            ->whereHas('section', fn (Builder $s) => $s->visibleToSiswa()->whereIn('course_id', $courseIds))
            ->get();

        $mine = $assignments->isEmpty()
            ? collect()
            : Submission::query()
                ->where('siswa_id', $user->id)
                ->whereIn('assignment_id', $assignments->modelKeys())
                ->get(['assignment_id', 'status', 'terlambat'])
                ->keyBy('assignment_id');

        return $assignments
            ->map(fn (Assignment $a) => $this->event($a, status: Submission::trackingStatus($mine->get($a->id))))
            ->values()
            ->all();
    }

    /**
     * @return Builder<Assignment>
     */
    protected function query(CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return Assignment::query()
            ->whereNotNull('tenggat')
            ->where('tenggat', '>=', $from)
            ->where('tenggat', '<', $to)
            ->with(['section:id,course_id', 'section.course:id,nama'])
            ->select(['id', 'section_id', 'judul', 'tenggat', 'terbit']);
    }

    protected function event(Assignment $assignment, bool $draf = false, ?string $status = null, ?int $menunggu = null): CalendarEvent
    {
        /** @var CarbonImmutable $tenggat */
        $tenggat = $assignment->tenggat;

        return new CalendarEvent(
            id: 'tugas:'.$assignment->id,
            jenis: 'tenggat',
            judul: $assignment->judul,
            waktu: $tenggat,
            url: route('tugas.show', $assignment, absolute: false),
            courseId: (string) $assignment->section?->course_id,
            courseNama: (string) $assignment->section?->course?->nama,
            draf: $draf,
            status: $status,
            statusLabel: $status === null ? null : self::STATUS_LABELS[$status] ?? $status,
            menunggu: $menunggu,
        );
    }
}
