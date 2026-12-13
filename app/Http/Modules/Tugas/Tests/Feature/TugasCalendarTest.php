<?php

namespace App\Http\Modules\Tugas\Tests\Feature;

use App\Http\Modules\Course\Enums\CourseStatus;
use App\Http\Modules\Course\Enums\MemberRole;
use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Models\CourseMember;
use App\Http\Modules\Periode\Models\TahunAjaran;
use App\Http\Modules\Tugas\Enums\CaraKumpul;
use App\Http\Modules\Tugas\Enums\SubmissionStatus;
use App\Http\Modules\Tugas\Models\Assignment;
use App\Http\Modules\Tugas\Models\Submission;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/**
 * Tenggat tugas di Kalender (docs/RENCANA-FITUR-2.md Tahap C): aturan tampil per peran dan periode aktif
 * sama dengan halaman course/tugas, status siswa, jumlah menunggu dinilai, dan jumlah query tetap.
 * Waktu tetap 2026-12-10 10:00 UTC (TugasTestCase); rentang bawaan Desember 2026 (WIB).
 */
class TugasCalendarTest extends TugasTestCase
{
    /**
     * @param  array<string, string>  $range
     * @return TestResponse<JsonResponse>
     */
    protected function events(User $user, array $range = ['mulai' => '2026-12-01', 'sampai' => '2027-01-01'], ?TahunAjaran $periode = null): TestResponse
    {
        $request = $periode === null ? $this->actingAs($user) : $this->actingInPeriode($user, $periode);

        return $request->getJson(route('kalender.kejadian', $range))->assertOk();
    }

    /**
     * @param  TestResponse<JsonResponse>  $response
     * @return list<array<string, mixed>>
     */
    protected function items(TestResponse $response): array
    {
        /** @var list<array<string, mixed>> */
        return $response->json('events');
    }

    /**
     * @param  TestResponse<JsonResponse>  $response
     * @return list<string>
     */
    protected function titles(TestResponse $response): array
    {
        /** @var list<string> $titles */
        $titles = array_column($this->items($response), 'judul');
        sort($titles);

        return $titles;
    }

