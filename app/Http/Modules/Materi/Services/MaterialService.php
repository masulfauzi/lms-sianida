<?php

namespace App\Http\Modules\Materi\Services;

use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Models\CourseSection;
use App\Http\Modules\Course\Services\CourseSectionService;
use App\Http\Modules\Course\Services\SectionItemService;
use App\Http\Modules\Materi\Enums\MaterialType;
use App\Http\Modules\Materi\Models\Material;
use App\Models\Attachment;
use App\Models\User;
use App\Services\AttachmentService;
use App\Services\RichTextSanitizer;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Logika bisnis materi (docs/RENCANA-LMS.md, bagian Materi):
 * - isi teks selalu disanitasi di server sebelum disimpan;
 * - urutan berbagi ruang dengan tugas di section yang sama (SectionItemService modul Course);
 * - materi berjenis berkas selalu punya minimal satu lampiran aktif;
 * - materi terbit yang belum pernah diumumkan diantrekan untuk notifikasi "materi baru"
 *   (MaterialNotificationService; sekali saja, terbit ulang tidak mengumumkan lagi);
 * - hapus = soft delete berantai (lampiran dan catatan baca ikut), berkas tetap di disk.
 */
class MaterialService
{
    public function __construct(
        protected SectionItemService $sectionItems,
        protected CourseSectionService $sections,
        protected AttachmentService $attachments,
        protected RichTextSanitizer $sanitizer,
        protected MaterialNotificationService $notifier,
    ) {}

    /**
     * @param  array{judul: string, jenis: string, isi?: string|null, url?: string|null, terbit?: bool}  $data
     * @param  list<UploadedFile>  $files
     */
    public function create(CourseSection $section, User $actor, array $data, array $files = []): Material
    {
        $jenis = MaterialType::from($data['jenis']);

        if ($jenis === MaterialType::File && $files === []) {
            throw ValidationException::withMessages(['berkas' => 'Unggah minimal satu berkas.']);
        }

        return $this->sectionItems->append($section, function (int $urutan) use ($section, $actor, $data, $jenis, $files) {
            $material = new Material;
            $material->fill($this->attributes($jenis, $data));
            $material->forceFill([
                'section_id' => $section->id,
                'jenis' => $jenis,
                'urutan' => $urutan,
                'dibuat_oleh' => $actor->id,
            ])->save();

            if ($jenis === MaterialType::File) {
                $this->attachments->storeMany($material, $files, $actor);
            }

            $this->notifier->queueAnnouncement($material);

            return $material;
        });
    }

    /**
     * Jenis materi tidak bisa diubah setelah dibuat.
     *
     * @param  array{judul: string, isi?: string|null, url?: string|null, terbit?: bool}  $data
     * @param  list<UploadedFile>  $files
     */
    public function update(Material $material, User $actor, array $data, array $files = []): Material
    {
        return DB::transaction(function () use ($material, $actor, $data, $files) {
            $material->update($this->attributes($material->jenis, $data));

            if ($material->jenis === MaterialType::File && $files !== []) {
                $this->attachments->storeMany($material, $files, $actor);
            }

            $this->notifier->queueAnnouncement($material);

            return $material;
        });
    }

    /**
     * @param  list<UploadedFile>  $files
     */
    public function addFiles(Material $material, User $actor, array $files): void
    {
        if ($material->jenis !== MaterialType::File) {
            throw ValidationException::withMessages(['berkas' => 'Berkas hanya untuk materi berjenis berkas.']);
        }

        DB::transaction(fn () => $this->attachments->storeMany($material, $files, $actor));
    }

    /**
     * Lepas satu berkas (soft delete; berkas tetap di disk). Berkas terakhir tidak bisa dilepas.
     */
    public function removeFile(Material $material, Attachment $attachment): void
    {
        DB::transaction(function () use ($material, $attachment) {
            Material::query()->whereKey($material->id)->lockForUpdate()->first(['id']);

            if ($material->attachments()->count() <= 1) {
                throw ValidationException::withMessages(['berkas' => 'Materi berkas harus punya minimal satu berkas. Unggah berkas pengganti dulu.']);
            }

            $this->attachments->delete($attachment);
        });
    }

    public function setPublished(Material $material, bool $terbit): Material
    {
        $material->forceFill(['terbit' => $terbit])->save();
        $this->notifier->queueAnnouncement($material);

        return $material;
    }

    public function move(Material $material, string $direction): void
    {
        $section = $material->section;

        if ($section) {
            $this->sectionItems->move($section, 'Materi', $material->id, $direction);
        }
    }

    public function delete(Material $material): void
    {
        $material->delete();
    }

    /**
     * Pulihkan beserta lampiran dan catatan baca yang terhapus bersamanya. Materi kembali ke
     * posisinya semula bila masih kosong; urutan tidak dinormalkan ulang.
     */
    public function restore(Material $material): void
    {
        $material->restore();
    }

    /**
     * Materi terhapus di section aktif course (untuk dipulihkan guru/admin).
     *
     * @return Collection<int, Material>
     */
    public function trashedIn(Course $course): Collection
    {
        $sectionIds = $this->sections->forCourse($course, true)->pluck('id');

        return Material::onlyTrashed()
            ->whereIn('section_id', $sectionIds)
            ->with('section:id,judul')
            ->latest('deleted_at')
            ->get();
    }

    /**
     * @param  array{judul: string, isi?: string|null, url?: string|null, terbit?: bool}  $data
     * @return array{judul: string, isi: string|null, url: string|null, terbit?: bool}
     */
    protected function attributes(MaterialType $jenis, array $data): array
    {
        $isi = $this->sanitizer->sanitize($data['isi'] ?? null);

        $attributes = [
            'judul' => $data['judul'],
            'isi' => $isi !== '' ? $isi : null,
            'url' => in_array($jenis, [MaterialType::Tautan, MaterialType::Video], true) ? ($data['url'] ?? null) : null,
        ];

        if (array_key_exists('terbit', $data)) {
            $attributes['terbit'] = (bool) $data['terbit'];
        }

        return $attributes;
    }
}
