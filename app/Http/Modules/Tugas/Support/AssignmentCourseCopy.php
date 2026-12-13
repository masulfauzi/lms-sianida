<?php

namespace App\Http\Modules\Tugas\Support;

use App\Http\Modules\Course\Contracts\CourseCopySource;
use App\Http\Modules\Course\Support\CourseCopy;
use App\Http\Modules\Tugas\Models\Assignment;

/**
 * Bagian Tugas dalam "Salin course" (didaftarkan di TugasServiceProvider): tugas aktif beserta semua
 * pengaturannya dan berkas instruksinya (disalin fisik). Hasil salinan selalu draf; `dibuka_pada`, `tenggat`,
 * dan `batas_terlambat` digeser; `diumumkan_pada` dikosongkan. Jawaban, nilai, dan pengingat tidak disalin.
 */
class AssignmentCourseCopy implements CourseCopySource
{
    public function copy(CourseCopy $copy): void
    {
        $assignments = Assignment::query()
            ->whereIn('section_id', $copy->sourceSectionIds())
            ->with(['attachments' => fn ($q) => $q->orderBy('created_at')->orderBy('id')])
            ->orderBy('urutan')
            ->orderBy('id')
            ->get();

        foreach ($assignments as $assignment) {
            $new = $assignment->replicate(['diumumkan_pada']);
            $new->setRelations([]);
            $new->forceFill([
                'section_id' => $copy->sectionId($assignment->section_id),
                'terbit' => false,
                'dibuka_pada' => $copy->shift($assignment->dibuka_pada),
                'tenggat' => $copy->shift($assignment->tenggat),
                'batas_terlambat' => $copy->shift($assignment->batas_terlambat),
                'diumumkan_pada' => null,
            ])->save();

            $copy->copyAttachments($assignment->attachments, $new);
        }
    }
}
