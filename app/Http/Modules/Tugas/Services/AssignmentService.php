<?php

namespace App\Http\Modules\Tugas\Services;

use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Models\CourseSection;
use App\Http\Modules\Course\Services\CourseSectionService;
use App\Http\Modules\Course\Services\SectionItemService;
use App\Http\Modules\Tugas\Enums\CaraKumpul;
use App\Http\Modules\Tugas\Models\Assignment;
use App\Http\Modules\Tugas\Models\Submission;
use App\Models\Attachment;
use App\Models\User;
use App\Services\AttachmentService;
use App\Services\RichTextSanitizer;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Logika bisnis tugas (docs/RENCANA-LMS.md, bagian Tugas dan penilaian):
 * - instruksi disanitasi di server; berkas instruksi lewat lampiran core (alias "tugas");
 * - urutan berbagi ruang dengan materi di section yang sama (SectionItemService modul Course);
 * - isian yang tidak relevan dengan cara_kumpul dikosongkan (mis. luring tanpa jenis_file);
 * - mengubah tenggat menghitung ulang `terlambat` semua jawaban dari `pertama_dikumpulkan_pada`
 *   (tenggat diperpanjang menghapus tanda terlambat, dipersingkat bisa menambahkannya);
 * - tugas terbit yang belum pernah diumumkan diantrekan untuk notifikasi "tugas baru"
 *   (AssignmentNotificationService; sekali saja, terbit ulang tidak mengumumkan lagi);
 * - hapus = soft delete berantai (lampiran, jawaban, lampiran jawaban), berkas tetap di disk.
 */
class AssignmentService
{
    public function __construct(
        protected SectionItemService $sectionItems,
        protected CourseSectionService $sections,
        protected AttachmentService $attachments,
        protected RichTextSanitizer $sanitizer,
        protected AssignmentNotificationService $notifier,
    ) {}

    /**
     * @param  array<string, mixed>  $data  data tervalidasi AssignmentRequest
     * @param  list<UploadedFile>  $files
     */
    public function create(CourseSection $section, User $actor, array $data, array $files = []): Assignment
    {
        return $this->sectionItems->append($section, function (int $urutan) use ($section, $actor, $data, $files) {
            $assignment = new Assignment;
            $assignment->fill($this->attributes($data));
            $assignment->forceFill([
                'section_id' => $section->id,
                'urutan' => $urutan,
                'dibuat_oleh' => $actor->id,
            ])->save();

            $this->attachments->storeMany($assignment, $files, $actor);
            $this->notifier->queueAnnouncement($assignment);

            return $assignment;
        });
    }

    /**
     * @param  array<string, mixed>  $data  data tervalidasi AssignmentRequest
     * @param  list<UploadedFile>  $files
     */
    public function update(Assignment $assignment, User $actor, array $data, array $files = []): Assignment
    {
        return DB::transaction(function () use ($assignment, $actor, $data, $files) {
            $assignment->fill($this->attributes($data));
            $tenggatChanged = $assignment->isDirty('tenggat');
            $assignment->save();

            if ($tenggatChanged) {
                $this->recomputeLateness($assignment);
            }

            $this->attachments->storeMany($assignment, $files, $actor);
            $this->notifier->queueAnnouncement($assignment);

            return $assignment;
        });
    }

    /**
     * Lepas satu berkas instruksi (soft delete; berkas tetap di disk).
     */
    public function removeFile(Attachment $attachment): void
    {
        $this->attachments->delete($attachment);
    }

    public function setPublished(Assignment $assignment, bool $terbit): Assignment
    {
        $assignment->forceFill(['terbit' => $terbit])->save();
        $this->notifier->queueAnnouncement($assignment);

        return $assignment;
    }

    public function move(Assignment $assignment, string $direction): void
    {
        $section = $assignment->section;

        if ($section) {
            $this->sectionItems->move($section, 'Tugas', $assignment->id, $direction);
        }
    }

    public function delete(Assignment $assignment): void
    {
        $assignment->delete();
    }

    /**
     * Pulihkan beserta lampiran dan jawaban yang terhapus bersamanya.
     */
    public function restore(Assignment $assignment): void
    {
        $assignment->restore();
    }

    /**
     * Tugas terhapus di section aktif course (untuk dipulihkan guru/admin).
     *
     * @return Collection<int, Assignment>
     */
    public function trashedIn(Course $course): Collection
    {
        $sectionIds = $this->sections->forCourse($course, true)->pluck('id');

        return Assignment::onlyTrashed()
            ->whereIn('section_id', $sectionIds)
            ->with('section:id,judul')
            ->latest('deleted_at')
            ->get();
    }

    /**
     * `terlambat` = pertama_dikumpulkan_pada melewati tenggat (sama dengan SubmissionService), untuk
     * semua jawaban tugas ini termasuk yang terhapus; yang belum pernah dikumpulkan tidak terlambat.
     */
    protected function recomputeLateness(Assignment $assignment): void
    {
        $query = fn () => Submission::withTrashed()->where('assignment_id', $assignment->id);

        if ($assignment->tenggat === null) {
            $query()->where('terlambat', true)->update(['terlambat' => false]);

            return;
        }

        $query()->where('pertama_dikumpulkan_pada', '>', $assignment->tenggat)->update(['terlambat' => true]);
        $query()->where(fn ($q) => $q
            ->whereNull('pertama_dikumpulkan_pada')
            ->orWhere('pertama_dikumpulkan_pada', '<=', $assignment->tenggat))
            ->update(['terlambat' => false]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function attributes(array $data): array
    {
        $cara = CaraKumpul::from((string) $data['cara_kumpul']);
        $instruksi = $this->sanitizer->sanitize(is_string($data['instruksi'] ?? null) ? $data['instruksi'] : null);
        $date = fn (string $key) => filled($data[$key] ?? null) ? Carbon::parse((string) $data[$key]) : null;

        $tenggat = $date('tenggat');
        $bolehTerlambat = $cara->isOnline() && $tenggat !== null && (bool) ($data['boleh_terlambat'] ?? false);
        /** @var list<string>|null $jenisFile */
        $jenisFile = $cara->acceptsFiles() && ! empty($data['jenis_file']) ? array_values(array_unique((array) $data['jenis_file'])) : null;

        $attributes = [
            'judul' => (string) $data['judul'],
            'instruksi' => $instruksi !== '' ? $instruksi : null,
            'cara_kumpul' => $cara,
            'dibuka_pada' => $date('dibuka_pada'),
            'tenggat' => $tenggat,
            'boleh_terlambat' => $bolehTerlambat,
            'batas_terlambat' => $bolehTerlambat ? $date('batas_terlambat') : null,
            'nilai_maks' => (int) ($data['nilai_maks'] ?? 100),
            'jenis_file' => $jenisFile,
            'maks_file' => $cara->acceptsFiles() && filled($data['maks_file'] ?? null) ? (int) $data['maks_file'] : null,
        ];

        if (array_key_exists('terbit', $data)) {
            $attributes['terbit'] = (bool) $data['terbit'];
        }

        return $attributes;
    }
}
