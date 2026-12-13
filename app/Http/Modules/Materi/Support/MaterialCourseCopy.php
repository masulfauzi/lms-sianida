<?php

namespace App\Http\Modules\Materi\Support;

use App\Http\Modules\Course\Contracts\CourseCopySource;
use App\Http\Modules\Course\Support\CourseCopy;
use App\Http\Modules\Materi\Models\Material;

/**
 * Bagian Materi dalam "Salin course" (didaftarkan di MateriServiceProvider): materi aktif beserta semua
 * isiannya dan lampirannya (berkas disalin fisik). `terbit` dipertahankan; `diumumkan_pada` dikosongkan agar
 * materi diumumkan ke siswa saat course baru terlihat (pemindai materi:umumkan). Catatan baca tidak disalin.
 */
class MaterialCourseCopy implements CourseCopySource
{
    public function copy(CourseCopy $copy): void
    {
        $materials = Material::query()
            ->whereIn('section_id', $copy->sourceSectionIds())
            ->with(['attachments' => fn ($q) => $q->orderBy('created_at')->orderBy('id')])
            ->orderBy('urutan')
            ->orderBy('id')
            ->get();

        foreach ($materials as $material) {
            $new = $material->replicate(['diumumkan_pada']);
            $new->setRelations([]);
            $new->forceFill([
                'section_id' => $copy->sectionId($material->section_id),
                'diumumkan_pada' => null,
            ])->save();

            $copy->copyAttachments($material->attachments, $new);
        }
    }
}
