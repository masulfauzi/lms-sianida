<?php

namespace App\Http\Modules\Materi\Tests\Feature;

use App\Http\Modules\Course\Contracts\SectionItemSource;
use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Models\CourseSection;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Sumber item section tiruan untuk membuktikan ruang urutan bersama (mis. tugas di tahap 5).
 * Semua item dianggap berada di section pertama yang diminta.
 */
class FakeSectionItems implements SectionItemSource
{
    /** @var array<string, int> */
    public static array $positions = [];

    public function itemsFor(Course $course, Collection $sections, User $user): iterable
    {
        $sectionId = (string) $sections->first()?->id;

        foreach (static::$positions as $id => $urutan) {
            yield ['id' => $id, 'section_id' => $sectionId, 'urutan' => $urutan];
        }
    }

    public function positions(CourseSection $section): array
    {
        return static::$positions;
    }

    public function reposition(CourseSection $section, array $positions): void
    {
        static::$positions = [...static::$positions, ...$positions];
    }
}
