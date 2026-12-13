<?php

namespace Tests\Feature\Modules;

use App\Http\Modules\Course\Contracts\CourseCopySource;
use App\Http\Modules\Course\Enums\CourseStatus;
use App\Http\Modules\Course\Enums\MemberRole;
use App\Http\Modules\Course\Jobs\CopyCourse;
use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Models\CourseMember;
use App\Http\Modules\Course\Models\CourseSection;
use App\Http\Modules\Course\Notifications\SalinanCourseNotification;
use App\Http\Modules\Course\Services\CourseCopyService;
use App\Http\Modules\Course\Support\CourseCopy;
use App\Http\Modules\Course\Tests\Feature\CourseTestCase;
use App\Http\Modules\Materi\Models\Material;
use App\Http\Modules\Materi\Models\MaterialView;
use App\Http\Modules\Periode\Models\TahunAjaran;
use App\Http\Modules\Tugas\Enums\CaraKumpul;
use App\Http\Modules\Tugas\Models\Assignment;
use App\Http\Modules\Tugas\Models\Submission;
use App\Models\Attachment;
use App\Models\User;
use App\Services\AttachmentService;
use App\Services\NotificationService;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Salin course" (docs/RENCANA-FITUR-2.md Tahap D). Di luar modul karena melibatkan Course, Materi, dan Tugas
 * yang tidak saling mengimpor (Materi/Tugas mendaftar ke CourseCopyService).
 */
