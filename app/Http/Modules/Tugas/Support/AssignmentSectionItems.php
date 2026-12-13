<?php

namespace App\Http\Modules\Tugas\Support;

use App\Http\Modules\Course\Contracts\SectionItemSource;
use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Models\CourseSection;
use App\Http\Modules\Course\Services\CourseService;
use App\Http\Modules\Tugas\Enums\SubmissionStatus;
use App\Http\Modules\Tugas\Models\Assignment;
use App\Http\Modules\Tugas\Models\Submission;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Tugas sebagai item section di halaman course (didaftarkan TugasServiceProvider), diurutkan bersama
 * materi. Dirender frontend oleh Slots/SectionItem.vue modul ini. Aturan tampil sama dengan
 * AssignmentPolicy::view (siswa: terbit, section terlihat, sudah dibuka).
 */
class AssignmentSectionItems implements SectionItemSource
{
    public function __construct(protected CourseService $courses) {}

    public function itemsFor(Course $course, Collection $sections, User $user): iterable
    {
        if (! $user->can('tugas.lihat')) {
            return [];
        }

        $canManage = $this->courses->canManage($user, $course, 'tugas.kelola')
            || $this->courses->canManage($user, $course, 'tugas.nilai');
        $sectionIds = $canManage
            ? $sections->pluck('id')
            : $sections->filter(fn (CourseSection $s) => $s->isVisibleToSiswa())->pluck('id');

        $now = now();
        $assignments = Assignment::query()
            ->whereIn('section_id', $sectionIds)
            ->when(! $canManage, fn ($q) => $q
                ->where('terbit', true)
                ->where(fn ($q) => $q->whereNull('dibuka_pada')->orWhere('dibuka_pada', '<=', $now)))
            ->get(['id', 'section_id', 'judul', 'cara_kumpul', 'dibuka_pada', 'tenggat', 'boleh_terlambat', 'batas_terlambat', 'nilai_maks', 'urutan', 'terbit']);

        $isSiswa = ! $canManage && $this->courses->isSiswaMember($user, $course);

        /** @var Collection<string, Submission> $mine */
        $mine = $isSiswa && $assignments->isNotEmpty()
            ? Submission::query()
                ->where('siswa_id', $user->id)
                ->whereIn('assignment_id', $assignments->modelKeys())
                ->get(['assignment_id', 'status', 'terlambat', 'nilai'])
                ->keyBy('assignment_id')
            : collect();

        return $assignments->map(function (Assignment $a) use ($canManage, $isSiswa, $mine) {
            $submission = $mine->get($a->id);

            return [
                'id' => $a->id,
                'section_id' => $a->section_id,
                'urutan' => $a->urutan,
                'judul' => $a->judul,
                'cara_kumpul' => $a->cara_kumpul->value,
                'cara_kumpul_label' => $a->cara_kumpul->label(),
                'dibuka_pada' => $a->dibuka_pada?->toIso8601String(),
                'tenggat' => $a->tenggat?->toIso8601String(),
                'terbit' => $a->terbit,
                // Untuk siswa: status tracking jawabannya sendiri; nilai hanya bila sudah dinilai.
                'status' => $isSiswa ? Submission::trackingStatus($submission) : null,
                'nilai' => $isSiswa && $submission?->status === SubmissionStatus::Dinilai ? $submission->nilai : null,
                'nilai_maks' => $a->nilai_maks,
                'kelola' => $canManage,
            ];
        })->all();
    }

    public function positions(CourseSection $section): array
    {
        /** @var array<string, int> */
        return Assignment::query()
            ->where('section_id', $section->id)
            ->pluck('urutan', 'id')
            ->map(fn ($urutan) => (int) $urutan)
            ->all();
    }

    public function reposition(CourseSection $section, array $positions): void
    {
        foreach ($positions as $id => $urutan) {
            Assignment::query()
                ->where('section_id', $section->id)
                ->whereKey($id)
                ->update(['urutan' => $urutan]);
        }
    }
}
