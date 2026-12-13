<?php

namespace Tests\Feature;

use App\Enums\PreviewStatus;
use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Models\CourseMember;
use App\Http\Modules\Course\Models\CourseSection;
use App\Http\Modules\Course\Tests\Feature\CourseTestCase;
use App\Http\Modules\Materi\Enums\MaterialType;
use App\Http\Modules\Materi\Models\Material;
use App\Http\Modules\Tugas\Enums\CaraKumpul;
use App\Http\Modules\Tugas\Models\Assignment;
use App\Http\Modules\Tugas\Services\SubmissionService;
use App\Jobs\ConvertAttachmentPreview;
use App\Models\Attachment;
use App\Models\User;
use App\Services\AttachmentPreviewService;
use App\Services\AttachmentService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * Pratinjau PDF lampiran Office lewat Gotenberg (docs/RENCANA-FITUR-2.md Tahap E). Gotenberg selalu dipalsukan
 * dengan Http::fake (tidak ada container di test). Di luar modul karena lampiran core dipakai Materi dan Tugas.
 */
class AttachmentPreviewTest extends CourseTestCase
{
    protected const string PDF = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";

    protected const string PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    protected const string GOTENBERG = 'http://gotenberg:3000/forms/libreoffice/convert';

    protected User $guru;

    protected User $siswa;

    protected Course $course;

    protected CourseSection $section;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('lampiran');
        Carbon::setTestNow('2026-12-10 10:00:00');

