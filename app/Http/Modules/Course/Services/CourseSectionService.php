<?php

namespace App\Http\Modules\Course\Services;

use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Models\CourseSection;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Section course: CRUD, urutan, dan aturan tampil untuk siswa.
 */
class CourseSectionService
{
    /**
     * Titik daftar untuk modul hilir yang punya data per section (mis. Materi, Tugas): relasi
     * `$relation` ditambahkan ke CourseSection dan ikut soft delete/pulih berantai. Course tidak
     * mengimpor kelas modul hilir. Dipanggil dari service provider modul hilir.
     *
     * @template TRelated of Model
     *
     * @param  Closure(CourseSection): HasMany<TRelated, CourseSection>  $resolver
     */
    public static function registerChildren(string $relation, Closure $resolver): void
    {
        CourseSection::resolveRelationUsing($relation, $resolver);
        CourseSection::cascadeSoftDeletesTo($relation);
    }

    /**
     * Section untuk halaman course. Pengelola (guru/admin) melihat semua; selain itu hanya yang
     * tampil dan sudah dibuka (tampil_mulai kosong atau sudah lewat).
     *
     * @return Collection<int, CourseSection>
     */
    public function forCourse(Course $course, bool $canManage): Collection
    {
        return $course->sections()
            ->when(! $canManage, fn ($q) => $q->visibleToSiswa())
            ->orderBy('urutan')
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  array{judul: string, deskripsi?: string|null, tampil?: bool, tampil_mulai?: string|null}  $data
     */
    public function create(Course $course, array $data): CourseSection
    {
        return DB::transaction(function () use ($course, $data) {
            Course::query()->whereKey($course->id)->lockForUpdate()->first();

            $section = new CourseSection;
            $section->fill($data);
            $section->forceFill([
                'course_id' => $course->id,
                'urutan' => (int) $course->sections()->max('urutan') + 1,
            ])->save();

            return $section;
        });
    }

    /**
     * @param  array{judul: string, deskripsi?: string|null, tampil?: bool, tampil_mulai?: string|null}  $data
     */
    public function update(CourseSection $section, array $data): CourseSection
    {
        $section->update($data);

        return $section;
    }

    public function setVisible(CourseSection $section, bool $tampil): CourseSection
    {
        $section->forceFill(['tampil' => $tampil])->save();

        return $section;
    }

    public function delete(CourseSection $section): void
    {
        $section->delete();
    }

    /**
     * Geser satu langkah ('naik' atau 'turun'). Urutan dinormalkan menjadi 1..n sekaligus.
     * Tidak berbuat apa-apa bila sudah paling atas/bawah.
     */
    public function move(CourseSection $section, string $direction): void
    {
        DB::transaction(function () use ($section, $direction) {
            Course::query()->whereKey($section->course_id)->lockForUpdate()->first();

            /** @var list<CourseSection> $sections */
            $sections = array_values(CourseSection::query()
                ->where('course_id', $section->course_id)
                ->orderBy('urutan')
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->all());

            $index = array_search($section->id, array_map(fn (CourseSection $s) => $s->id, $sections), true);

            if ($index === false) {
                return;
            }

            $target = $direction === 'naik' ? $index - 1 : $index + 1;

            if ($target >= 0 && $target < count($sections)) {
                [$sections[$index], $sections[$target]] = [$sections[$target], $sections[$index]];
            }

            foreach ($sections as $position => $item) {
                if ($item->urutan !== $position + 1) {
                    $item->forceFill(['urutan' => $position + 1])->save();
                }
            }

            $section->refresh();
        });
    }
}
