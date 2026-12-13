<?php

namespace App\Http\Modules\Materi\Tests\Feature;

use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Models\CourseSection;
use App\Http\Modules\Course\Tests\Feature\CourseTestCase;
use App\Http\Modules\Materi\Enums\MaterialType;
use App\Http\Modules\Materi\Models\Material;
use App\Models\Attachment;
use App\Models\User;
use App\Services\AttachmentService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

/**
 * Dasar test modul Materi: periode dari CourseTestCase dan disk lampiran palsu.
 */
abstract class MateriTestCase extends CourseTestCase
{
    /** PDF minimal (dideteksi finfo sebagai application/pdf). */
    protected const string PDF = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";

    /** PNG 1x1. */
    protected const string PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('lampiran');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function section(Course $course, array $attributes = []): CourseSection
    {
        return CourseSection::factory()->for($course)->create(['urutan' => 1, ...$attributes]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function material(CourseSection $section, array $attributes = [], ?User $creator = null): Material
    {
        return Material::factory()->create([
            'section_id' => $section->id,
            'dibuat_oleh' => $creator === null ? User::factory() : $creator->id,
            ...$attributes,
        ]);
    }

    protected function pdf(string $name = 'modul.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, self::PDF);
    }

    protected function png(string $name = 'gambar.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, (string) base64_decode(self::PNG_BASE64));
    }

    /**
     * DOCX minimal yang valid (zip OOXML).
     */
    protected function docx(string $name = 'tugas.docx'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'docx');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"/>');
        $zip->addFromString('word/document.xml', '<?xml version="1.0" encoding="UTF-8"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body/></w:document>');
        $zip->close();

        return UploadedFile::fake()->createWithContent($name, (string) file_get_contents($path));
    }

    /**
     * Materi berjenis berkas dengan lampiran tersimpan lewat AttachmentService.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{Material, Attachment}
     */
    protected function fileMaterial(CourseSection $section, User $uploader, ?UploadedFile $file = null, array $attributes = []): array
    {
        $material = $this->material($section, ['jenis' => MaterialType::File, 'isi' => null, ...$attributes], $uploader);
        $attachment = app(AttachmentService::class)->store($material, $file ?? $this->pdf(), $uploader);

        return [$material, $attachment];
    }
}
