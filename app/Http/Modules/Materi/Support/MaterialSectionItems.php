<?php

namespace App\Http\Modules\Materi\Support;

use App\Http\Modules\Course\Contracts\SectionItemSource;
use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Models\CourseSection;
use App\Http\Modules\Course\Services\CourseService;
use App\Http\Modules\Materi\Models\Material;
use App\Http\Modules\Materi\Models\MaterialView;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Materi sebagai item section di halaman course (didaftarkan MateriServiceProvider).
 * Dirender frontend oleh Slots/SectionItem.vue modul ini.
 */
class MaterialSectionItems implements SectionItemSource
{
    public function __construct(protected CourseService $courses) {}

    public function itemsFor(Course $course, Collection $sections, User $user): iterable
    {
        if (! $user->can('materi.lihat')) {
            return [];
        }

        $canManage = $this->courses->canManage($user, $course, 'materi.kelola');
        $sectionIds = $canManage
            ? $sections->pluck('id')
            : $sections->filter(fn (CourseSection $s) => $s->isVisibleToSiswa())->pluck('id');

        $materials = Material::query()
            ->whereIn('section_id', $sectionIds)
            ->when(! $canManage, fn ($q) => $q->where('terbit', true))
            ->withCount('attachments')
            ->get(['id', 'section_id', 'judul', 'jenis', 'urutan', 'terbit']);

        $isSiswa = ! $canManage && $this->courses->isSiswaMember($user, $course);

        /** @var Collection<string, MaterialView> $views */
        $views = $isSiswa && $materials->isNotEmpty()
            ? MaterialView::query()
                ->where('user_id', $user->id)
                ->whereIn('material_id', $materials->modelKeys())
                ->get(['material_id', 'selesai_pada'])
                ->keyBy('material_id')
            : collect();

        return $materials->map(fn (Material $m) => [
            'id' => $m->id,
            'section_id' => $m->section_id,
            'urutan' => $m->urutan,
            'judul' => $m->judul,
            'jenis' => $m->jenis->value,
            'jenis_label' => $m->jenis->label(),
            'terbit' => $m->terbit,
            'lampiran_count' => (int) $m->getAttribute('attachments_count'),
            // Untuk siswa: null = belum dibuka, false = dibuka, true = selesai.
            'selesai' => $isSiswa
                ? ($views->has($m->id) ? $views->get($m->id)?->selesai_pada !== null : null)
                : null,
            'kelola' => $canManage,
        ])->all();
    }

    public function positions(CourseSection $section): array
    {
        /** @var array<string, int> */
        return Material::query()
            ->where('section_id', $section->id)
            ->pluck('urutan', 'id')
            ->map(fn ($urutan) => (int) $urutan)
            ->all();
    }

    public function reposition(CourseSection $section, array $positions): void
    {
        foreach ($positions as $id => $urutan) {
            Material::query()
                ->where('section_id', $section->id)
                ->whereKey($id)
                ->update(['urutan' => $urutan]);
        }
    }
}
