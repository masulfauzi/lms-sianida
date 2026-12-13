<?php

namespace App\Http\Modules\Tugas\Tests\Feature;

use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Models\CourseMember;
use App\Http\Modules\Course\Models\CourseSection;
use App\Http\Modules\Tugas\Enums\CaraKumpul;
use App\Http\Modules\Tugas\Enums\SubmissionStatus;
use App\Http\Modules\Tugas\Models\Assignment;
use App\Http\Modules\Tugas\Models\Submission;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Penilaian (batas nilai, luring, umpan balik), tracking per tugas, dan rekap course.
 */
class GradingTest extends TugasTestCase
{
    protected User $guru;

    /** @var list<User> */
    protected array $siswa;

    protected Course $course;

    protected CourseSection $section;

    protected function setUp(): void
    {
        parent::setUp();

        $this->guru = $this->guru();
        $this->siswa = [$this->siswa(['name' => 'Ani']), $this->siswa(['name' => 'Budi']), $this->siswa(['name' => 'Citra']), $this->siswa(['name' => 'Dodi']), $this->siswa(['name' => 'Eka'])];
        $this->course = $this->course($this->guru, $this->siswa);
        $this->section = $this->section($this->course);
    }

    protected function gradeUrl(Assignment $assignment, User $siswa): string
    {
        return route('tugas.nilai', ['assignment' => $assignment, 'siswa' => $siswa]);
    }

    public function test_grade_bounds_and_decimals(): void
    {
        $assignment = $this->assignment($this->section, ['nilai_maks' => 50]);
        $url = $this->gradeUrl($assignment, $this->siswa[0]);
        $this->actingAs($this->guru);

        foreach ([-1, 50.01, 51, 'abc', 12.345, null] as $invalid) {
            $this->put($url, ['nilai' => $invalid])->assertSessionHasErrors('nilai');
        }
        $this->assertSame(0, Submission::query()->count());

        $this->put($url, ['nilai' => 0])->assertSessionHasNoErrors();
        $this->assertSame('0.00', Submission::query()->firstOrFail()->nilai);
        $this->put($url, ['nilai' => 50])->assertSessionHasNoErrors();
        $this->put($url, ['nilai' => '42.75', 'umpan_balik' => 'Rapi'])->assertSessionHasNoErrors();

        $row = Submission::query()->firstOrFail();
        $this->assertSame('42.75', $row->nilai);
        $this->assertSame('Rapi', $row->umpan_balik);
        $this->assertSame(SubmissionStatus::Dinilai, $row->status);
        $this->assertSame($this->guru->id, $row->dinilai_oleh);
        $this->assertSame(self::NOW, $row->dinilai_pada?->format('Y-m-d H:i:s'));
        $this->assertSame(1, Submission::query()->count());
    }

    public function test_grading_siswa_without_submission_and_luring_creates_row(): void
    {
        $luring = $this->assignment($this->section, ['cara_kumpul' => CaraKumpul::Luring, 'tenggat' => now()->subDay()]);
        $online = $this->assignment($this->section, ['tenggat' => now()->subDay()]);
        $admin = $this->admin();

        $this->actingAs($this->guru)->put($this->gradeUrl($luring, $this->siswa[0]), ['nilai' => 88])->assertSessionHasNoErrors();
        $this->actingAs($admin)->put($this->gradeUrl($online, $this->siswa[1]), ['nilai' => 0, 'umpan_balik' => 'Tidak mengumpulkan'])->assertSessionHasNoErrors();

        $luringRow = Submission::query()->where('assignment_id', $luring->id)->firstOrFail();
        $this->assertSame(SubmissionStatus::Dinilai, $luringRow->status);
        $this->assertNull($luringRow->dikumpulkan_pada);
        $this->assertFalse($luringRow->terlambat);

        $onlineRow = Submission::query()->where('assignment_id', $online->id)->firstOrFail();
        $this->assertSame($admin->id, $onlineRow->dinilai_oleh);

        // Siswa melihat nilai luring di halaman tugas.
        $this->actingAs($this->siswa[0])->get(route('tugas.show', $luring))
            ->assertInertia(fn ($page) => $page->where('submission.nilai', '88.00')->where('can.submit', false));
    }

    public function test_feedback_is_trimmed_and_limited(): void
    {
        $assignment = $this->assignment($this->section);
        $this->actingAs($this->guru)
            ->put($this->gradeUrl($assignment, $this->siswa[0]), ['nilai' => 10, 'umpan_balik' => str_repeat('a', 5001)])
            ->assertSessionHasErrors('umpan_balik');
    }

    public function test_nilai_maks_cannot_drop_below_given_grades(): void
    {
        $assignment = $this->assignment($this->section, ['nilai_maks' => 100]);
        $this->actingAs($this->guru)->put($this->gradeUrl($assignment, $this->siswa[0]), ['nilai' => 90])->assertSessionHasNoErrors();

        $data = ['judul' => $assignment->judul, 'cara_kumpul' => 'teks', 'tenggat' => now()->addDay()->toIso8601String()];
        $this->put(route('tugas.update', $assignment), [...$data, 'nilai_maks' => 80])->assertSessionHasErrors('nilai_maks');
        $this->put(route('tugas.update', $assignment), [...$data, 'nilai_maks' => 90])->assertSessionHasNoErrors();
        $this->assertSame(90, $assignment->fresh()?->nilai_maks);
    }

