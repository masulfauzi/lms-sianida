<?php

namespace App\Http\Modules\Tugas\Tests\Feature;

use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Models\CourseSection;
use App\Http\Modules\Tugas\Enums\SubmissionStatus;
use App\Http\Modules\Tugas\Models\Assignment;
use App\Http\Modules\Tugas\Models\Submission;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Status terlambat dari `pertama_dikumpulkan_pada` (docs/RENCANA-FITUR-2.md, Tahap A): revisi dan
 * kumpul ulang tidak mengubahnya, perubahan tenggat menghitung ulang, dan backfill migration.
 */
class LateStatusTest extends TugasTestCase
{
    protected User $guru;

    protected User $siswa;

    protected User $other;

    protected Course $course;

    protected CourseSection $section;

    protected function setUp(): void
    {
        parent::setUp();

        $this->guru = $this->guru();
        $this->siswa = $this->siswa();
        $this->other = $this->siswa();
        $this->course = $this->course($this->guru, [$this->siswa, $this->other]);
        $this->section = $this->section($this->course);
    }

    protected function row(Assignment $assignment, ?User $siswa = null): Submission
    {
        return Submission::query()->where('assignment_id', $assignment->id)->where('siswa_id', ($siswa ?? $this->siswa)->id)->firstOrFail();
    }

    protected function kumpul(Assignment $assignment, string $text = 'Jawaban'): void
    {
        $this->actingAs($this->siswa)
            ->post(route('tugas.jawaban.simpan', $assignment), ['kumpul' => true, 'jawaban_teks' => $text])
            ->assertSessionHasNoErrors();
    }

    protected function returnIt(Assignment $assignment): void
    {
        $this->actingAs($this->guru)
            ->patch(route('tugas.kembalikan', ['assignment' => $assignment, 'siswa' => $this->siswa]), ['umpan_balik' => 'Perbaiki'])
            ->assertSessionHasNoErrors();
    }

    protected function setTenggat(Assignment $assignment, ?CarbonInterface $tenggat): void
    {
        $this->actingAs($this->guru)->put(route('tugas.update', $assignment), [
            'judul' => $assignment->judul,
            'cara_kumpul' => 'teks',
            'nilai_maks' => 100,
            'tenggat' => $tenggat?->toIso8601String(),
            'boleh_terlambat' => $tenggat !== null,
        ])->assertSessionHasNoErrors();
    }

    public function test_first_submission_sets_pertama_dikumpulkan_pada_once(): void
    {
        $assignment = $this->assignment($this->section, ['tenggat' => now()->addDay()]);

        // Draf tidak mengisinya.
        $this->actingAs($this->siswa)->post(route('tugas.jawaban.simpan', $assignment), ['kumpul' => false, 'jawaban_teks' => 'Draf']);
        $this->assertNull($this->row($assignment)->pertama_dikumpulkan_pada);

        $this->kumpul($assignment);
        $first = now()->toImmutable();
        $this->assertTrue($this->row($assignment)->pertama_dikumpulkan_pada?->equalTo($first));

        // Kumpul ulang (masih dalam jendela): hanya dikumpulkan_pada yang berubah.
        $this->travel(2)->hours();
        $this->kumpul($assignment, 'Diperbarui');
        $row = $this->row($assignment);
        $this->assertTrue($row->pertama_dikumpulkan_pada?->equalTo($first));
        $this->assertTrue($row->dikumpulkan_pada?->equalTo(now()));
        $this->assertFalse($row->terlambat);
    }

    public function test_on_time_first_submission_then_revision_after_deadline_is_not_late(): void
    {
        $assignment = $this->assignment($this->section, ['tenggat' => now()->addHour()]);
        $this->kumpul($assignment);
        $first = now()->toImmutable();

        $this->travel(3)->days();
        $this->returnIt($assignment);
        $this->kumpul($assignment, 'Revisi');

        $row = $this->row($assignment);
        $this->assertSame(SubmissionStatus::Dikumpulkan, $row->status);
        $this->assertFalse($row->terlambat);
        $this->assertTrue($row->pertama_dikumpulkan_pada?->equalTo($first));
        $this->assertTrue($row->dikumpulkan_pada?->equalTo(now()));

        // Menghitung ulang (tenggat diubah tetapi tetap setelah pengumpulan pertama) tetap tidak terlambat.
        $this->setTenggat($assignment, $first->addMinutes(30));
        $this->assertFalse($this->row($assignment)->terlambat);
    }

    public function test_on_time_submission_resubmitted_after_deadline_within_late_window_is_not_late(): void
    {
        $assignment = $this->assignment($this->section, [
            'tenggat' => now()->addHour(), 'boleh_terlambat' => true, 'batas_terlambat' => now()->addDays(2),
        ]);
        $this->kumpul($assignment);

        $this->travel(1)->day();
        $this->kumpul($assignment, 'Diperbarui setelah tenggat');

        $this->assertFalse($this->row($assignment)->terlambat);
    }

    public function test_late_first_submission_stays_late_after_revision(): void
    {
        $assignment = $this->assignment($this->section, [
            'tenggat' => now()->subHour(), 'boleh_terlambat' => true, 'batas_terlambat' => now()->addDay(),
        ]);
        $this->kumpul($assignment);
        $this->assertTrue($this->row($assignment)->terlambat);

        $this->returnIt($assignment);
        $this->assertSame(SubmissionStatus::Dikembalikan, $this->row($assignment)->status);
        $this->assertTrue($this->row($assignment)->terlambat);

        $this->travel(1)->hour();
        $this->kumpul($assignment, 'Revisi');
        $row = $this->row($assignment);
        $this->assertTrue($row->terlambat);
        $this->assertSame('terlambat', Submission::trackingStatus($row));
    }

