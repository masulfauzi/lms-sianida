<?php

namespace App\Http\Modules\Course\Services;

use App\Http\Modules\Course\Contracts\SectionItemSource;
use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Models\CourseSection;
use App\Models\User;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Isi section dari modul hilir (Materi, Tugas) dengan satu ruang `urutan` bersama per section
 * (docs/RENCANA-LMS.md: "Materi dan tugas dalam satu section diurutkan bersama lewat urutan").
 *
 * Modul hilir mendaftarkan sumbernya dari service provider-nya:
 * `SectionItemService::register('Materi', MaterialSectionItems::class)`. Nama sumber sama dengan nama
 * modul, karena frontend merender setiap item lewat `Slots/SectionItem.vue` milik modul tersebut.
 *
 * Penulisan urutan selalu di dalam transaksi yang mengunci baris section (lockForUpdate), sehingga
 * penambahan dan pemindahan item dari modul mana pun tidak saling bertabrakan.
 */
class SectionItemService
{
    /**
     * @var array<string, class-string<SectionItemSource>>
     */
    protected static array $sources = [];

    /**
     * Idempoten (aman dipanggil setiap boot aplikasi).
     *
     * @param  class-string<SectionItemSource>  $source
     */
    public static function register(string $modul, string $source): void
    {
        static::$sources[$modul] = $source;
    }

    /**
     * Lepas sumber (mis. di test yang mendaftarkan sumber tiruan).
     */
    public static function unregister(string $modul): void
    {
        unset(static::$sources[$modul]);
    }

    /**
     * @return array<string, SectionItemSource>
     */
    protected function sources(): array
    {
        ksort(static::$sources);

        return array_map(fn (string $class) => app($class), static::$sources);
    }

    /**
     * Item per section untuk $user, sudah diurutkan (urutan, modul, id). Satu query per sumber.
     *
     * @param  Collection<int, CourseSection>  $sections
     * @return array<string, list<array<string, mixed>>> section_id => item (dengan kunci `modul`)
     */
    public function forSections(Course $course, Collection $sections, User $user): array
    {
        $bySection = array_fill_keys($sections->pluck('id')->all(), []);

        if ($sections->isEmpty()) {
            return $bySection;
        }

        foreach ($this->sources() as $modul => $source) {
            foreach ($source->itemsFor($course, $sections, $user) as $item) {
                if (array_key_exists($item['section_id'], $bySection)) {
                    $bySection[$item['section_id']][] = ['modul' => $modul, ...$item];
                }
            }
        }

        foreach ($bySection as $id => $items) {
            usort($items, fn (array $a, array $b) => [$a['urutan'], $a['modul'], $a['id']] <=> [$b['urutan'], $b['modul'], $b['id']]);
            $bySection[$id] = $items;
        }

        return $bySection;
    }

    /**
     * Jalankan $callback dengan urutan berikutnya di section (paling bawah), di dalam transaksi yang
     * mengunci section. Dipakai modul hilir saat membuat item baru.
     *
     * @template T
     *
     * @param  Closure(int): T  $callback
     * @return T
     */
    public function append(CourseSection $section, Closure $callback): mixed
    {
        return DB::transaction(function () use ($section, $callback) {
            $this->lock($section);

            $max = 0;

            foreach ($this->sources() as $source) {
                $max = max($max, 0, ...array_values($source->positions($section)));
            }

            return $callback($max + 1);
        });
    }

    /**
     * Geser item satu langkah ('naik' atau 'turun') di antara semua item section (lintas modul).
     * Urutan dinormalkan menjadi 1..n. Tidak berbuat apa-apa bila sudah paling atas/bawah.
     */
    public function move(CourseSection $section, string $modul, string $id, string $direction): void
    {
        $sources = $this->sources();

        if (! isset($sources[$modul])) {
            throw new InvalidArgumentException("Sumber item section [{$modul}] tidak terdaftar.");
        }

        DB::transaction(function () use ($section, $sources, $modul, $id, $direction) {
            $this->lock($section);

            /** @var list<array{modul: string, id: string, urutan: int}> $items */
            $items = [];

            foreach ($sources as $name => $source) {
                foreach ($source->positions($section) as $itemId => $urutan) {
                    $items[] = ['modul' => $name, 'id' => (string) $itemId, 'urutan' => $urutan];
                }
            }

            usort($items, fn (array $a, array $b) => [$a['urutan'], $a['modul'], $a['id']] <=> [$b['urutan'], $b['modul'], $b['id']]);

            $index = null;

            foreach ($items as $i => $item) {
                if ($item['modul'] === $modul && $item['id'] === $id) {
                    $index = $i;
                }
            }

            if ($index === null) {
                return;
            }

            $target = $direction === 'naik' ? $index - 1 : $index + 1;

            if ($target >= 0 && $target < count($items)) {
                [$items[$index], $items[$target]] = [$items[$target], $items[$index]];
            }

            /** @var array<string, array<string, int>> $changed */
            $changed = [];

            foreach ($items as $position => $item) {
                if ($item['urutan'] !== $position + 1) {
                    $changed[$item['modul']][$item['id']] = $position + 1;
                }
            }

            foreach ($changed as $name => $positions) {
                $sources[$name]->reposition($section, $positions);
            }
        });
    }

    protected function lock(CourseSection $section): void
    {
        CourseSection::query()->whereKey($section->id)->lockForUpdate()->first(['id']);
    }
}