    public function test_siswa_sees_only_assignments_visible_on_the_course_page(): void
    {
        $guru = $this->guru();
        $siswa = $this->siswa();
        $course = $this->course($guru, [$siswa], attributes: ['nama' => 'Matematika']);
        $section = $this->section($course);

        $this->assignment($section, ['judul' => 'Terlihat']);
        $this->assignment($section, ['judul' => 'Dibuka lalu', 'dibuka_pada' => now()->subDay()]);
        $this->assignment($section, ['judul' => 'Luring', 'cara_kumpul' => CaraKumpul::Luring]);
        $this->assignment($section, ['judul' => 'Draf', 'terbit' => false]);
        $this->assignment($section, ['judul' => 'Belum dibuka', 'dibuka_pada' => now()->addHour()]);
        $this->assignment($section, ['judul' => 'Tanpa tenggat', 'tenggat' => null]);
        $this->assignment($section, ['judul' => 'Bulan depan', 'tenggat' => now()->addMonth()]);
        $this->assignment($section, ['judul' => 'Terhapus'])->delete();
        $this->assignment($this->section($course, ['tampil' => false]), ['judul' => 'Section tersembunyi']);
        $this->assignment($this->section($course, ['tampil_mulai' => now()->addDay()]), ['judul' => 'Section belum dibuka']);
        $deletedSection = $this->section($course);
        $this->assignment($deletedSection, ['judul' => 'Section terhapus']);
        $deletedSection->delete();

        // Course draft, periode lama, dan course yang tidak diikuti.
        $this->assignment($this->section($this->course($guru, [$siswa], status: CourseStatus::Draft)), ['judul' => 'Course draft']);
        $this->assignment($this->section($this->course($guru, [$siswa], $this->lama)), ['judul' => 'Periode lama', 'tenggat' => now()->subYear()->addDays(2)]);
        $this->assignment($this->section($this->course($guru, [$siswa], $this->lama)), ['judul' => 'Periode lama Desember']);
        $this->assignment($this->section($this->course($this->guru(), [$this->siswa()])), ['judul' => 'Bukan anggota']);

        // Dikeluarkan dari course: tidak terlihat lagi.
        $removedFrom = $this->course($guru, [$siswa]);
        $this->assignment($this->section($removedFrom), ['judul' => 'Sudah dikeluarkan']);
        CourseMember::query()->where('course_id', $removedFrom->id)->where('user_id', $siswa->id)->sole()->delete();

        // Course terhapus.
        $deletedCourse = $this->course($guru, [$siswa]);
        $this->assignment($this->section($deletedCourse), ['judul' => 'Course terhapus']);
        $deletedCourse->delete();

        $response = $this->events($siswa);
        $this->assertSame(['Dibuka lalu', 'Luring', 'Terlihat'], $this->titles($response));

        $event = collect($this->items($response))->firstWhere('judul', 'Terlihat');
        $assignment = Assignment::query()->where('judul', 'Terlihat')->sole();
        $this->assertSame('tugas:'.$assignment->id, $event['id']);
        $this->assertSame('tenggat', $event['jenis']);
        $this->assertSame(route('tugas.show', $assignment, absolute: false), $event['url']);
        $this->assertSame('Matematika', $event['course']);
        $this->assertSame($course->id, $event['course_id']);
        $this->assertSame('2026-12-12T10:00:00+00:00', $event['waktu']);
        $this->assertSame('2026-12-12T17:00:00', $event['mulai']);
        $this->assertFalse($event['draf']);
        $this->assertNull($event['menunggu']);

        // Periode di sesi diabaikan untuk siswa (selalu default).
        $this->assertSame(['Dibuka lalu', 'Luring', 'Terlihat'], $this->titles($this->events($siswa, periode: $this->lama)));

        // Halaman tugas setiap kejadian memang boleh dibuka siswa.
        foreach ($response->json('events') as $item) {
            $this->actingAs($siswa)->get($item['url'])->assertOk();
        }
    }

    public function test_siswa_sees_own_submission_status(): void
    {
        $siswa = $this->siswa();
        $other = $this->siswa();
        $section = $this->section($this->course($this->guru(), [$siswa, $other]));

        $belum = $this->assignment($section, ['judul' => 'Belum']);
        $draf = $this->assignment($section, ['judul' => 'Draf jawaban']);
        $sudah = $this->assignment($section, ['judul' => 'Sudah']);
        $telat = $this->assignment($section, ['judul' => 'Terlambat', 'tenggat' => now()->subDay(), 'boleh_terlambat' => true]);
        $dinilai = $this->assignment($section, ['judul' => 'Dinilai']);
        $kembali = $this->assignment($section, ['judul' => 'Dikembalikan']);

        Submission::factory()->create(['assignment_id' => $draf->id, 'siswa_id' => $siswa->id, 'status' => SubmissionStatus::Belum, 'dikumpulkan_pada' => null, 'pertama_dikumpulkan_pada' => null]);
        Submission::factory()->create(['assignment_id' => $sudah->id, 'siswa_id' => $siswa->id]);
        Submission::factory()->create(['assignment_id' => $telat->id, 'siswa_id' => $siswa->id, 'terlambat' => true]);
        Submission::factory()->create(['assignment_id' => $dinilai->id, 'siswa_id' => $siswa->id, 'status' => SubmissionStatus::Dinilai, 'nilai' => '90.00']);
        Submission::factory()->create(['assignment_id' => $kembali->id, 'siswa_id' => $siswa->id, 'status' => SubmissionStatus::Dikembalikan]);
        // Jawaban siswa lain tidak memengaruhi status.
        Submission::factory()->create(['assignment_id' => $belum->id, 'siswa_id' => $other->id, 'status' => SubmissionStatus::Dinilai]);

        $status = collect($this->items($this->events($siswa)))->mapWithKeys(fn ($e) => [$e['judul'] => [$e['status'], $e['status_label']]])->all();
        ksort($status);

        $this->assertSame([
            'Belum' => ['belum', 'Belum dikumpulkan'],
            'Dikembalikan' => ['dikembalikan', 'Dikembalikan untuk revisi'],
            'Dinilai' => ['dinilai', 'Dinilai'],
            'Draf jawaban' => ['belum', 'Belum dikumpulkan'],
            'Sudah' => ['dikumpulkan', 'Sudah dikumpulkan'],
            'Terlambat' => ['terlambat', 'Dikumpulkan terlambat'],
        ], $status);
    }