    public function test_extending_tenggat_clears_late_flag(): void
    {
        $assignment = $this->assignment($this->section, [
            'tenggat' => now()->subHour(), 'boleh_terlambat' => true, 'batas_terlambat' => now()->addDays(3),
        ]);
        $this->kumpul($assignment);
        $this->assertTrue($this->row($assignment)->terlambat);

        $this->setTenggat($assignment, now()->addDay());
        $this->assertFalse($this->row($assignment)->terlambat);

        $this->setTenggat($assignment, null);
        $this->assertFalse($this->row($assignment)->terlambat);
    }

    public function test_shortening_tenggat_sets_late_flag_from_first_submission_only(): void
    {
        $assignment = $this->assignment($this->section, ['tenggat' => now()->addDays(5)]);
        $other = $this->other;

        $this->kumpul($assignment); // pertama: NOW
        $this->travel(2)->days();
        $this->returnIt($assignment);
        $this->kumpul($assignment, 'Revisi'); // terakhir: NOW + 2 hari

        // Siswa lain belum mengumpulkan; ia tidak boleh ikut ditandai terlambat.
        $this->actingAs($other)->post(route('tugas.jawaban.simpan', $assignment), ['kumpul' => false, 'jawaban_teks' => 'Draf']);

        $first = Carbon::parse(self::NOW);

        // Tenggat sesudah pengumpulan pertama (tetapi sebelum revisi): tidak terlambat.
        $this->setTenggat($assignment, $first->copy()->addDay());
        $this->assertFalse($this->row($assignment)->terlambat);

        // Tenggat sebelum pengumpulan pertama: terlambat.
        $this->setTenggat($assignment, $first->copy()->subHour());
        $this->assertTrue($this->row($assignment)->terlambat);
        $this->assertFalse($this->row($assignment, $other)->terlambat);
    }

    public function test_backfill_migration_fills_pertama_dikumpulkan_pada_from_existing_rows(): void
    {
        /** @var Migration $migration */
        $migration = require base_path('app/Http/Modules/Tugas/Database/Migrations/2026_12_16_100000_add_pertama_dikumpulkan_pada_to_submissions_table.php');
        $this->assertTrue(method_exists($migration, 'up') && method_exists($migration, 'down'));
        $migration->down();
        $this->assertFalse(Schema::hasColumn('submissions', 'pertama_dikumpulkan_pada'));

        $tenggat = Carbon::parse('2026-12-01 12:00:00');
        $withDeadline = $this->assignment($this->section, ['tenggat' => $tenggat, 'boleh_terlambat' => true]);
        $noDeadline = $this->assignment($this->section, ['tenggat' => null]);

        $insert = function (Assignment $assignment, ?string $dikumpulkan, bool $terlambat, array $extra = []): string {
            $id = (string) Str::uuid7();
            DB::table('submissions')->insert([
                'id' => $id,
                'assignment_id' => $assignment->id,
                'siswa_id' => $this->siswa()->id,
                'status' => $dikumpulkan === null ? 'dinilai' : 'dikumpulkan',
                'dikumpulkan_pada' => $dikumpulkan,
                'terlambat' => $terlambat,
                'created_at' => now(),
                'updated_at' => now(),
                ...$extra,
            ]);

            return $id;
        };

        $never = $insert($withDeadline, null, false);
        $onTime = $insert($withDeadline, '2026-12-01 10:00:00', false);
        $late = $insert($withDeadline, '2026-12-02 08:00:00', true);
        $revisedAfterDeadline = $insert($withDeadline, '2026-12-05 09:00:00', false);
        $withoutTenggat = $insert($noDeadline, '2026-12-05 09:00:00', false);
        $trashed = $insert($withDeadline, '2026-12-01 11:00:00', false, ['deleted_at' => now()]);

        $migration->up();

        $value = fn (string $id) => DB::table('submissions')->where('id', $id)->value('pertama_dikumpulkan_pada');
        $this->assertNull($value($never));
        $this->assertSame('2026-12-01 10:00:00', $value($onTime));
        $this->assertSame('2026-12-02 08:00:00', $value($late));
        // Tidak terlambat tetapi dikumpulkan (ulang) setelah tenggat: perkiraan = tenggat, tetap tidak terlambat.
        $this->assertSame('2026-12-01 12:00:00', $value($revisedAfterDeadline));
        $this->assertSame('2026-12-05 09:00:00', $value($withoutTenggat));
        $this->assertSame('2026-12-01 11:00:00', $value($trashed));

        // `terlambat` tidak diubah backfill dan konsisten dengan hitung ulang berikutnya.
        $flags = DB::table('submissions')->pluck('terlambat', 'id')->map(fn ($v) => (bool) $v);
        $this->assertFalse($flags[$revisedAfterDeadline]);
        $this->assertTrue($flags[$late]);

        $this->setTenggat($withDeadline, $tenggat);
        $flags = DB::table('submissions')->pluck('terlambat', 'id')->map(fn ($v) => (bool) $v);
        $this->assertFalse($flags[$onTime]);
        $this->assertTrue($flags[$late]);
        $this->assertFalse($flags[$revisedAfterDeadline]);
        $this->assertFalse($flags[$never]);
    }
}