class CourseCopyTest extends CourseTestCase
{
    protected const string PDF = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('lampiran');
        Storage::fake('public');
        Carbon::setTestNow('2026-12-10 10:00:00');
    }

    protected function tearDown(): void
    {
        CourseCopyService::unregister('Zgagal');
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return TestResponse<Response>
     */
    protected function copy(User $actor, Course $course, array $data = [], ?TahunAjaran $periode = null): TestResponse
    {
        return $this->actingInPeriode($actor, $periode ?? TahunAjaran::query()->findOrFail($course->tahun_ajaran_id))
            ->post(route('course.salin', $course), [
                'tahun_ajaran_id' => $this->default->id,
                'nama' => $course->nama.' (salinan)',
                ...$data,
            ]);
    }

    protected function copyOf(Course $source): Course
    {
        return Course::query()->where('disalin_dari', $source->id)->sole();
    }

    protected function wib(string $at): CarbonImmutable
    {
        return CarbonImmutable::parse($at, 'Asia/Jakarta')->utc();
    }

    protected function pdf(string $name = 'materi.pdf', string $extra = ''): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, self::PDF.$extra);
    }

    /**
     * Course lama (2025/2026) lengkap: 2 section aktif + 1 terhapus, materi (teks, berkas, tautan draf,
     * terhapus), tugas (berkas, luring), plus data siswa yang tidak boleh ikut tersalin.
     *
     * @return array{course: Course, guru: User, coguru: User, siswa: User}
     */
    protected function richCourse(?TahunAjaran $periode = null): array
    {
        $guru = $this->guru();
        $coguru = $this->guru();
        $siswa = $this->siswa();
        $course = $this->course($guru, [$siswa], $periode ?? $this->lama, attributes: ['deskripsi' => 'Deskripsi asal', 'gabung_aktif' => false]);
        CourseMember::query()->forceCreate([
            'course_id' => $course->id, 'user_id' => $coguru->id, 'peran' => MemberRole::Guru,
            'cara_masuk' => 'ditambahkan', 'bergabung_pada' => now(),
        ]);

        $s1 = CourseSection::factory()->for($course)->create(['judul' => 'Pekan 1', 'deskripsi' => 'Awal', 'urutan' => 1, 'tampil' => true, 'tampil_mulai' => null]);
        $s2 = CourseSection::factory()->for($course)->create(['judul' => 'Pekan 2', 'urutan' => 2, 'tampil' => false, 'tampil_mulai' => $this->wib('2025-08-04 07:00')]);
        CourseSection::factory()->for($course)->create(['judul' => 'Terhapus', 'urutan' => 3])->delete();

        $attachments = app(AttachmentService::class);

        $teks = Material::factory()->create(['section_id' => $s1->id, 'judul' => 'Teks', 'urutan' => 1, 'dibuat_oleh' => $coguru->id, 'diumumkan_pada' => now()]);
        $file = Material::factory()->file()->create(['section_id' => $s1->id, 'judul' => 'Berkas', 'urutan' => 3, 'isi' => '<p>Ket</p>', 'dibuat_oleh' => $guru->id]);
        $attachments->store($file, $this->pdf('bab1.pdf', 'satu'), $guru);
        $attachments->store($file, $this->pdf('bab2.pdf', 'dua'), $guru);
        Material::factory()->tautan('https://example.com/x')->draft()->create(['section_id' => $s2->id, 'judul' => 'Tautan draf', 'urutan' => 1, 'dibuat_oleh' => $guru->id]);
        Material::factory()->create(['section_id' => $s1->id, 'judul' => 'Materi terhapus', 'urutan' => 4])->delete();

        $tugas = Assignment::factory()->create([
            'section_id' => $s1->id, 'judul' => 'Tugas berkas', 'urutan' => 2, 'cara_kumpul' => CaraKumpul::File,
            'dibuka_pada' => $this->wib('2025-09-01 07:00'), 'tenggat' => $this->wib('2025-09-08 23:59'),
            'boleh_terlambat' => true, 'batas_terlambat' => $this->wib('2025-09-10 23:59'),
            'nilai_maks' => 80, 'jenis_file' => ['pdf', 'docx'], 'maks_file' => 3, 'terbit' => true,
            'diumumkan_pada' => now(), 'dibuat_oleh' => $guru->id,
        ]);
        $attachments->store($tugas, $this->pdf('soal.pdf', 'soal'), $guru);
        Assignment::factory()->create([
            'section_id' => $s2->id, 'judul' => 'Presentasi', 'urutan' => 2, 'cara_kumpul' => CaraKumpul::Luring,
            'tenggat' => null, 'terbit' => false, 'dibuat_oleh' => $guru->id,
        ]);

        // Data siswa: tidak boleh ikut.
        $submission = Submission::factory()->create(['assignment_id' => $tugas->id, 'siswa_id' => $siswa->id, 'nilai' => 70]);
        $attachments->store($submission, $this->pdf('jawaban.pdf', 'jawab'), $siswa);
        (new MaterialView)->forceFill(['material_id' => $teks->id, 'user_id' => $siswa->id, 'pertama_dibuka' => now(), 'terakhir_dibuka' => now()])->save();
        DB::table('assignment_reminders')->insert(['id' => (string) str()->uuid(), 'assignment_id' => $tugas->id, 'siswa_id' => $siswa->id, 'jenis' => '24j', 'dikirim_pada' => now()]);

        return ['course' => $course->refresh(), 'guru' => $guru, 'coguru' => $coguru, 'siswa' => $siswa];
    }

    // --- Otorisasi -------------------------------------------------------------------------------------------

    public function test_guest_is_redirected_to_login(): void
    {
        $course = $this->course($this->guru());

        $this->post(route('course.salin', $course), [])->assertRedirect(route('login'));
    }

    public function test_siswa_member_is_forbidden_and_other_guru_gets_not_found(): void
    {
        Queue::fake();
        $guru = $this->guru();
        $siswa = $this->siswa();
        $course = $this->course($guru, [$siswa]);

        $this->copy($siswa, $course)->assertForbidden();
        $this->copy($this->guru(), $course)->assertNotFound();

        Queue::assertNothingPushed();
    }

    public function test_settings_page_offers_copy_only_to_managers_with_shift_preview(): void
    {
        $guru = $this->guru();
        $course = $this->course($guru, periode: $this->lama);
        TahunAjaran::factory()->tahun(2030)->create()->delete();

        $this->actingInPeriode($guru, $this->lama)->get(route('course.edit', $course))
            ->assertInertia(fn ($page) => $page
                ->where('can.copy', true)
                ->where('salin.tahun_ajaran', '2025/2026')
                ->where('salin.assignGuru', false)
                ->where('salin.pending', false)
                ->has('salin.options', 2) // yang terhapus tidak ditawarkan
                ->where('salin.options.0.nama', '2026/2027')
                ->where('salin.options.0.geser_hari', 365)
                ->where('salin.options.1.is_current', true)
                ->where('salin.options.1.geser_hari', 0));

        $admin = $this->admin();
        $this->actingInPeriode($admin, $this->lama)->get(route('course.edit', $course))
            ->assertInertia(fn ($page) => $page->where('salin.assignGuru', true)->has('salin.gurus', 1));
    }

    public function test_guru_copy_queues_and_shows_toast_then_guru_is_the_only_guru(): void
    {
        ['course' => $course, 'guru' => $guru, 'coguru' => $coguru] = $this->richCourse();

        $this->copy($guru, $course, ['kode' => 'MTK-2026'], $this->lama)
            ->assertSessionHasNoErrors()
            ->assertRedirect()
            ->assertInertiaFlash('toast.message', 'Salinan sedang diproses, Anda akan mendapat notifikasi.');

        $copy = $this->copyOf($course);
        $this->assertSame($this->default->id, $copy->tahun_ajaran_id);
        $this->assertSame($course->nama.' (salinan)', $copy->nama);
        $this->assertSame('MTK-2026', $copy->kode);
        $this->assertSame('Deskripsi asal', $copy->deskripsi);
        $this->assertSame(CourseStatus::Draft, $copy->status);
        $this->assertFalse($copy->gabung_aktif, 'gabung_aktif mengikuti asal.');
        $this->assertNotSame($course->kode_gabung, $copy->kode_gabung);
        $this->assertSame($guru->id, $copy->dibuat_oleh);

        $members = CourseMember::query()->where('course_id', $copy->id)->get();
        $this->assertCount(1, $members, 'Guru pendamping dan siswa tidak ikut.');
        $this->assertSame($guru->id, $members[0]->user_id);
        $this->assertSame(MemberRole::Guru, $members[0]->peran);
        $this->assertFalse($members->contains('user_id', $coguru->id));
    }

    public function test_co_guru_can_copy_and_becomes_the_only_guru(): void
    {
        ['course' => $course, 'guru' => $guru, 'coguru' => $coguru] = $this->richCourse();

        $this->copy($coguru, $course, [], $this->lama)->assertSessionHasNoErrors();

        $this->assertSame([$coguru->id], CourseMember::query()->where('course_id', $this->copyOf($course)->id)->pluck('user_id')->all());
        $this->assertNotContains($guru->id, CourseMember::query()->where('course_id', $this->copyOf($course)->id)->pluck('user_id')->all());
    }

    public function test_admin_must_choose_active_gurus(): void
    {
        Queue::fake();
        ['course' => $course, 'siswa' => $siswa] = $this->richCourse();
        $admin = $this->admin();

        $this->copy($admin, $course, [], $this->lama)->assertSessionHasErrors('guru_ids');
        $this->copy($admin, $course, ['guru_ids' => [$siswa->id]], $this->lama)->assertSessionHasErrors('guru_ids.0');
        $nonaktif = $this->guru(['deactivated_at' => now()]);
        $this->copy($admin, $course, ['guru_ids' => [$nonaktif->id]], $this->lama)->assertSessionHasErrors('guru_ids.0');

        Queue::assertNothingPushed();
    }

    public function test_admin_copy_uses_chosen_gurus_only(): void
    {
        ['course' => $course] = $this->richCourse();
        $admin = $this->admin();
        $g1 = $this->guru();
        $g2 = $this->guru();

        $this->copy($admin, $course, ['guru_ids' => [$g1->id, $g2->id]], $this->lama)->assertSessionHasNoErrors();

        $copy = $this->copyOf($course);
        $ids = CourseMember::query()->where('course_id', $copy->id)->pluck('user_id')->sort()->values()->all();
        $this->assertSame(collect([$g1->id, $g2->id])->sort()->values()->all(), $ids);
        $this->assertSame($admin->id, $copy->dibuat_oleh);
        $this->assertTrue($admin->notifications()->where('type', 'course.salinan')->exists());
    }

    public function test_validation_rejects_missing_or_deleted_target_and_empty_name(): void
    {
        Queue::fake();
        $guru = $this->guru();
        $course = $this->course($guru);
        $deleted = TahunAjaran::factory()->tahun(2030)->create();
        $deleted->delete();

        $this->copy($guru, $course, ['tahun_ajaran_id' => $deleted->id])->assertSessionHasErrors('tahun_ajaran_id');
        $this->copy($guru, $course, ['tahun_ajaran_id' => 'bukan-uuid'])->assertSessionHasErrors('tahun_ajaran_id');
        $this->copy($guru, $course, ['nama' => ''])->assertSessionHasErrors('nama');
        $this->copy($guru, $course, ['kode' => str_repeat('x', 31)])->assertSessionHasErrors('kode');

        Queue::assertNothingPushed();
    }

    // --- Isi yang disalin ------------------------------------------------------------------------------------

    public function test_content_is_copied_exactly_and_student_data_is_not(): void
    {
        ['course' => $course, 'guru' => $guru] = $this->richCourse();

        $this->copy($guru, $course, [], $this->lama)->assertSessionHasNoErrors();
        $copy = $this->copyOf($course);

        // Section: hanya yang aktif, urutan dan isian sama.
        $sections = CourseSection::query()->where('course_id', $copy->id)->orderBy('urutan')->get();
        $this->assertSame(['Pekan 1', 'Pekan 2'], $sections->pluck('judul')->all());
        $this->assertSame([1, 2], $sections->pluck('urutan')->all());
        $this->assertSame(['Awal', null], $sections->pluck('deskripsi')->all());
        $this->assertSame([true, false], $sections->pluck('tampil')->all());

        // Materi: hanya yang aktif, semua isian, terbit tetap, diumumkan_pada direset.
        $sourceMaterials = Material::query()->whereIn('section_id', $course->sections()->pluck('id'))->orderBy('judul')->get();
        $materials = Material::query()->whereIn('section_id', $sections->pluck('id'))->with('section')->orderBy('judul')->get();
        $this->assertSame(['Berkas', 'Tautan draf', 'Teks'], $materials->pluck('judul')->all());

        foreach ($materials as $i => $m) {
            $src = $sourceMaterials[$i];
            $this->assertSame($src->judul, $m->judul);
            $this->assertSame($src->jenis, $m->jenis);
            $this->assertSame($src->isi, $m->isi);
            $this->assertSame($src->url, $m->url);
            $this->assertSame($src->urutan, $m->urutan);
            $this->assertSame($src->terbit, $m->terbit);
            $this->assertSame($src->dibuat_oleh, $m->dibuat_oleh);
            $this->assertSame($src->section?->judul, $m->section?->judul);
            $this->assertNull($m->diumumkan_pada);
            $this->assertNotSame($src->id, $m->id);
        }

        // Tugas: semua pengaturan, selalu draf, diumumkan_pada direset.
        $tugas = Assignment::query()->whereIn('section_id', $sections->pluck('id'))->with('section')->orderBy('judul')->get();
        $this->assertSame(['Presentasi', 'Tugas berkas'], $tugas->pluck('judul')->all());
        $berkas = $tugas[1];
        $this->assertSame('Pekan 1', $berkas->section?->judul);
        $this->assertSame(CaraKumpul::File, $berkas->cara_kumpul);
        $this->assertSame(2, $berkas->urutan);
        $this->assertSame(80, $berkas->nilai_maks);
        $this->assertSame(['pdf', 'docx'], $berkas->jenis_file);
        $this->assertSame(3, $berkas->maks_file);
        $this->assertTrue($berkas->boleh_terlambat);
        $this->assertFalse($berkas->terbit);
        $this->assertNull($berkas->diumumkan_pada);
        $this->assertFalse($tugas[0]->terbit);
        $this->assertNull($tugas[0]->tenggat);
        $this->assertSame(CaraKumpul::Luring, $tugas[0]->cara_kumpul);

        // Urutan gabungan section 1 tetap: Teks (1), Tugas berkas (2), Berkas (3).
        $this->actingAs($guru)->withSession(['periode_aktif' => $this->default->id])->get(route('course.show', $copy))
            ->assertInertia(fn ($page) => $page
                ->where('sections.0.items.0.judul', 'Teks')
                ->where('sections.0.items.1.judul', 'Tugas berkas')
                ->where('sections.0.items.2.judul', 'Berkas')
                ->where('course.disalin_dari.nama', $course->nama)
                ->where('course.disalin_dari.tahun_ajaran', '2025/2026'));

        // Lampiran: berkas fisik baru dengan isi sama dan path berbeda.
        $newFile = $materials[0];
        $srcFile = $sourceMaterials[0];
        $pairs = [
            [$srcFile->attachments()->orderBy('nama_asli')->get(), $newFile->attachments()->orderBy('nama_asli')->get()],
            [Assignment::query()->where('judul', 'Tugas berkas')->whereKeyNot($berkas->id)->sole()->attachments()->get(), $berkas->attachments()->get()],
        ];

        foreach ($pairs as [$from, $to]) {
            $this->assertCount($from->count(), $to);
            $this->assertGreaterThan(0, $to->count());

            foreach ($from as $i => $a) {
                /** @var Attachment $a */
                $b = $to[$i];
                $this->assertSame($a->nama_asli, $b->nama_asli);
                $this->assertSame($a->mime, $b->mime);
                $this->assertSame($a->ukuran, $b->ukuran);
                $this->assertSame($a->disk, $b->disk);
                $this->assertNotSame($a->path, $b->path);
                Storage::disk('lampiran')->assertExists($b->path);
                $this->assertSame(Storage::disk('lampiran')->get($a->path), Storage::disk('lampiran')->get($b->path));
            }
        }

        // Tidak disalin: jawaban (dan lampirannya), nilai, catatan baca, pengingat, siswa.
        $newTugasIds = $tugas->pluck('id');
        $this->assertSame(0, Submission::withTrashed()->whereIn('assignment_id', $newTugasIds)->count());
        $this->assertSame(0, MaterialView::withTrashed()->whereIn('material_id', $materials->pluck('id'))->count());
        $this->assertSame(0, DB::table('assignment_reminders')->whereIn('assignment_id', $newTugasIds)->count());
        $this->assertSame(1, Attachment::query()->where('attachable_type', 'jawaban')->count());
        $this->assertSame(0, CourseMember::query()->where('course_id', $copy->id)->where('peran', MemberRole::Siswa->value)->count());

        // Total: 3 lampiran asal (2 materi + 1 tugas) + 1 jawaban + 3 salinan.
        $this->assertSame(7, Attachment::query()->count());
        $this->assertCount(7, Storage::disk('lampiran')->allFiles());

        // Asal tidak berubah.
        $this->assertSame(3, Material::query()->whereIn('section_id', $course->sections()->pluck('id'))->count());
        $this->assertSame(CourseStatus::Terbit, $course->fresh()?->status);
    }

    public function test_dates_are_shifted_by_whole_days_keeping_wib_wall_clock(): void
    {
        ['course' => $course, 'guru' => $guru] = $this->richCourse();

        $this->copy($guru, $course, [], $this->lama)->assertSessionHasNoErrors();
        $copy = $this->copyOf($course);

        // 2025-07-01 -> 2026-07-01 = +365 hari.
        $section = CourseSection::query()->where('course_id', $copy->id)->where('judul', 'Pekan 2')->sole();
        $this->assertTrue($this->wib('2026-08-04 07:00')->equalTo($section->tampil_mulai));

        $tugas = Assignment::query()->whereIn('section_id', CourseSection::query()->where('course_id', $copy->id)->select('id'))->where('judul', 'Tugas berkas')->sole();
        $this->assertTrue($this->wib('2026-09-01 07:00')->equalTo($tugas->dibuka_pada));
        $this->assertTrue($this->wib('2026-09-08 23:59')->equalTo($tugas->tenggat));
        $this->assertTrue($this->wib('2026-09-10 23:59')->equalTo($tugas->batas_terlambat));
        $this->assertSame('23:59', $tugas->tenggat?->setTimezone('Asia/Jakarta')->format('H:i'));
    }

    public function test_date_shift_across_a_leap_year(): void
    {
        $from = TahunAjaran::factory()->tahun(2027)->create(); // mulai 2027-07-01
        $to = TahunAjaran::factory()->tahun(2028)->create();   // mulai 2028-07-01 (melewati 29 Feb 2028)
        $service = app(CourseCopyService::class);

        $this->assertSame(366, $service->dayOffset($from, $to));
        $this->assertSame(-366, $service->dayOffset($to, $from));
        $this->assertSame(365, $service->dayOffset($this->lama, $this->default));

        $guru = $this->guru();
        $course = $this->course($guru, periode: $from);
        $section = CourseSection::factory()->for($course)->create(['urutan' => 1, 'tampil_mulai' => $this->wib('2028-02-28 06:30')]);
        Assignment::factory()->create(['section_id' => $section->id, 'urutan' => 1, 'dibuka_pada' => null, 'tenggat' => $this->wib('2028-03-01 23:59')]);

        $this->copy($guru, $course, ['tahun_ajaran_id' => $to->id], $from)->assertSessionHasNoErrors();
        $copy = $this->copyOf($course);

        $newSection = CourseSection::query()->where('course_id', $copy->id)->sole();
        // 28 Feb 2028 + 366 hari = 28 Feb 2029 (29 Feb 2028 terlewati); 1 Mar 2028 + 366 hari = 2 Mar 2029.
        $this->assertTrue($this->wib('2029-02-28 06:30')->equalTo($newSection->tampil_mulai));
        $tugas = Assignment::query()->where('section_id', $newSection->id)->sole();
        $this->assertTrue($this->wib('2029-03-02 23:59')->equalTo($tugas->tenggat));
        $this->assertNull($tugas->dibuka_pada);

        // Satu tahun 365 hari ke tahun kabisat: 1 Mar 2027 + 365 hari = 29 Feb 2028 (jam tetap).
        $this->assertSame('2028-02-29 23:59', CourseCopy::shiftBy($this->wib('2027-03-01 23:59'), 365)->setTimezone('Asia/Jakarta')->format('Y-m-d H:i'));
    }

    public function test_copying_into_an_earlier_period_shifts_backwards(): void
    {
        $guru = $this->guru();
        $course = $this->course($guru);
        $section = CourseSection::factory()->for($course)->create(['urutan' => 1, 'tampil_mulai' => $this->wib('2026-08-04 07:00')]);

        $this->copy($guru, $course, ['tahun_ajaran_id' => $this->lama->id])->assertSessionHasNoErrors();

        $new = CourseSection::query()->where('course_id', $this->copyOf($course)->id)->sole();
        $this->assertNotSame($section->id, $new->id);
        $this->assertTrue($this->wib('2025-08-04 07:00')->equalTo($new->tampil_mulai));
    }

    public function test_copying_from_a_past_period_into_the_same_period_and_copying_a_copy(): void
    {
        ['course' => $course, 'guru' => $guru] = $this->richCourse();

        // Ke tahun ajaran yang sama (tanpa geser).
        $this->copy($guru, $course, ['tahun_ajaran_id' => $this->lama->id, 'nama' => 'Kopi lama'], $this->lama)->assertSessionHasNoErrors();
        $same = $this->copyOf($course);
        $this->assertSame($this->lama->id, $same->tahun_ajaran_id);
        $s2 = CourseSection::query()->where('course_id', $same->id)->where('judul', 'Pekan 2')->sole();
        $this->assertTrue($this->wib('2025-08-04 07:00')->equalTo($s2->tampil_mulai));

        // Salinan dari salinan, ke tahun ajaran default.
        $this->copy($guru, $same, ['nama' => 'Kopi kedua'], $this->lama)->assertSessionHasNoErrors();
        $second = $this->copyOf($same);
        $this->assertSame($this->default->id, $second->tahun_ajaran_id);
        $sectionIds = CourseSection::query()->where('course_id', $second->id)->pluck('id');
        $this->assertSame(3, Material::query()->whereIn('section_id', $sectionIds)->count());
        $this->assertSame(2, Assignment::query()->whereIn('section_id', $sectionIds)->count());
        $this->assertSame(2, Attachment::query()->where('attachable_type', 'materi')->whereIn('attachable_id', Material::query()->whereIn('section_id', $sectionIds)->select('id'))->count());

        $this->actingInPeriode($guru, $this->default)->get(route('course.show', $second))
            ->assertInertia(fn ($page) => $page->where('course.disalin_dari', ['nama' => 'Kopi lama', 'tahun_ajaran' => '2025/2026']));
    }

    public function test_source_origin_is_hidden_from_siswa_and_shown_after_source_is_deleted(): void
    {
        $guru = $this->guru();
        $siswa = $this->siswa();
        $course = $this->course($guru, periode: $this->lama);
        $this->copy($guru, $course, [], $this->lama)->assertSessionHasNoErrors();
        $copy = $this->copyOf($course);
        $copy->forceFill(['status' => CourseStatus::Terbit])->save();
        CourseMember::query()->forceCreate(['course_id' => $copy->id, 'user_id' => $siswa->id, 'peran' => MemberRole::Siswa, 'cara_masuk' => 'kode', 'bergabung_pada' => now()]);

        $this->actingAs($siswa)->get(route('course.show', $copy))->assertInertia(fn ($page) => $page->where('course.disalin_dari', null));

        $course->delete();
        $this->actingInPeriode($guru, $this->default)->get(route('course.show', $copy))
            ->assertInertia(fn ($page) => $page->where('course.disalin_dari.nama', $course->nama));
    }

    public function test_cover_file_is_copied_to_a_new_path(): void
    {
        $guru = $this->guru();
        Storage::disk('public')->put('cover/asal.png', 'gambar');
        $course = $this->course($guru, attributes: ['cover' => 'cover/asal.png']);

        $this->copy($guru, $course)->assertSessionHasNoErrors();

        $cover = $this->copyOf($course)->cover;
        $this->assertNotNull($cover);
        $this->assertNotSame('cover/asal.png', $cover);
        $this->assertStringEndsWith('.png', $cover);
        $this->assertSame('gambar', Storage::disk('public')->get($cover));
    }

    // --- Notifikasi, kegagalan, dan kiriman ganda ------------------------------------------------------------

    public function test_success_notification_links_to_new_course_settings(): void
    {
        ['course' => $course, 'guru' => $guru] = $this->richCourse();

        $this->copy($guru, $course, [], $this->lama);
        $copy = $this->copyOf($course);

        /** @var DatabaseNotification $notification */
        $notification = $guru->notifications()->sole();
        $this->assertSame('course.salinan', $notification->type);
        $this->assertSame('Salinan course selesai', $notification->data['judul']);
        $this->assertSame(route('course.edit', $copy, false), $notification->data['url']);
        $this->assertStringContainsString('2026/2027', $notification->data['pesan']);
        $this->assertFalse(app(CourseCopyService::class)->isPending($course, $guru), 'Penanda dilepas setelah selesai.');
    }

    public function test_failure_leaves_no_course_no_orphan_files_and_notifies_reason(): void
    {
        ['course' => $course, 'guru' => $guru] = $this->richCourse();
        CourseCopyService::register('Zgagal', FailingCopySource::class);
        $files = Storage::disk('lampiran')->allFiles();
        $counts = [Course::withTrashed()->count(), CourseSection::withTrashed()->count(), Material::withTrashed()->count(), Assignment::withTrashed()->count(), Attachment::withTrashed()->count(), CourseMember::withTrashed()->count()];

        $this->copy($guru, $course, [], $this->lama)->assertSessionHasNoErrors();

        $this->assertTrue(FailingCopySource::$ran, 'Sumber gagal berjalan setelah materi/tugas tersalin.');
        $this->assertSame($counts, [Course::withTrashed()->count(), CourseSection::withTrashed()->count(), Material::withTrashed()->count(), Assignment::withTrashed()->count(), Attachment::withTrashed()->count(), CourseMember::withTrashed()->count()]);
        $this->assertSame($files, Storage::disk('lampiran')->allFiles(), 'Berkas yang sempat disalin dihapus.');
        $this->assertSame([], Storage::disk('public')->allFiles());

        $notification = $guru->notifications()->sole();
        $this->assertSame('course.salinan', $notification->type);
        $this->assertSame('Salinan course gagal', $notification->data['judul']);
        $this->assertStringContainsString('Terjadi kesalahan saat menyalin', $notification->data['pesan']);
        $this->assertStringNotContainsString('rusak', $notification->data['pesan'], 'Pesan internal tidak dibocorkan.');
        $this->assertFalse(app(CourseCopyService::class)->isPending($course, $guru));
    }

    public function test_missing_attachment_file_fails_with_a_readable_reason(): void
    {
        ['course' => $course, 'guru' => $guru] = $this->richCourse();
        $soal = Attachment::query()->where('nama_asli', 'soal.pdf')->sole();
        Storage::disk('lampiran')->delete($soal->path);
        $files = Storage::disk('lampiran')->allFiles();

        $this->copy($guru, $course, [], $this->lama);

        $this->assertSame(0, Course::query()->where('disalin_dari', $course->id)->count());
        $this->assertSame($files, Storage::disk('lampiran')->allFiles());
        $this->assertStringContainsString('"soal.pdf" tidak ditemukan', $guru->notifications()->sole()->data['pesan']);
    }

    public function test_double_submit_is_rejected_while_pending(): void
    {
        Queue::fake();
        $guru = $this->guru();
        $course = $this->course($guru);

        $this->copy($guru, $course)->assertSessionHasNoErrors();
        $this->copy($guru, $course)->assertSessionHasErrors('salin');
        Queue::assertPushed(CopyCourse::class, 1);

        $this->actingAs($guru)->get(route('course.edit', $course))->assertInertia(fn ($page) => $page->where('salin.pending', true));

        // Pengguna lain (admin) tidak terhalang penanda milik guru.
        $this->copy($this->admin(), $course, ['guru_ids' => [$guru->id]])->assertSessionHasNoErrors();
        Queue::assertPushed(CopyCourse::class, 2);

        // Setelah job berjalan, penanda dilepas dan boleh menyalin lagi.
        Queue::pushed(CopyCourse::class)->first()->handle(app(CourseCopyService::class));
        $this->copy($guru, $course)->assertSessionHasNoErrors();
        Queue::assertPushed(CopyCourse::class, 3);
    }

    public function test_source_soft_deleted_after_queueing_fails_cleanly(): void
    {
        Queue::fake();
        ['course' => $course, 'guru' => $guru] = $this->richCourse();
        $this->copy($guru, $course, [], $this->lama)->assertSessionHasNoErrors();
        $files = Storage::disk('lampiran')->allFiles();

        $course->delete();
        Queue::pushed(CopyCourse::class)->sole()->handle(app(CourseCopyService::class));

        $this->assertSame(0, Course::withTrashed()->where('disalin_dari', $course->id)->count());
        $this->assertSame($files, Storage::disk('lampiran')->allFiles());
        $data = $guru->notifications()->sole()->data;
        $this->assertSame('Salinan course gagal', $data['judul']);
        $this->assertStringContainsString('Course asal sudah dihapus', $data['pesan']);
        $this->assertFalse(Cache::has("course-salin:{$course->id}:{$guru->id}"));
    }

    public function test_job_failed_handler_notifies_and_releases_marker(): void
    {
        Queue::fake();
        $guru = $this->guru();
        $course = $this->course($guru);
        $this->copy($guru, $course)->assertSessionHasNoErrors();
        $this->assertTrue(app(CourseCopyService::class)->isPending($course, $guru));

        /** @var CopyCourse $job */
        $job = Queue::pushed(CopyCourse::class)->sole();
        $this->assertSame(1, $job->tries);
        $job->failed(new RuntimeException('timeout'));

        $this->assertFalse(app(CourseCopyService::class)->isPending($course, $guru));
        $this->assertSame('Salinan course gagal', $guru->notifications()->sole()->data['judul']);
    }

    public function test_notification_type_is_registered_and_respects_preferences(): void
    {
        $guru = $this->guru(['notification_preferences' => ['course.salinan' => false]]);
        $course = $this->course($guru);

        $this->copy($guru, $course)->assertSessionHasNoErrors();

        $this->assertSame(1, Course::query()->where('disalin_dari', $course->id)->count());
        $this->assertSame(0, $guru->notifications()->count());
        $this->assertArrayHasKey(SalinanCourseNotification::type(), app(NotificationService::class)->types());
    }
}

/**
 * Sumber salin tiruan yang berjalan setelah Materi dan Tugas (urut nama) lalu menulis berkas dan gagal.
 */
class FailingCopySource implements CourseCopySource
{
    public static bool $ran = false;

    public function copy(CourseCopy $copy): void
    {
        self::$ran = true;
        Storage::disk('public')->put('sisa.txt', 'x');
        $copy->track('public', 'sisa.txt');

        throw new RuntimeException('rusak');
    }
}
