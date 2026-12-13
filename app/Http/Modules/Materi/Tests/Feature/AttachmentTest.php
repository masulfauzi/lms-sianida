<?php

namespace App\Http\Modules\Materi\Tests\Feature;

use App\Http\Modules\Course\Models\CourseSection;
use App\Http\Modules\Materi\Models\Material;
use App\Models\Attachment;
use App\Models\User;
use App\Services\AttachmentService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lampiran (core) lewat materi: validasi unggahan, penyimpanan privat, header unduhan, morph map,
 * dan berkas tetap ada saat soft delete.
 */
class AttachmentTest extends MateriTestCase
{
    protected User $guru;

    protected User $siswa;

    protected CourseSection $section;

    protected function setUp(): void
    {
        parent::setUp();

        $this->guru = $this->guru();
        $this->siswa = $this->siswa();
        $this->section = $this->section($this->course($this->guru, [$this->siswa]));
    }

    /**
     * @return TestResponse<Response>
     */
    protected function upload(UploadedFile $file): TestResponse
    {
        return $this->actingAs($this->guru)->post(route('materi.store', [$this->section->course_id, $this->section]), [
            'judul' => 'Berkas',
            'jenis' => 'file',
            'berkas' => [$file],
        ]);
    }

    public function test_allowed_files_are_stored_privately_with_random_names(): void
    {
        foreach ([$this->pdf('Bab 1.pdf'), $this->png('Diagram.PNG'), $this->docx('Lembar kerja.docx'), UploadedFile::fake()->createWithContent('catatan.txt', "halo\n")] as $file) {
            $this->upload($file)->assertSessionHasNoErrors();
        }

        $attachments = Attachment::query()->orderBy('created_at')->get();
        $this->assertCount(4, $attachments);
        $this->assertSame(['Bab 1.pdf', 'Diagram.PNG', 'Lembar kerja.docx', 'catatan.txt'], $attachments->pluck('nama_asli')->all());
        $this->assertSame(['application/pdf', 'image/png', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'text/plain'], $attachments->pluck('mime')->all());

        foreach ($attachments as $attachment) {
            $this->assertSame('lampiran', $attachment->disk);
            $this->assertSame(Material::MORPH_ALIAS, $attachment->attachable_type, 'Alias morph, bukan nama kelas.');
            $this->assertMatchesRegularExpression('#^\d{4}/\d{2}/[A-Za-z0-9]{40}$#', $attachment->path);
            $this->assertStringNotContainsString($attachment->nama_asli, $attachment->path);
            $this->assertSame($this->guru->id, $attachment->diunggah_oleh);
            Storage::disk('lampiran')->assertExists($attachment->path);
            $this->assertGreaterThan(0, $attachment->ukuran);
        }

        $this->assertFalse(DB::table('attachments')->where('attachable_type', 'like', '%\\\\%')->exists());
    }

    public function test_disallowed_extensions_are_rejected(): void
    {
        foreach (['skrip.php', 'halaman.html', 'gambar.svg', 'program.exe', 'tanpa-ekstensi', 'arsip.tar'] as $name) {
            $this->upload(UploadedFile::fake()->createWithContent($name, self::PDF))->assertSessionHasErrors('berkas.0');
        }

        $this->assertSame(0, Attachment::query()->count());
        $this->assertSame(0, Material::query()->count());
        $this->assertSame([], Storage::disk('lampiran')->allFiles());
    }

    public function test_spoofed_content_is_rejected_whatever_the_client_mime(): void
    {
        $cases = [
            // Ekstensi diizinkan, isi tidak cocok.
            new UploadedFile($this->tempFile("<?php system(\$_GET['c']); ?>"), 'modul.pdf', 'application/pdf', null, true),
            new UploadedFile($this->tempFile('<html><script>alert(1)</script></html>'), 'foto.png', 'image/png', null, true),
            new UploadedFile($this->tempFile('<html><body>hai</body></html>'), 'catatan.txt', 'text/plain', null, true),
            // PNG asli tetapi diberi nama .pdf.
            new UploadedFile($this->tempFile((string) base64_decode(self::PNG_BASE64)), 'laporan.pdf', 'application/pdf', null, true),
            // ZIP biasa diberi nama .docx bukan masalah keamanan, tetapi PDF diberi nama .docx ditolak.
            new UploadedFile($this->tempFile(self::PDF), 'tugas.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', null, true),
        ];

        foreach ($cases as $file) {
            $this->upload($file)->assertSessionHasErrors('berkas.0');
        }

        $this->assertSame(0, Attachment::query()->count());
    }

    public function test_size_limit_is_configurable(): void
    {
        config(['lampiran.maks_kb' => 1]);

        $big = UploadedFile::fake()->createWithContent('besar.pdf', self::PDF.str_repeat('%', 2048));
        $this->upload($big)->assertSessionHasErrors('berkas.0');

        $this->upload($this->pdf())->assertSessionHasNoErrors();
    }

