<?php

namespace App\Http\Modules\Tugas\Services;

use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Services\CourseSectionService;
use App\Http\Modules\Course\Services\CourseService;
use App\Http\Modules\Tugas\Enums\SubmissionStatus;
use App\Http\Modules\Tugas\Models\Assignment;
use App\Http\Modules\Tugas\Models\Submission;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Tracking tugas untuk guru/admin (docs/RENCANA-LMS.md, bagian Tracking): semua siswa anggota aktif
 * course (CourseService::siswaOf) dibandingkan dengan `submissions`. Jumlah query tetap.
 */
class AssignmentTrackingService
{
    /** Kelompok tracking, urut tampil. */
    public const array STATUSES = ['belum', 'dikumpulkan', 'terlambat', 'dikembalikan', 'dinilai'];

    public function __construct(protected CourseService $courses, protected CourseSectionService $sections) {}

    /**
     * Per tugas: status setiap siswa dan jumlah per kelompok.
     *
     * @return array{
     *     counts: array<string, int>,
     *     rows: list<array<string, mixed>>
     * }
     */
    public function forAssignment(Assignment $assignment, Course $course): array
    {
        $siswa = $this->courses->siswaOf($course);

        /** @var Collection<string, Submission> $submissions */
        $submissions = Submission::query()
            ->where('assignment_id', $assignment->id)
            ->whereIn('siswa_id', $siswa->modelKeys())
            ->withCount('attachments')
            ->get()
            ->keyBy('siswa_id');

        $rows = array_values($siswa->map(function (User $user) use ($submissions) {
            $submission = $submissions->get($user->id);

            return [
                'user_id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'status' => Submission::trackingStatus($submission),
                'dikumpulkan_pada' => $submission?->dikumpulkan_pada?->toIso8601String(),
                'terlambat' => (bool) $submission?->terlambat,
                'nilai' => $submission?->nilai,
                'umpan_balik' => $submission?->umpan_balik,
                'dinilai_pada' => $submission?->dinilai_pada?->toIso8601String(),
                'ada_jawaban' => $submission !== null
                    && ($submission->jawaban_teks !== null || (int) $submission->getAttribute('attachments_count') > 0),
            ];
        })->all());

        $counts = ['siswa' => count($rows)] + array_fill_keys(self::STATUSES, 0);

        foreach ($rows as $row) {
            $counts[$row['status']]++;
        }

        return ['counts' => $counts, 'rows' => $rows];
    }

