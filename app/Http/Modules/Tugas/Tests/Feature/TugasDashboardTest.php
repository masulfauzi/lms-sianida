<?php

namespace App\Http\Modules\Tugas\Tests\Feature;

use App\Http\Modules\Tugas\Enums\CaraKumpul;
use Illuminate\Support\Collection;

/**
 * Slot dashboard: tenggat terdekat (siswa) dan jawaban menunggu dinilai (guru/admin).
 */
class TugasDashboardTest extends TugasTestCase
{
    public function test_siswa_sees_upcoming_deadlines_and_returned_work(): void
    {
        $guru = $this->guru();
        $siswa = $this->siswa();
        $section = $this->section($this->course($guru, [$siswa]));

        $soon = $this->assignment($section, ['judul' => 'Segera', 'tenggat' => now()->addHours(3)]);
        $this->assignment($section, ['judul' => 'Minggu depan', 'tenggat' => now()->addWeek()]);
        $this->assignment($section, ['judul' => 'Lewat', 'tenggat' => now()->subDay()]);
        $this->assignment($section, ['judul' => 'Terlambat boleh', 'tenggat' => now()->subDay(), 'boleh_terlambat' => true, 'batas_terlambat' => now()->addDay()]);
        $this->assignment($section, ['judul' => 'Draf', 'terbit' => false]);
        $this->assignment($section, ['judul' => 'Belum dibuka', 'dibuka_pada' => now()->addDay(), 'tenggat' => now()->addDays(2)]);
        $this->assignment($section, ['judul' => 'Luring', 'cara_kumpul' => CaraKumpul::Luring]);
        $done = $this->assignment($section, ['judul' => 'Sudah', 'tenggat' => now()->addDay()]);
        $this->submit($done, $siswa);
        $returned = $this->assignment($section, ['judul' => 'Revisi']);
        $this->submit($returned, $siswa, 'x');
        $returned->forceFill(['tenggat' => now()->subWeek()])->save(); // dikembalikan tetap bisa direvisi
        $this->actingAs($guru)->patch(route('tugas.kembalikan', ['assignment' => $returned, 'siswa' => $siswa]), ['umpan_balik' => 'Ulang']);

        // Course lain yang tidak diikuti.
        $this->assignment($this->section($this->course($guru)), ['judul' => 'Asing']);

        $this->actingAs($siswa)->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('tugasDashboard.menunggu', null)
                ->where('tugasDashboard.tenggat', fn (Collection $items) => $items->pluck('judul')->all() === ['Revisi', 'Terlambat boleh', 'Segera', 'Minggu depan'])
                ->where('tugasDashboard.tenggat.0.revisi', true)
                ->where('tugasDashboard.tenggat.1.terlambat', true)
                ->where('tugasDashboard.tenggat.2.id', $soon->id));

        // Prop hanya dihitung di dashboard.
        $this->actingAs($siswa)->get(route('course.index'))
            ->assertInertia(fn ($page) => $page->where('tugasDashboard', null));
    }

    public function test_guru_and_admin_see_submissions_waiting_for_grading(): void
    {
        $guru = $this->guru();
        [$a, $b, $c] = [$this->siswa(), $this->siswa(), $this->siswa()];
        $section = $this->section($this->course($guru, [$a, $b, $c]));
        $one = $this->assignment($section, ['judul' => 'Satu']);
        $two = $this->assignment($section, ['judul' => 'Dua']);
        $this->submit($one, $a);
        $this->submit($two, $a);
        $this->submit($two, $b);
        $this->submit($two, $c, 'draf', [], false); // draf tidak dihitung
        $this->actingAs($guru)->put(route('tugas.nilai', ['assignment' => $one, 'siswa' => $a]), ['nilai' => 90]);

        // Guru course lain tidak melihatnya.
        $other = $this->guru();
        $this->course($other);

        $expected = fn ($page) => $page
            ->where('tugasDashboard.tenggat', null)
            ->where('tugasDashboard.menunggu.total', 2)
            ->has('tugasDashboard.menunggu.items', 1)
            ->where('tugasDashboard.menunggu.items.0.judul', 'Dua')
            ->where('tugasDashboard.menunggu.items.0.menunggu', 2);

        $this->actingAs($guru)->get(route('dashboard'))->assertInertia($expected);
        $this->actingAs($this->admin())->get(route('dashboard'))->assertInertia($expected);
        $this->actingAs($other)->get(route('dashboard'))
            ->assertInertia(fn ($page) => $page->where('tugasDashboard.menunggu', ['total' => 0, 'items' => []]));
    }
}