    public function test_default_limits(): void
    {
        $this->assertSame(20 * 1024, config('lampiran.maks_kb'));
        $this->assertSame(
            ['pdf', 'ppt', 'pptx', 'doc', 'docx', 'xls', 'xlsx', 'odt', 'odp', 'ods', 'txt', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'zip', 'mp4'],
            config('lampiran.ekstensi'),
        );
    }

    public function test_allowed_extensions_are_configurable(): void
    {
        config(['lampiran.ekstensi' => ['png']]);

        $this->upload($this->pdf())->assertSessionHasErrors('berkas.0');
        $this->upload($this->png())->assertSessionHasNoErrors();
    }

    public function test_too_many_files_in_one_upload_are_rejected(): void
    {
        config(['lampiran.maks_per_unggah' => 2]);

        $this->actingAs($this->guru)->post(route('materi.store', [$this->section->course_id, $this->section]), [
            'judul' => 'Banyak',
            'jenis' => 'file',
            'berkas' => [$this->pdf('a.pdf'), $this->pdf('b.pdf'), $this->pdf('c.pdf')],
        ])->assertSessionHasErrors('berkas');
    }

    public function test_download_headers_for_attachment_disposition(): void
    {
        [, $attachment] = $this->fileMaterial($this->section, $this->guru, $this->docx('Lembar "kerja" – bab 1.docx'));

        $response = $this->actingAs($this->siswa)->get(route('lampiran.unduh', $attachment));

        $response->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Type', 'application/octet-stream');

        $disposition = (string) $response->headers->get('Content-Disposition');
        $this->assertStringStartsWith('attachment;', $disposition);
        $this->assertStringContainsString("filename*=utf-8''Lembar%20%22kerja%22%20%E2%80%93%20bab%201.docx", $disposition);
        $this->assertStringContainsString('filename="Lembar _kerja_ - bab 1.docx"', $disposition);
        $this->assertStringNotContainsString($attachment->path, $disposition);
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        $this->assertSame((string) Storage::disk('lampiran')->get($attachment->path), $response->streamedContent());
    }

    public function test_pdf_and_images_are_inline(): void
    {
        [, $pdf] = $this->fileMaterial($this->section, $this->guru, $this->pdf('Ringkasan.pdf'));
        [, $png] = $this->fileMaterial($this->section, $this->guru, $this->png('foto.png'));
        [, $txt] = $this->fileMaterial($this->section, $this->guru, UploadedFile::fake()->createWithContent('a.txt', 'teks'));

        $this->actingAs($this->siswa);

        $this->get(route('lampiran.unduh', $pdf))
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('inline;', (string) $this->get(route('lampiran.unduh', $pdf))->headers->get('Content-Disposition'));
        $this->get(route('lampiran.unduh', $png))->assertHeader('Content-Type', 'image/png');
        $this->assertStringStartsWith('attachment;', (string) $this->get(route('lampiran.unduh', $txt))->headers->get('Content-Disposition'));
    }

    public function test_unsafe_original_names_are_cleaned(): void
    {
        $this->assertSame('_.._etc_passwd.pdf', AttachmentService::cleanName('../../etc/passwd.pdf'));
        $this->assertSame('a_b.pdf', AttachmentService::cleanName('a\\b.pdf'));
        $this->assertSame('ab.pdf', AttachmentService::cleanName("a\r\nb.pdf"));
        $this->assertSame('berkas', AttachmentService::cleanName('   '));
        $this->assertSame(255, mb_strlen(AttachmentService::cleanName(str_repeat('a', 300).'.pdf')));
        $this->assertStringEndsWith('.pdf', AttachmentService::cleanName(str_repeat('a', 300).'.pdf'));
    }

    public function test_missing_attachment_and_invalid_id_are_404(): void
    {
        $this->actingAs($this->guru)->get('/lampiran/01936d2f-0000-7000-8000-000000000000')->assertNotFound();
        $this->actingAs($this->guru)->get('/lampiran/bukan-uuid')->assertNotFound();
    }

    public function test_files_stay_on_soft_delete_and_are_removed_on_force_delete(): void
    {
        [$material, $attachment] = $this->fileMaterial($this->section, $this->guru);

        $material->delete();
        $this->assertSoftDeleted($attachment);
        Storage::disk('lampiran')->assertExists($attachment->path);

        $attachment->refresh()->forceDelete();
        $this->assertModelMissing($attachment);
        Storage::disk('lampiran')->assertMissing($attachment->path);
    }

    public function test_storing_for_unregistered_model_is_refused(): void
    {
        $this->expectException(LogicException::class);

        app(AttachmentService::class)->store($this->guru, $this->pdf(), $this->guru);
    }

    protected function tempFile(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'upl');
        file_put_contents($path, $contents);

        return $path;
    }
}