    public function test_tracking_counts_every_status_with_constant_queries(): void
    {
        $assignment = $this->assignment($this->section, ['tenggat' => now()->addHour(), 'boleh_terlambat' => true]);
        [$ani, $budi, $citra, $dodi, $eka] = $this->siswa;

        $this->submit($assignment, $budi);                       // dikumpulkan
        $this->submit($assignment, $citra);                      // dinilai
        $this->submit($assignment, $dodi);                       // dikembalikan
        $this->submit($assignment, $ani, 'draf', [], false);     // belum (draf)
        $this->actingAs($this->guru)->put($this->gradeUrl($assignment, $citra), ['nilai' => 70]);
        $this->actingAs($this->guru)->patch(route('tugas.kembalikan', ['assignment' => $assignment, 'siswa' => $dodi]), ['umpan_balik' => 'Revisi']);
        $this->travel(2)->hours();
        $this->submit($assignment, $eka);                        // terlambat

        // Siswa yang dikeluarkan dan bukan anggota tidak dihitung.
        $removed = $this->siswa();
        CourseMember::factory()->for($this->course)->create(['user_id' => $removed->id])->delete();
        $this->submit($assignment, $removed, 'x');

        $this->actingAs($this->guru)->get(route('tugas.tracking', $assignment))->assertOk(); // pemanasan cache
        DB::enableQueryLog();
        $response = $this->actingAs($this->guru)->get(route('tugas.tracking', $assignment));
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $response->assertOk()->assertInertia(fn ($page) => $page
            ->component('Tugas::Tracking')
            ->where('counts', ['siswa' => 5, 'belum' => 1, 'dikumpulkan' => 1, 'terlambat' => 1, 'dikembalikan' => 1, 'dinilai' => 1])
            ->has('rows', 5)
            ->where('rows.0.name', 'Ani')
            ->where('rows.0.status', 'belum')
            ->where('rows.4.status', 'terlambat')
            ->where('rows.2.nilai', '70.00'));

        // Tambah 10 siswa lagi dengan jawaban: jumlah query tetap.
        foreach (range(1, 10) as $i) {
            $s = $this->siswa();
            CourseMember::factory()->for($this->course)->create(['user_id' => $s->id]);
            $this->submit($assignment, $s);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->guru)->get(route('tugas.tracking', $assignment))->assertOk()
            ->assertInertia(fn ($page) => $page->where('counts.siswa', 15)->where('counts.terlambat', 11));
        $this->assertSame($queries, count(DB::getQueryLog()));
        DB::disableQueryLog();
    }

    public function test_submission_page_shows_full_answer_to_grader(): void
    {
        $assignment = $this->fileAssignment($this->section);
        $this->submit($assignment, $this->siswa[0], null, [$this->pdf('jawab.pdf')]);

        $this->actingAs($this->guru)->get(route('tugas.jawaban.show', ['assignment' => $assignment, 'siswa' => $this->siswa[0]]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Tugas::Submission')
                ->where('siswa.id', $this->siswa[0]->id)
                ->where('submission.status', 'dikumpulkan')
                ->where('submission.lampiran.0.nama_asli', 'jawab.pdf')
                ->missing('submission.lampiran.0.path'));

        // Siswa tanpa jawaban: halaman tetap bisa dibuka untuk dinilai.
        $this->actingAs($this->guru)->get(route('tugas.jawaban.show', ['assignment' => $assignment, 'siswa' => $this->siswa[1]]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('submission', null));
    }

    public function test_recap_lists_siswa_by_assignment_with_constant_queries(): void
    {
        $a1 = $this->assignment($this->section, ['urutan' => 1, 'nilai_maks' => 100]);
        $a2 = $this->assignment($this->section, ['urutan' => 2, 'nilai_maks' => 50, 'cara_kumpul' => CaraKumpul::Luring]);
        $draft = $this->assignment($this->section, ['urutan' => 3, 'terbit' => false]);
        $this->submit($a1, $this->siswa[0]);
        $this->actingAs($this->guru)->put($this->gradeUrl($a1, $this->siswa[0]), ['nilai' => 80]);
        $this->actingAs($this->guru)->put($this->gradeUrl($a2, $this->siswa[0]), ['nilai' => 25]);
        $this->submit($a1, $this->siswa[1]);

        $this->actingAs($this->guru)->get(route('tugas.rekap', $this->course))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Tugas::Recap')
                ->where('total_terbit', 2)
                ->has('assignments', 3)
                ->where('assignments.0.id', $a1->id)
                ->where('assignments.2.id', $draft->id)
                ->where('assignments.2.terbit', false)
                ->has('rows', 5)
                ->where("rows.0.cells.{$a1->id}", ['status' => 'dinilai', 'nilai' => '80.00'])
                ->where("rows.0.cells.{$a2->id}", ['status' => 'dinilai', 'nilai' => '25.00'])
                ->where('rows.0.selesai', 2)
                ->where('rows.0.rata_rata', 65) // (80% + 50%) / 2
                ->where("rows.1.cells.{$a1->id}", ['status' => 'dikumpulkan', 'nilai' => null])
                ->where('rows.1.rata_rata', null)
                ->where('rows.2.cells', []));

        DB::enableQueryLog();
        $this->get(route('tugas.rekap', $this->course))->assertOk();
        $before = count(DB::getQueryLog());
        foreach (range(1, 5) as $i) {
            $this->assignment($this->section, ['urutan' => 10 + $i]);
        }
        $this->submit($a1, $this->siswa[2]);
        DB::flushQueryLog();
        $this->actingAs($this->guru)->get(route('tugas.rekap', $this->course))->assertOk();
        $this->assertSame($before, count(DB::getQueryLog()));
        DB::disableQueryLog();
    }

    public function test_siswa_cannot_open_recap_or_tracking(): void
    {
        $assignment = $this->assignment($this->section);
        $this->actingAs($this->siswa[0]);

        $this->get(route('tugas.rekap', $this->course))->assertForbidden();
        $this->get(route('tugas.tracking', $assignment))->assertForbidden();
    }
}
