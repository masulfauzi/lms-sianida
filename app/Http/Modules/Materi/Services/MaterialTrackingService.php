<?php

namespace App\Http\Modules\Materi\Services;

use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Services\CourseSectionService;
use App\Http\Modules\Course\Services\CourseService;
use App\Http\Modules\Materi\Models\Material;
use App\Http\Modules\Materi\Models\MaterialView;
use App\Models\User;

/**
 * Tracking materi untuk guru/admin (docs/RENCANA-LMS.md, bagian Tracking). Siswa yang dihitung
 * adalah anggota siswa aktif course (CourseService::siswaOf). Setiap laporan memakai jumlah query
 * tetap, tidak bergantung pada banyaknya siswa atau materi.
 */
class MaterialTrackingService
{
    public function __construct(protected CourseService $courses, protected CourseSectionService $sections) {}

    /**
     * Per materi: siapa yang sudah/belum membuka dan menyelesaikan, beserta jumlahnya.
     *
     * @return array{
     *     counts: array{siswa: int, dibuka: int, belum_dibuka: int, selesai: int},
     *     rows: list<array{user_id: string, name: string, email: string, status: string, pertama_dibuka: string|null, terakhir_dibuka: string|null, selesai_pada: string|null}>
     * }
     */
    public function forMaterial(Material $material, Course $course): array
    {
        $siswa = $this->courses->siswaOf($course);

        $views = MaterialView::query()
            ->where('material_id', $material->id)
            ->whereIn('user_id', $siswa->modelKeys())
            ->get()
            ->keyBy('user_id');

        $rows = array_values($siswa->map(function (User $user) use ($views) {
            /** @var MaterialView|null $view */
            $view = $views->get($user->id);

            return [
                'user_id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'status' => match (true) {
                    $view?->selesai_pada !== null => 'selesai',
                    $view !== null => 'dibuka',
                    default => 'belum',
                },
                'pertama_dibuka' => $view?->pertama_dibuka->toIso8601String(),
                'terakhir_dibuka' => $view?->terakhir_dibuka->toIso8601String(),
                'selesai_pada' => $view?->selesai_pada?->toIso8601String(),
            ];
        })->all());

        $dibuka = count(array_filter($rows, fn (array $row) => $row['status'] !== 'belum'));

        return [
            'counts' => [
                'siswa' => count($rows),
                'dibuka' => $dibuka,
                'belum_dibuka' => count($rows) - $dibuka,
                'selesai' => count(array_filter($rows, fn (array $row) => $row['status'] === 'selesai')),
            ],
            'rows' => $rows,
        ];
    }

    /**
     * Progress per siswa di course: materi selesai / materi terbit yang terlihat siswa
     * (section tampil dan sudah dibuka).
     *
     * @return array{
     *     total: int,
     *     rows: list<array{user_id: string, name: string, email: string, dibuka: int, selesai: int, persen: int}>
     * }
     */
    public function forCourse(Course $course): array
    {
        $sectionIds = $this->sections->forCourse($course, false)->modelKeys();

        $materialIds = Material::query()
            ->whereIn('section_id', $sectionIds)
            ->where('terbit', true)
            ->pluck('id')
            ->all();

        $siswa = $this->courses->siswaOf($course);
        $total = count($materialIds);

        /** @var array<string, object{user_id: string, dibuka: int|string, selesai: int|string}> $stats */
        $stats = $total === 0 || $siswa->isEmpty() ? [] : MaterialView::query()
            ->toBase()
            ->whereNull('deleted_at')
            ->whereIn('material_id', $materialIds)
            ->whereIn('user_id', $siswa->modelKeys())
            ->groupBy('user_id')
            ->selectRaw('user_id, count(*) as dibuka, count(selesai_pada) as selesai')
            ->get()
            ->keyBy('user_id')
            ->all();

        $rows = array_values($siswa->map(function (User $user) use ($stats, $total) {
            $stat = $stats[$user->id] ?? null;
            $selesai = (int) ($stat->selesai ?? 0);

            return [
                'user_id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'dibuka' => (int) ($stat->dibuka ?? 0),
                'selesai' => $selesai,
                'persen' => $total > 0 ? (int) floor($selesai * 100 / $total) : 0,
            ];
        })->all());

        return ['total' => $total, 'rows' => $rows];
    }
}