    public function test_guru_sees_own_courses_in_session_period_including_drafts_with_pending_counts(): void
    {
        $guru = $this->guru();
        [$a, $b, $c] = [$this->siswa(), $this->siswa(), $this->siswa()];
        $course = $this->course($guru, [$a, $b, $c], status: CourseStatus::Draft);
        $section = $this->section($course, ['tampil' => false]);

        $draft = $this->assignment($section, ['judul' => 'Draf', 'terbit' => false, 'dibuka_pada' => now()->addDay()]);
        $published = $this->assignment($this->section($course), ['judul' => 'Terbit']);
        $this->assignment($section, ['judul' => 'Tanpa tenggat', 'tenggat' => null]);

        Submission::factory()->create(['assignment_id' => $published->id, 'siswa_id' => $a->id]);
        Submission::factory()->create(['assignment_id' => $published->id, 'siswa_id' => $b->id, 'terlambat' => true]);
        Submission::factory()->create(['assignment_id' => $published->id, 'siswa_id' => $c->id, 'status' => SubmissionStatus::Dinilai]);
        // Siswa yang sudah dikeluarkan tidak dihitung.
        $removed = $this->siswa();
        CourseMember::factory()->create(['course_id' => $course->id, 'user_id' => $removed->id, 'peran' => 'siswa'])->delete();
        Submission::factory()->create(['assignment_id' => $published->id, 'siswa_id' => $removed->id]);
        // Draf jawaban dan dikembalikan tidak dihitung.
        Submission::factory()->create(['assignment_id' => $draft->id, 'siswa_id' => $a->id, 'status' => SubmissionStatus::Belum]);
        Submission::factory()->create(['assignment_id' => $draft->id, 'siswa_id' => $b->id, 'status' => SubmissionStatus::Dikembalikan]);

        // Course guru lain dan course periode lama milik guru ini.
        $this->assignment($this->section($this->course($this->guru())), ['judul' => 'Guru lain']);
        $this->assignment($this->section($this->course($guru, periode: $this->lama)), ['judul' => 'Periode lama']);

        $events = collect($this->items($this->events($guru)))->keyBy('judul');

        $this->assertSame(['Draf', 'Terbit'], $events->keys()->sort()->values()->all());
        $this->assertTrue($events['Draf']['draf']);
        $this->assertFalse($events['Terbit']['draf']);
        $this->assertSame(0, $events['Draf']['menunggu']);
        $this->assertSame(2, $events['Terbit']['menunggu']);
        $this->assertNull($events['Terbit']['status']);
        $this->assertSame('tugas:'.$draft->id, $events['Draf']['id']);

        // Pindah ke periode lama: hanya course periode lama.
        $this->assertSame([], $this->titles($this->events($this->guru(), periode: $this->lama)));
        $this->assertSame(['Periode lama'], $this->titles($this->events($guru, periode: $this->lama)));
    }

    public function test_admin_sees_all_courses_in_session_period(): void
    {
        $admin = $this->admin();
        $this->assignment($this->section($this->course($this->guru())), ['judul' => 'Course A']);
        $this->assignment($this->section($this->course($this->guru(), status: CourseStatus::Draft)), ['judul' => 'Course draft', 'terbit' => false]);
        $this->assignment($this->section($this->course($this->guru(), periode: $this->lama)), ['judul' => 'Periode lama']);

        $this->assertSame(['Course A', 'Course draft'], $this->titles($this->events($admin)));
        $this->assertSame(['Periode lama'], $this->titles($this->events($admin, periode: $this->lama)));
    }

