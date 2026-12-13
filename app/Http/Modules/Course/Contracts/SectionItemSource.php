<?php

namespace App\Http\Modules\Course\Contracts;

use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Models\CourseSection;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Sumber "item" di dalam section (materi, tugas, …) yang didaftarkan modul hilir lewat
 * SectionItemService::register(). Course tidak mengenal modul hilir; ia hanya menggabungkan item
 * dari semua sumber dan mengurutkannya bersama lewat kolom `urutan` (satu ruang urutan per section).
 */
interface SectionItemSource
{
    /**
     * Item yang boleh dilihat $user pada $sections (sudah disaring sesuai aturan modul), dalam satu
     * query untuk semua section (tanpa N+1). Setiap item minimal berisi id, section_id, dan urutan;
     * kunci lain diteruskan apa adanya ke komponen slot `SectionItem` milik modul.
     *
     * @param  Collection<int, CourseSection>  $sections
     * @return iterable<array<string, mixed>&array{id: string, section_id: string, urutan: int}>
     */
    public function itemsFor(Course $course, Collection $sections, User $user): iterable;

    /**
     * Urutan semua item aktif (belum dihapus, termasuk yang belum terbit) di section: id => urutan.
     *
     * @return array<string, int>
     */
    public function positions(CourseSection $section): array;

    /**
     * Simpan urutan baru (id => urutan) untuk item milik sumber ini di section.
     *
     * @param  array<string, int>  $positions
     */
    public function reposition(CourseSection $section, array $positions): void;
}