    /**
     * Rekap course: siswa x tugas (status dan nilai), hanya baca, plus progress tugas per siswa
     * (jumlah tugas terbit yang sudah dikumpulkan dan rata-rata nilai dalam persen nilai_maks).
     * Tugas di section aktif, urut section lalu urutan.
     *
     * @return array{
     *     assignments: list<array{id: string, judul: string, section: string, terbit: bool, nilai_maks: int, tenggat: string|null}>,
     *     rows: list<array{user_id: string, name: string, email: string, cells: array<string, array{status: string, nilai: string|null}>, selesai: int, rata_rata: float|null}>,
     *     total_terbit: int
     * }
     */
    public function recap(Course $course): array
    {
        $sections = $this->sections->forCourse($course, true);
        $sectionOrder = $sections->pluck('urutan', 'id');

        $assignments = Assignment::query()
            ->whereIn('section_id', $sections->modelKeys())
            ->get(['id', 'section_id', 'judul', 'terbit', 'nilai_maks', 'tenggat', 'urutan'])
            ->sortBy(fn (Assignment $a) => sprintf('%010d-%010d-%s', (int) $sectionOrder->get($a->section_id), $a->urutan, $a->id))
            ->values();

        $siswa = $this->courses->siswaOf($course);

        $submissions = $assignments->isEmpty() || $siswa->isEmpty() ? collect() : Submission::query()
            ->whereIn('assignment_id', $assignments->modelKeys())
            ->whereIn('siswa_id', $siswa->modelKeys())
            ->get(['assignment_id', 'siswa_id', 'status', 'terlambat', 'nilai'])
            ->groupBy('siswa_id');

        $sectionTitles = $sections->pluck('judul', 'id');
        /** @var array<string, true> $published */
        $published = $assignments->filter(fn (Assignment $a) => $a->terbit)->mapWithKeys(fn (Assignment $a) => [$a->id => true])->all();
        /** @var array<string, int> $nilaiMaks */
        $nilaiMaks = $assignments->mapWithKeys(fn (Assignment $a) => [$a->id => $a->nilai_maks])->all();

        return [
            'assignments' => array_values($assignments->map(fn (Assignment $a) => [
                'id' => $a->id,
                'judul' => $a->judul,
                'section' => (string) $sectionTitles->get($a->section_id),
                'terbit' => $a->terbit,
                'nilai_maks' => $a->nilai_maks,
                'tenggat' => $a->tenggat?->toIso8601String(),
            ])->all()),
            'rows' => array_values($siswa->map(function (User $user) use ($submissions, $published, $nilaiMaks) {
                $cells = [];
                $selesai = 0;
                $persen = [];

                foreach ($submissions->get($user->id, collect()) as $submission) {
                    /** @var Submission $submission */
                    $status = Submission::trackingStatus($submission);
                    $graded = $submission->status === SubmissionStatus::Dinilai;
                    $cells[$submission->assignment_id] = [
                        'status' => $status,
                        'nilai' => $graded ? $submission->nilai : null,
                    ];

                    if (isset($published[$submission->assignment_id]) && $status !== 'belum') {
                        $selesai++;
                    }

                    if (isset($published[$submission->assignment_id]) && $graded && $nilaiMaks[$submission->assignment_id] > 0) {
                        $persen[] = (float) $submission->nilai / $nilaiMaks[$submission->assignment_id] * 100;
                    }
                }

                return [
                    'user_id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'cells' => $cells,
                    // Ringkasan progress tugas siswa (hanya tugas terbit).
                    'selesai' => $selesai,
                    'rata_rata' => $persen === [] ? null : round(array_sum($persen) / count($persen), 1),
                ];
            })->all()),
            'total_terbit' => count($published),
        ];
    }

    /**
     * Dashboard siswa: tugas daring yang masih bisa dikumpulkan dan belum dikumpulkan/dinilai, di
     * course yang ia ikuti, urut tenggat terdekat; plus jawaban yang dikembalikan untuk revisi.
     *
     * @return list<array<string, mixed>>
     */
    public function upcomingFor(User $siswa, int $limit = 8): array
    {
        $now = now();
        $courseIds = $this->courses->siswaCoursesQuery($siswa)->select('courses.id');

        $visible = fn ($q) => $q
            ->where('terbit', true)
            ->where('cara_kumpul', '!=', 'luring')
            ->where(fn ($q) => $q->whereNull('dibuka_pada')->orWhere('dibuka_pada', '<=', $now))
            ->whereHas('section', fn ($s) => $s->visibleToSiswa()->whereIn('course_id', $courseIds));

        $returned = Assignment::query()
            ->tap($visible)
            ->whereHas('submissions', fn ($s) => $s->where('siswa_id', $siswa->id)->where('status', SubmissionStatus::Dikembalikan->value))
            ->with('section.course:id,nama')
            ->limit($limit)
            ->get();

        $upcoming = Assignment::query()
            ->tap($visible)
            ->whereNotNull('tenggat')
            ->where(fn ($q) => $q
                ->where('tenggat', '>=', $now)
                ->orWhere(fn ($q) => $q
                    ->where('boleh_terlambat', true)
                    ->where(fn ($q) => $q->whereNull('batas_terlambat')->orWhere('batas_terlambat', '>=', $now))))
            ->whereDoesntHave('submissions', fn ($s) => $s
                ->where('siswa_id', $siswa->id)
                ->whereIn('status', [SubmissionStatus::Dikumpulkan->value, SubmissionStatus::Dinilai->value, SubmissionStatus::Dikembalikan->value]))
            ->with('section.course:id,nama')
            ->orderBy('tenggat')
            ->limit($limit)
            ->get();

        $item = fn (Assignment $a, bool $revisi) => [
            'id' => $a->id,
            'judul' => $a->judul,
            'course' => (string) $a->section?->course?->nama,
            'tenggat' => $a->tenggat?->toIso8601String(),
            'terlambat' => $a->isLateAt($now),
            'revisi' => $revisi,
        ];

        return array_slice([
            ...$returned->map(fn (Assignment $a) => $item($a, true))->all(),
            ...$upcoming->map(fn (Assignment $a) => $item($a, false))->all(),
        ], 0, $limit);
    }