    public function test_range_filters_assignments_by_deadline_in_jakarta_time(): void
    {
        $siswa = $this->siswa();
        $section = $this->section($this->course($this->guru(), [$siswa]));
        $this->assignment($section, ['judul' => 'Malam 31 Des', 'tenggat' => '2026-12-31 16:59:00']); // 23.59 WIB
        $this->assignment($section, ['judul' => '1 Januari', 'tenggat' => '2026-12-31 17:00:00']);    // 00.00 WIB
        $this->assignment($section, ['judul' => 'Januari', 'tenggat' => '2027-01-20 03:00:00']);

        $this->assertSame(['Malam 31 Des'], $this->titles($this->events($siswa)));
        $this->assertSame(['1 Januari', 'Januari'], $this->titles($this->events($siswa, ['mulai' => '2027-01-01', 'sampai' => '2027-02-01'])));
        $this->assertSame([], $this->titles($this->events($siswa, ['mulai' => '2027-02-01', 'sampai' => '2027-03-01'])));
    }

    public function test_query_count_does_not_grow_with_courses_and_assignments(): void
    {
        $guru = $this->guru();
        $siswa = $this->siswa();

        $seed = function (int $courses, int $perCourse) use ($guru, $siswa): void {
            for ($i = 0; $i < $courses; $i++) {
                $others = [$this->siswa(), $this->siswa()];
                $section = $this->section($this->course($guru, [$siswa, ...$others]));

                for ($j = 0; $j < $perCourse; $j++) {
                    $assignment = $this->assignment($section, ['tenggat' => now()->addDays($j + 1)]);
                    Submission::factory()->create(['assignment_id' => $assignment->id, 'siswa_id' => $siswa->id]);
                    Submission::factory()->create(['assignment_id' => $assignment->id, 'siswa_id' => $others[0]->id, 'status' => SubmissionStatus::Dinilai]);
                }
            }
        };

        $count = function (User $user): int {
            $this->actingAs($user);
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson(route('kalender.kejadian', ['mulai' => '2026-12-01', 'sampai' => '2027-01-01']))->assertOk();
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $queries;
        };

        $seed(1, 1);
        // Panggilan pertama memanaskan cache permission; yang dibandingkan panggilan kedua.
        $count($guru);
        $count($siswa);
        $guruSmall = $count($guru);
        $siswaSmall = $count($siswa);
        $this->assertCount(1, $this->events($siswa)->json('events'));

        $seed(4, 3);
        $this->assertCount(13, $this->events($siswa)->json('events'));
        $this->assertSame(13, array_sum(array_column($this->events($guru)->json('events'), 'menunggu')));
        $this->assertSame($guruSmall, $count($guru));
        $this->assertSame($siswaSmall, $count($siswa));
    }

    public function test_course_colour_is_stable_for_every_role(): void
    {
        $guru = $this->guru();
        $siswa = $this->siswa();
        $course = $this->course($guru, [$siswa]);
        $this->assignment($this->section($course));

        $colours = [
            $this->events($guru)->json('events.0.warna'),
            $this->events($siswa)->json('events.0.warna'),
            $this->events($this->admin())->json('events.0.warna'),
        ];

        $this->assertCount(1, array_unique($colours));
        $this->assertIsInt($colours[0]);
    }

    public function test_assignment_without_course_access_never_leaks(): void
    {
        // Guru yang menjadi anggota siswa di course lain melihat tugas itu dengan aturan siswa.
        $guru = $this->guru();
        $course = Course::factory()->inPeriode($this->default)->status(CourseStatus::Terbit)
            ->withMember($this->guru(), MemberRole::Guru)
            ->withMember($guru, MemberRole::Siswa)
            ->create();
        $section = $this->section($course);
        $this->assignment($section, ['judul' => 'Terbit']);
        $this->assignment($section, ['judul' => 'Draf', 'terbit' => false]);

        $events = $this->events($guru)->json('events');
        $this->assertSame(['Terbit'], array_column($events, 'judul'));
        $this->assertNull($events[0]['menunggu']);
    }
}
