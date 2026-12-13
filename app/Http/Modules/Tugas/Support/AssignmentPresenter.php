<?php

namespace App\Http\Modules\Tugas\Support;

use App\Http\Modules\Tugas\Enums\SubmissionStatus;
use App\Http\Modules\Tugas\Models\Assignment;
use App\Http\Modules\Tugas\Models\Submission;
use App\Models\Attachment;

/**
 * Bentuk data tugas dan jawaban untuk halaman Inertia. Path/disk lampiran tidak pernah dikirim.
 */
final class AssignmentPresenter
{
    /**
     * Butuh relasi attachments sudah dimuat.
     *
     * @return array<string, mixed>
     */
    public static function detail(Assignment $assignment): array
    {
        return [
            'id' => $assignment->id,
            'section_id' => $assignment->section_id,
            'judul' => $assignment->judul,
            'instruksi' => $assignment->instruksi,
            'cara_kumpul' => $assignment->cara_kumpul->value,
            'cara_kumpul_label' => $assignment->cara_kumpul->label(),
            'dibuka_pada' => $assignment->dibuka_pada?->toIso8601String(),
            'tenggat' => $assignment->tenggat?->toIso8601String(),
            'boleh_terlambat' => $assignment->boleh_terlambat,
            'batas_terlambat' => $assignment->batas_terlambat?->toIso8601String(),
            'ditutup_pada' => $assignment->closesAt()?->toIso8601String(),
            'nilai_maks' => $assignment->nilai_maks,
            'jenis_file' => $assignment->jenis_file,
            'maks_file' => $assignment->maks_file,
            'ekstensi' => $assignment->allowedExtensions(),
            'maks_berkas' => $assignment->maxFiles(),
            'terbit' => $assignment->terbit,
            'lampiran' => self::attachments($assignment->attachments),
        ];
    }

    /**
     * Jawaban untuk siswa pemiliknya: nilai hanya setelah dinilai; umpan balik setelah dinilai
     * atau dikembalikan. Butuh relasi attachments sudah dimuat.
     *
     * @return array<string, mixed>
     */
    public static function forSiswa(Submission $submission): array
    {
        $graded = $submission->status === SubmissionStatus::Dinilai;
        $reviewed = $graded || $submission->status === SubmissionStatus::Dikembalikan;

        return [
            'id' => $submission->id,
            'status' => $submission->status->value,
            'status_label' => $submission->status->label(),
            'tracking' => Submission::trackingStatus($submission),
            'jawaban_teks' => $submission->jawaban_teks,
            'dikumpulkan_pada' => $submission->dikumpulkan_pada?->toIso8601String(),
            'terlambat' => $submission->terlambat,
            'nilai' => $graded ? $submission->nilai : null,
            'umpan_balik' => $reviewed ? $submission->umpan_balik : null,
            'dinilai_pada' => $reviewed ? $submission->dinilai_pada?->toIso8601String() : null,
            'lampiran' => self::attachments($submission->attachments),
        ];
    }

    /**
     * Jawaban lengkap untuk guru/admin. Butuh relasi attachments dan grader sudah dimuat.
     *
     * @return array<string, mixed>
     */
    public static function forGrader(Submission $submission): array
    {
        return [
            ...self::forSiswa($submission),
            'nilai' => $submission->nilai,
            'umpan_balik' => $submission->umpan_balik,
            'dinilai_pada' => $submission->dinilai_pada?->toIso8601String(),
            'dinilai_oleh' => $submission->grader?->name,
        ];
    }

    /**
     * @param  iterable<Attachment>  $attachments
     * @return list<array<string, mixed>>
     */
    public static function attachments(iterable $attachments): array
    {
        return array_values(collect($attachments)
            ->sortBy('created_at')
            ->map(fn (Attachment $a) => $a->toClient())
            ->all());
    }
}