        $this->guru = $this->guru();
        $this->siswa = $this->siswa();
        $this->course = $this->course($this->guru, [$this->siswa]);
        $this->section = CourseSection::factory()->for($this->course)->create(['urutan' => 1]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    // --- Pembantu ------------------------------------------------------------------------------------------

    /**
     * Gotenberg palsu; memanggil lagi menggantikan jawaban sebelumnya.
     */
    protected function fakeGotenberg(string $body = self::PDF."hasil\n", int $status = 200): void
    {
        Http::swap(new HttpFactory(app('events')));
        Http::preventStrayRequests();
        Http::fake([self::GOTENBERG => fn () => Http::response($body, $status, ['Content-Type' => 'application/pdf'])]);
    }

    /**
     * Berkas OOXML minimal (docx/pptx/xlsx) yang lolos validasi lampiran.
     */
    protected function office(string $name): UploadedFile
    {
        $part = match (AttachmentPreviewService::extensionOf($name)) {
            'pptx' => ['ppt/presentation.xml', 'application/vnd.openxmlformats-officedocument.presentationml.presentation.main+xml'],
            'xlsx' => ['xl/workbook.xml', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml'],
            default => ['word/document.xml', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml'],
        };

        $path = (string) tempnam(sys_get_temp_dir(), 'ooxml');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Override PartName="/'.$part[0].'" ContentType="'.$part[1].'"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"/>');
        $zip->addFromString($part[0], '<?xml version="1.0" encoding="UTF-8"?><root/>');
        $zip->close();

        return UploadedFile::fake()->createWithContent($name, (string) file_get_contents($path));
    }

    protected function pdf(string $name = 'modul.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, self::PDF);
    }

    protected function material(?CourseSection $section = null): Material
    {
        return Material::factory()->create([
            'section_id' => ($section ?? $this->section)->id,
            'jenis' => MaterialType::File,
            'isi' => null,
            'dibuat_oleh' => $this->guru->id,
        ]);
    }

    protected function store(UploadedFile $file, ?Material $material = null): Attachment
    {
        return app(AttachmentService::class)->store($material ?? $this->material(), $file, $this->guru)->refresh();
    }

    protected function job(Attachment $attachment, int $attempt = 1): ConvertAttachmentPreview
    {
        $job = (new ConvertAttachmentPreview($attachment->id))->withFakeQueueInteractions();
        $job->job->attempts = $attempt; // @phpstan-ignore property.notFound

        return $job;
    }

    protected function runJob(Attachment $attachment, int $attempt = 1): ConvertAttachmentPreview
    {
        $job = $this->job($attachment, $attempt);
        $job->handle(app(AttachmentPreviewService::class));

        return $job;
    }

    /**
     * Lampiran docx dengan status menunggu tanpa menjalankan konversi.
     */
    protected function pending(?Material $material = null, string $name = 'Bab 1.docx'): Attachment
    {
        $queue = Queue::getFacadeRoot();
        Queue::fake([ConvertAttachmentPreview::class]);
        $attachment = $this->store($this->office($name), $material);
        Queue::swap($queue);

        $this->assertSame(PreviewStatus::Menunggu, $attachment->pratinjau_status);

        return $attachment;
    }

    /**
     * Lampiran docx dengan pratinjau siap.
     */
    protected function ready(?Material $material = null, string $name = 'Bab 1.docx'): Attachment
    {
        $this->fakeGotenberg();
        $attachment = $this->store($this->office($name), $material);
        $this->assertSame(PreviewStatus::Siap, $attachment->pratinjau_status);

        return $attachment;
    }

    // --- Antrean dan jenis berkas --------------------------------------------------------------------------

    public function test_office_upload_is_converted_through_gotenberg_and_stored_privately(): void
    {
        $this->fakeGotenberg();

        $this->actingAs($this->guru)->post(route('materi.store', [$this->course, $this->section]), [
            'judul' => 'Slide',
            'jenis' => 'file',
            'berkas' => [$this->office('Rahasia Kelas – bab 1.docx')],
        ])->assertSessionHasNoErrors();

        $attachment = Attachment::query()->sole();
        $this->assertSame(PreviewStatus::Siap, $attachment->pratinjau_status);
        $this->assertNull($attachment->pratinjau_error);
        $this->assertTrue($attachment->pratinjau_dibuat_pada?->equalTo(now()));
        $this->assertMatchesRegularExpression('#^pratinjau/\d{4}/\d{2}/[A-Za-z0-9]{40}$#', (string) $attachment->pratinjau_path);
        Storage::disk('lampiran')->assertExists((string) $attachment->pratinjau_path);
        $this->assertSame(self::PDF."hasil\n", Storage::disk('lampiran')->get((string) $attachment->pratinjau_path));

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request) {
            $body = (string) $request->toPsrRequest()->getBody();

            return $request->url() === self::GOTENBERG
                && $request->method() === 'POST'
                && $request->isMultipart()
                && str_contains($body, 'name="files"; filename="dokumen.docx"')
                && ! str_contains($body, 'Rahasia'); // nama asli tidak dikirim
        });
    }

    public function test_only_convertible_types_are_queued(): void
    {
        Queue::fake();
        $material = $this->material();

        $files = [
            'modul.pdf' => $this->pdf(),
            'gambar.png' => UploadedFile::fake()->createWithContent('gambar.png', (string) base64_decode(self::PNG_BASE64)),
            'catatan.txt' => UploadedFile::fake()->createWithContent('catatan.txt', "halo\n"),
            'Laporan.DOCX' => $this->office('Laporan.DOCX'),
            'slide.pptx' => $this->office('slide.pptx'),
            'nilai.xlsx' => $this->office('nilai.xlsx'),
        ];

        $statuses = [];

        foreach ($files as $name => $file) {
            $statuses[$name] = $this->store($file, $material)->pratinjau_status;
        }

        $this->assertSame([
            'modul.pdf' => null,
            'gambar.png' => null,
            'catatan.txt' => null,
            'Laporan.DOCX' => PreviewStatus::Menunggu,
            'slide.pptx' => PreviewStatus::Menunggu,
            'nilai.xlsx' => PreviewStatus::Menunggu,
        ], $statuses);

        Queue::assertPushed(ConvertAttachmentPreview::class, 3);
        $queued = Queue::pushed(ConvertAttachmentPreview::class)->map(fn (ConvertAttachmentPreview $job) => $job->attachmentId)->sort()->values()->all();
        $expected = Attachment::query()->where('pratinjau_status', 'menunggu')->pluck('id')->sort()->values()->all();
        $this->assertSame($expected, $queued);
        Http::assertNothingSent();
    }

    public function test_default_extensions_and_switch(): void
    {
        $this->assertSame(['doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx', 'odt', 'odp', 'ods'], config('pratinjau.ekstensi'));
        $this->assertSame('http://gotenberg:3000', config('pratinjau.gotenberg_url'));

        Queue::fake();
        config(['pratinjau.aktif' => false]);

        $this->assertNull($this->store($this->office('a.docx'))->pratinjau_status);
        Queue::assertNothingPushed();
    }

    public function test_conversion_runs_only_after_the_transaction_commits(): void
    {
        $this->fakeGotenberg();

        DB::transaction(function () {
            $this->store($this->office('a.docx'));
            Http::assertNothingSent();
        });

        Http::assertSentCount(1);

        try {
            DB::transaction(function () {
                $this->store($this->office('b.docx'));

                throw new RuntimeException('batal');
            });
        } catch (RuntimeException) {
        }

        Http::assertSentCount(1); // job dari transaksi yang batal ikut batal
        $this->assertSame(1, Attachment::query()->count());
    }

    // --- Job: percobaan ulang dan kegagalan ----------------------------------------------------------------

    public function test_timeout_is_retried_with_backoff(): void
    {
        $attachment = $this->pending();
        Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out'));

        $job = $this->runJob($attachment);

        $job->assertReleased(30);
        $this->assertSame(PreviewStatus::Menunggu, $attachment->refresh()->pratinjau_status);
        $this->assertNull($attachment->pratinjau_error);

        $this->runJob($attachment, 2)->assertReleased(120);
        $this->assertSame(PreviewStatus::Menunggu, $attachment->refresh()->pratinjau_status);
    }

    public function test_server_error_then_success(): void
    {
        $attachment = $this->pending();
        Http::fakeSequence(self::GOTENBERG)
            ->push('LibreOffice crashed', 503)
            ->push(self::PDF, 200);

        $this->runJob($attachment)->assertReleased(30);
        $this->assertSame(PreviewStatus::Menunggu, $attachment->refresh()->pratinjau_status);

        $this->runJob($attachment, 2)->assertNotReleased();
        $attachment->refresh();
        $this->assertSame(PreviewStatus::Siap, $attachment->pratinjau_status);
        Storage::disk('lampiran')->assertExists((string) $attachment->pratinjau_path);
        Http::assertSentCount(2);
    }

    public function test_final_attempt_marks_failed_with_readable_reason(): void
    {
        $attachment = $this->pending();
        $this->fakeGotenberg('boom', 502);

        $job = $this->runJob($attachment, 3);

        $job->assertNotReleased();
        $job->assertNotFailed();
        $attachment->refresh();
        $this->assertSame(PreviewStatus::Gagal, $attachment->pratinjau_status);
        $this->assertSame('Layanan pratinjau sedang bermasalah (HTTP 502).', $attachment->pratinjau_error);
        $this->assertNull($attachment->pratinjau_path);
        $this->assertSame([$attachment->path], Storage::disk('lampiran')->allFiles());
    }

    public function test_final_timeout_marks_failed(): void
    {
        $attachment = $this->pending();
        Http::fake(fn () => throw new ConnectionException('timed out'));

        $this->runJob($attachment, 3)->assertNotReleased();

        $this->assertSame(PreviewStatus::Gagal, $attachment->refresh()->pratinjau_status);
        $this->assertSame('Layanan pratinjau tidak dapat dihubungi atau terlalu lama merespons.', $attachment->pratinjau_error);
    }

    public function test_client_errors_fail_immediately_without_retry(): void
    {
        $attachment = $this->pending();
        $this->fakeGotenberg('Bad Request', 400);

        $this->runJob($attachment)->assertNotReleased();

        $this->assertSame(PreviewStatus::Gagal, $attachment->refresh()->pratinjau_status);
        $this->assertStringContainsString('tidak dapat dikonversi', (string) $attachment->pratinjau_error);
    }

    public function test_invalid_or_oversized_output_fails(): void
    {
        $notPdf = $this->pending(name: 'a.docx');
        $this->fakeGotenberg('<html>bukan pdf</html>');
        $this->runJob($notPdf)->assertNotReleased();
        $this->assertSame('Hasil konversi bukan PDF yang valid.', $notPdf->refresh()->pratinjau_error);

        config(['pratinjau.maks_output_kb' => 1]);
        $big = $this->pending(name: 'b.docx');
        $this->fakeGotenberg(self::PDF.str_repeat('x', 2048));
        $this->runJob($big)->assertNotReleased();
        $big->refresh();
        $this->assertSame(PreviewStatus::Gagal, $big->pratinjau_status);
        $this->assertSame('Hasil pratinjau terlalu besar (maks. 1 KB).', $big->pratinjau_error);

        $this->assertSame([], Storage::disk('lampiran')->files('pratinjau', true), 'Hasil yang ditolak tidak disimpan.');
    }

    public function test_oversized_input_is_not_sent(): void
    {
        config(['pratinjau.maks_input_kb' => 1]);
        $attachment = $this->pending();
        Storage::disk('lampiran')->put($attachment->path, str_repeat('x', 2048));
        Http::fake();

        $this->runJob($attachment)->assertNotReleased();

        Http::assertNothingSent();
        $this->assertSame(PreviewStatus::Gagal, $attachment->refresh()->pratinjau_status);
        $this->assertStringStartsWith('Berkas terlalu besar untuk dibuat pratinjaunya', (string) $attachment->pratinjau_error);
    }

    public function test_missing_original_fails_permanently(): void
    {
        $attachment = $this->pending();
        Storage::disk('lampiran')->delete($attachment->path);
        Http::fake();

        $this->runJob($attachment)->assertNotReleased();

        Http::assertNothingSent();
        $this->assertSame('Berkas asli tidak ditemukan.', $attachment->refresh()->pratinjau_error);
    }

    public function test_failed_handler_marks_timeout(): void
    {
        $attachment = $this->pending();

        (new ConvertAttachmentPreview($attachment->id))->failed(null);

        $this->assertSame(PreviewStatus::Gagal, $attachment->refresh()->pratinjau_status);
        $this->assertSame('Pembuatan pratinjau melebihi batas waktu.', $attachment->pratinjau_error);

        $other = $this->pending();
        (new ConvertAttachmentPreview($other->id))->failed(new RuntimeException('rahasia internal'));

        $this->assertSame('Terjadi kesalahan saat membuat pratinjau.', $other->refresh()->pratinjau_error);
    }

    public function test_job_is_idempotent_and_never_overwrites_ready_preview(): void
    {
        $attachment = $this->ready();
        $path = $attachment->pratinjau_path;
        Http::fake();

        $this->runJob($attachment);
        app(AttachmentPreviewService::class)->markFailed($attachment->id, 'x');

        Http::assertNothingSent();
        $attachment->refresh();
        $this->assertSame(PreviewStatus::Siap, $attachment->pratinjau_status);
        $this->assertSame($path, $attachment->pratinjau_path);
        $this->assertNull($attachment->pratinjau_error);
    }

    public function test_job_settings(): void
    {
        $job = new ConvertAttachmentPreview('x');

        $this->assertSame(3, $job->tries);
        $this->assertSame(70, $job->timeout);
        $this->assertTrue($job->failOnTimeout);
        $this->assertSame([30, 120, 120], [$job->delayFor(1), $job->delayFor(2), $job->delayFor(3)]);
    }

    // --- Penayangan ----------------------------------------------------------------------------------------

    public function test_preview_is_served_inline_as_pdf_without_exposing_paths(): void
    {
        $attachment = $this->ready(name: 'Bab "1" – pengantar.docx');

        $response = $this->actingAs($this->siswa)->get(route('lampiran.pratinjau', $attachment));

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Length', (string) strlen(self::PDF."hasil\n"));
        $this->assertStringStartsWith('inline;', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('.pdf', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertSame(self::PDF."hasil\n", $response->streamedContent());

        $status = $this->actingAs($this->siswa)->getJson(route('lampiran.pratinjau.status', $attachment))->assertOk();
        $status->assertExactJson(['pratinjau' => [
            'status' => 'siap',
            'pesan' => null,
            'url' => route('lampiran.pratinjau', $attachment, false),
            'status_url' => route('lampiran.pratinjau.status', $attachment, false),
        ]]);
        $this->assertStringNotContainsString((string) $attachment->pratinjau_path, $status->getContent() ?: '');
    }

    public function test_preview_route_is_404_until_ready(): void
    {
        $pending = $this->pending();
        $this->actingAs($this->siswa)->get(route('lampiran.pratinjau', $pending))->assertNotFound();
        $this->actingAs($this->siswa)->getJson(route('lampiran.pratinjau.status', $pending))
            ->assertOk()->assertJsonPath('pratinjau.status', 'menunggu')->assertJsonPath('pratinjau.url', null);

        app(AttachmentPreviewService::class)->markFailed($pending->id, 'Hasil konversi bukan PDF yang valid.');
        $this->actingAs($this->siswa)->get(route('lampiran.pratinjau', $pending))->assertNotFound();
        $this->actingAs($this->siswa)->getJson(route('lampiran.pratinjau.status', $pending))
            ->assertJsonPath('pratinjau.status', 'gagal')
            ->assertJsonPath('pratinjau.pesan', 'Hasil konversi bukan PDF yang valid.');

        $pdf = $this->store($this->pdf());
        $this->actingAs($this->siswa)->get(route('lampiran.pratinjau', $pdf))->assertNotFound(); // PDF asli lewat unduh
        $this->actingAs($this->siswa)->getJson(route('lampiran.pratinjau.status', $pdf))
            ->assertJsonPath('pratinjau.status', 'siap')
            ->assertJsonPath('pratinjau.url', route('lampiran.unduh', $pdf, false));

        $ready = $this->ready();
        Storage::disk('lampiran')->delete((string) $ready->pratinjau_path);
        $this->actingAs($this->siswa)->get(route('lampiran.pratinjau', $ready))->assertNotFound();
    }

    public function test_pages_receive_preview_state_without_paths(): void
    {
        $material = $this->material();
        $material->forceFill(['terbit' => true])->save();
        $ready = $this->ready($material, 'a.docx');
        $this->store($this->pdf('b.pdf'), $material);
        $png = UploadedFile::fake()->createWithContent('c.png', (string) base64_decode(self::PNG_BASE64));
        $this->store($png, $material);

        $response = $this->actingAs($this->siswa)->get(route('materi.show', $material))->assertOk();

        $response->assertInertia(fn ($page) => $page
            ->where('material.lampiran.0.pratinjau.status', 'siap')
            ->where('material.lampiran.0.pratinjau.url', route('lampiran.pratinjau', $ready, false))
            ->where('material.lampiran.1.pratinjau.status', 'siap')
            ->where('material.lampiran.2.pratinjau', null));
        $this->assertStringNotContainsString((string) $ready->pratinjau_path, (string) $response->getContent());
        $this->assertStringNotContainsString('pratinjau_path', (string) $response->getContent());
    }

    // --- Otorisasi: sama persis dengan unduh ----------------------------------------------------------------

    /**
     * @param  array<string, int>  $expected  label => status HTTP
     * @param  array<string, User|null>  $users
     */
    protected function assertSameAsDownload(Attachment $attachment, array $users, array $expected): void
    {
        foreach ($users as $label => $user) {
            if ($user === null) {
                auth()->logout();
            } else {
                $this->actingAs($user);
            }

            $download = $this->get(route('lampiran.unduh', $attachment))->getStatusCode();
            $preview = $this->get(route('lampiran.pratinjau', $attachment))->getStatusCode();
            $status = $this->get(route('lampiran.pratinjau.status', $attachment))->getStatusCode();

            $this->assertSame($expected[$label], $download, "Unduh: {$label}");
            $this->assertSame($download, $preview, "Pratinjau sama dengan unduh: {$label}");
            $this->assertSame($download, $status, "Status pratinjau sama dengan unduh: {$label}");
        }
    }

    public function test_material_preview_authorisation_matches_download(): void
    {
        $material = $this->material();
        $material->forceFill(['terbit' => true])->save();
        $attachment = $this->ready($material);
        $otherGuru = $this->guru();
        $this->course($otherGuru);
        $otherSiswa = $this->siswa();
        $this->course($otherGuru, [$otherSiswa]);

        $users = ['guru' => $this->guru, 'siswa' => $this->siswa, 'admin' => $this->admin(), 'guru lain' => $otherGuru, 'siswa lain' => $otherSiswa];
        $this->assertSameAsDownload($attachment, $users, ['guru' => 200, 'siswa' => 200, 'admin' => 200, 'guru lain' => 404, 'siswa lain' => 404]);

        // Materi draf: siswa tidak boleh, guru tetap boleh.
        $material->forceFill(['terbit' => false])->save();
        $this->assertSameAsDownload($attachment, ['guru' => $this->guru, 'siswa' => $this->siswa], ['guru' => 200, 'siswa' => 404]);

        // Tamu diarahkan ke login.
        auth()->logout();
        $this->get(route('lampiran.pratinjau', $attachment))->assertRedirect(route('login'));
        $this->get(route('lampiran.pratinjau.status', $attachment))->assertRedirect(route('login'));
    }

    public function test_assignment_and_submission_preview_authorisation_matches_download(): void
    {
        $this->fakeGotenberg();
        $assignment = Assignment::factory()->create([
            'section_id' => $this->section->id,
            'dibuat_oleh' => $this->guru->id,
            'cara_kumpul' => CaraKumpul::File,
            'tenggat' => now()->addDays(2),
            'terbit' => true,
        ]);
        $instruksi = app(AttachmentService::class)->store($assignment, $this->office('soal.docx'), $this->guru)->refresh();
        $submission = app(SubmissionService::class)->save($assignment, $this->siswa, [], [$this->office('jawaban.pptx')], true);
        $jawaban = $submission->attachments()->sole();
        $this->assertSame(PreviewStatus::Siap, $instruksi->pratinjau_status);
        $this->assertSame(PreviewStatus::Siap, $jawaban->pratinjau_status, (string) $jawaban->pratinjau_error);

        $classmate = $this->siswa();
        CourseMember::factory()->for($this->course)->create(['user_id' => $classmate->id, 'peran' => 'siswa']);
        $otherGuru = $this->guru();
        $this->course($otherGuru);

        $users = ['guru' => $this->guru, 'pemilik' => $this->siswa, 'teman' => $classmate, 'admin' => $this->admin(), 'guru lain' => $otherGuru];

        $this->assertSameAsDownload($instruksi, $users, ['guru' => 200, 'pemilik' => 200, 'teman' => 200, 'admin' => 200, 'guru lain' => 404]);
        $this->assertSameAsDownload($jawaban, $users, ['guru' => 200, 'pemilik' => 200, 'teman' => 404, 'admin' => 200, 'guru lain' => 404]);

        // Tugas draf: siswa tidak lagi boleh melihat berkas instruksi.
        $assignment->forceFill(['terbit' => false])->save();
        $this->assertSameAsDownload($instruksi, ['guru' => $this->guru, 'pemilik' => $this->siswa], ['guru' => 200, 'pemilik' => 404]);
    }

    public function test_deleted_owner_hides_preview(): void
    {
        $material = $this->material();
        $material->forceFill(['terbit' => true])->save();
        $attachment = $this->ready($material);

        $material->delete();

        $this->actingAs($this->guru)->get(route('lampiran.pratinjau', $attachment))->assertNotFound();
        $this->actingAs($this->admin())->get(route('lampiran.pratinjau', $attachment))->assertNotFound();
    }

    // --- Siklus hidup --------------------------------------------------------------------------------------

    public function test_soft_delete_keeps_preview_and_force_delete_removes_it(): void
    {
        $material = $this->material();
        $attachment = $this->ready($material);
        $preview = (string) $attachment->pratinjau_path;

        $material->delete();
        $attachment->refresh();
        $this->assertTrue($attachment->trashed());
        Storage::disk('lampiran')->assertExists([$attachment->path, $preview]);

        $material->restore();
        $attachment->refresh();
        $this->assertFalse($attachment->trashed());
        $this->assertSame(PreviewStatus::Siap, $attachment->pratinjau_status);
        $this->assertSame($preview, $attachment->pratinjau_path);

        $attachment->forceDelete();
        Storage::disk('lampiran')->assertMissing([$attachment->path, $preview]);
        $this->assertSame([], Storage::disk('lampiran')->allFiles());
    }

    public function test_force_deleting_attachment_without_preview_still_works(): void
    {
        $attachment = $this->store($this->pdf());

        $attachment->forceDelete();

        $this->assertSame([], Storage::disk('lampiran')->allFiles());
    }

    public function test_duplicate_copies_ready_preview_to_a_new_tracked_path(): void
    {
        $source = $this->ready();
        $target = $this->material();
        $tracked = [];
        Http::fake();

        $copy = app(AttachmentService::class)->duplicate($source, $target, function (string $disk, string $path) use (&$tracked) {
            $tracked[] = $path;
        })->refresh();

        $this->assertSame(PreviewStatus::Siap, $copy->pratinjau_status);
        $this->assertNotNull($copy->pratinjau_path);
        $this->assertNotSame($source->pratinjau_path, $copy->pratinjau_path);
        $this->assertStringStartsWith('pratinjau/', (string) $copy->pratinjau_path);
        $this->assertSame([$copy->path, $copy->pratinjau_path], $tracked, 'Berkas pratinjau baru dicatat untuk dibersihkan bila gagal.');
        $this->assertSame(
            Storage::disk('lampiran')->get((string) $source->pratinjau_path),
            Storage::disk('lampiran')->get((string) $copy->pratinjau_path),
        );
        Http::assertNothingSent();

        // Hapus permanen salinan tidak menyentuh pratinjau asal.
        $copy->forceDelete();
        Storage::disk('lampiran')->assertExists((string) $source->pratinjau_path);
    }

    public function test_duplicate_queues_fresh_conversion_when_not_ready(): void
    {
        $pending = $this->pending(name: 'a.docx');
        $failed = $this->pending(name: 'b.docx');
        app(AttachmentPreviewService::class)->markFailed($failed->id, 'gagal');
        $pdf = $this->store($this->pdf());
        $target = $this->material();

        Queue::fake([ConvertAttachmentPreview::class]);
        $service = app(AttachmentService::class);
        $copies = [
            $service->duplicate($pending, $target)->refresh(),
            $service->duplicate($failed->refresh(), $target)->refresh(),
            $service->duplicate($pdf, $target)->refresh(),
        ];

        $this->assertSame([PreviewStatus::Menunggu, PreviewStatus::Menunggu, null], array_map(fn (Attachment $a) => $a->pratinjau_status, $copies));
        $this->assertSame([null, null, null], array_map(fn (Attachment $a) => $a->pratinjau_path, $copies));
        $this->assertNull($copies[1]->pratinjau_error);
        Queue::assertPushed(ConvertAttachmentPreview::class, 2);
        Queue::assertPushed(ConvertAttachmentPreview::class, fn (ConvertAttachmentPreview $job) => $job->attachmentId === $copies[0]->id);
        Queue::assertPushed(ConvertAttachmentPreview::class, fn (ConvertAttachmentPreview $job) => $job->attachmentId === $copies[1]->id);
    }

    public function test_course_copy_duplicates_previews(): void
    {
        $material = $this->material();
        $ready = $this->ready($material, 'siap.docx');
        $pending = $this->pending($material, 'menunggu.pptx');
        $this->course->forceFill(['tahun_ajaran_id' => $this->lama->id])->save();

        $this->actingInPeriode($this->guru, $this->lama)->post(route('course.salin', $this->course), [
            'tahun_ajaran_id' => $this->default->id,
            'nama' => 'Salinan',
        ])->assertSessionHasNoErrors();

        $copy = Course::query()->where('disalin_dari', $this->course->id)->sole();
        $copied = Attachment::query()->whereNot('attachable_id', $material->id)->get()->keyBy('nama_asli');
        $this->assertCount(2, $copied);

        $siap = $copied['siap.docx'];
        $this->assertSame(PreviewStatus::Siap, $siap->pratinjau_status);
        $this->assertNotSame($ready->pratinjau_path, $siap->pratinjau_path);
        $this->assertSame(self::PDF."hasil\n", Storage::disk('lampiran')->get((string) $siap->pratinjau_path));

        // Yang belum siap dikonversi ulang (antrean sync di test) setelah salinan di-commit.
        $baru = $copied['menunggu.pptx'];
        $this->assertSame(PreviewStatus::Siap, $baru->pratinjau_status);
        $this->assertSame(self::PDF."hasil\n", Storage::disk('lampiran')->get((string) $baru->pratinjau_path));
        Http::assertSentCount(2); // asal siap.docx + salinan menunggu.pptx; salinan siap.docx tidak dikonversi ulang
        $this->assertSame(PreviewStatus::Menunggu, $pending->refresh()->pratinjau_status, 'Lampiran asal tidak disentuh.');
        $this->assertNotNull($copy);
    }

    // --- Perintah backfill ---------------------------------------------------------------------------------

    public function test_backfill_command_is_chunked_idempotent_and_supports_dry_run_and_retry(): void
    {
        $material = $this->material();
        $legacy = [$this->pending($material, 'lama1.docx'), $this->pending($material, 'lama2.ppt')];
        $pdf = $this->store($this->pdf(), $material);
        $ready = $this->ready($material, 'siap.xlsx');
        $failed = $this->pending($material, 'gagal.odt');
        $stuck = $this->pending($material, 'macet.ods');
        $fresh = $this->pending($material, 'baru.odp');
        $trashed = $this->pending($material, 'terhapus.doc');

        // Data lama: belum pernah punya status pratinjau.
        Attachment::query()->whereKey([...array_map(fn ($a) => $a->id, $legacy), $trashed->id])->update(['pratinjau_status' => null]);
        app(AttachmentPreviewService::class)->markFailed($failed->id, 'gagal');
        Attachment::query()->whereKey($stuck->id)->update(['updated_at' => now()->subHours(2)]);
        $trashed->delete();

        Queue::fake([ConvertAttachmentPreview::class]);

        $this->artisan('lampiran:pratinjau', ['--dry-run' => true])
            ->expectsOutputToContain('Lampiran yang akan diantrekan: 2')
            ->assertSuccessful();
        Queue::assertNothingPushed();
        $this->assertNull($legacy[0]->refresh()->pratinjau_status);

        $this->artisan('lampiran:pratinjau')->expectsOutputToContain('diantrekan untuk dibuat pratinjaunya: 2')->assertSuccessful();
        Queue::assertPushed(ConvertAttachmentPreview::class, 2);
        foreach ($legacy as $attachment) {
            $this->assertSame(PreviewStatus::Menunggu, $attachment->refresh()->pratinjau_status);
            Queue::assertPushed(ConvertAttachmentPreview::class, fn ($job) => $job->attachmentId === $attachment->id);
        }

        // Idempoten: menjalankan lagi tidak mengantrekan apa pun.
        $this->artisan('lampiran:pratinjau')->expectsOutputToContain(': 0')->assertSuccessful();
        Queue::assertPushed(ConvertAttachmentPreview::class, 2);

        // --ulang: yang gagal dan yang macet menunggu > 1 jam; yang baru menunggu, siap, PDF, terhapus tidak.
        $this->artisan('lampiran:pratinjau', ['--ulang' => true])->expectsOutputToContain(': 2')->assertSuccessful();
        Queue::assertPushed(ConvertAttachmentPreview::class, 4);
        Queue::assertPushed(ConvertAttachmentPreview::class, fn ($job) => $job->attachmentId === $failed->id);
        Queue::assertPushed(ConvertAttachmentPreview::class, fn ($job) => $job->attachmentId === $stuck->id);
        $failed->refresh();
        $this->assertSame(PreviewStatus::Menunggu, $failed->pratinjau_status);
        $this->assertNull($failed->pratinjau_error);
        $this->assertSame(PreviewStatus::Siap, $ready->refresh()->pratinjau_status);
        $this->assertNull($pdf->refresh()->pratinjau_status);
        $this->assertNull($trashed->refresh()->pratinjau_status);
        $this->assertSame(PreviewStatus::Menunggu, $fresh->refresh()->pratinjau_status);
    }

    public function test_backfill_refuses_when_disabled(): void
    {
        config(['pratinjau.aktif' => false]);

        $this->artisan('lampiran:pratinjau')->assertFailed();
        $this->artisan('lampiran:pratinjau', ['--dry-run' => true])->assertSuccessful();
    }
}