    /**
     * Dashboard guru/admin: tugas di course yang ia kelola yang punya jawaban siswa aktif berstatus
     * dikumpulkan (menunggu dinilai). Jumlah query tetap.
     *
     * @return array{total: int, items: list<array{id: string, judul: string, course: string, menunggu: int}>}
     */
    public function toGradeFor(User $user, int $limit = 8): array
    {
        $courseIds = $this->courses->managedQuery($user)->select('courses.id');

        $assignments = Assignment::query()
            ->whereHas('section', fn ($s) => $s->whereIn('course_id', $courseIds))
            ->whereHas('submissions', fn ($s) => $s->where('status', SubmissionStatus::Dikumpulkan->value))
            ->with('section.course:id,nama')
            ->get(['id', 'section_id', 'judul', 'tenggat']);

        if ($assignments->isEmpty()) {
            return ['total' => 0, 'items' => []];
        }

        $waiting = $this->waitingCounts($assignments);

        $items = $assignments
            ->filter(fn (Assignment $a) => isset($waiting[$a->id]))
            ->sortBy([fn (Assignment $a, Assignment $b) => [$waiting[$b->id], $a->tenggat?->getTimestamp() ?? PHP_INT_MAX] <=> [$waiting[$a->id], $b->tenggat?->getTimestamp() ?? PHP_INT_MAX]])
            ->map(fn (Assignment $a) => [
                'id' => $a->id,
                'judul' => $a->judul,
                'course' => (string) $a->section?->course?->nama,
                'menunggu' => $waiting[$a->id],
            ]);

        return ['total' => array_sum($waiting), 'items' => array_values($items->take($limit)->all())];
    }

    /**
     * Jumlah jawaban berstatus dikumpulkan (menunggu dinilai) per tugas, hanya dari siswa anggota aktif
     * course-nya (siswa yang sudah dikeluarkan tidak dihitung). Dua query untuk berapa pun tugas.
     * Tugas harus dimuat bersama relasi `section` (untuk course_id).
     *
     * @param  EloquentCollection<int, Assignment>  $assignments
     * @return array<string, int> assignment_id => jumlah (tugas tanpa jawaban menunggu tidak muncul)
     */
    public function waitingCounts(EloquentCollection $assignments): array
    {
        if ($assignments->isEmpty()) {
            return [];
        }

        /** @var array<string, string> $courseOf assignment_id => course_id */
        $courseOf = $assignments->mapWithKeys(fn (Assignment $a) => [$a->id => (string) $a->section?->course_id])->all();
        $members = $this->courses->siswaIdsByCourse(array_values(array_unique($courseOf)));
        $memberSets = array_map(fn (array $ids) => array_flip($ids), $members);

        $waiting = [];

        Submission::query()
            ->whereIn('assignment_id', $assignments->modelKeys())
            ->where('status', SubmissionStatus::Dikumpulkan->value)
            ->get(['assignment_id', 'siswa_id'])
            ->each(function (Submission $s) use ($courseOf, $memberSets, &$waiting) {
                if (isset($memberSets[$courseOf[$s->assignment_id] ?? ''][$s->siswa_id])) {
                    $waiting[$s->assignment_id] = ($waiting[$s->assignment_id] ?? 0) + 1;
                }
            });

        return $waiting;
    }
}
