<?php

namespace App\Http\Modules\Course\Support;

use App\Http\Modules\Course\Exceptions\CourseCopyException;
use App\Http\Modules\Course\Models\Course;
use App\Models\Attachment;
use App\Models\User;
use App\Services\AttachmentService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * Konteks satu proses "Salin course" untuk sumber modul hilir (Contracts\CourseCopySource): course asal dan
 * baru, peta section lama => baru, pergeseran tanggal, dan penyalinan lampiran yang berkasnya tercatat.
 */
final class CourseCopy
{
    /**
     * Tanggal digeser dalam satuan hari utuh di zona ini, sehingga jam dinding (WIB) tetap sama.
     */
    public const string TIMEZONE = 'Asia/Jakarta';

    /**
     * @param  array<string, string>  $sectionMap  id section asal => id section baru
     */
    public function __construct(
        public readonly Course $source,
        public readonly Course $target,
        public readonly User $actor,
        public readonly int $days,
        protected array $sectionMap,
        protected CopiedFiles $files,
        protected AttachmentService $attachments,
    ) {}

    /**
     * Id section asal yang disalin (section aktif course asal).
     *
     * @return list<string>
     */
    public function sourceSectionIds(): array
    {
        return array_keys($this->sectionMap);
    }

    /**
     * Id section baru untuk section asal $sourceSectionId.
     */
    public function sectionId(string $sourceSectionId): string
    {
        return $this->sectionMap[$sourceSectionId]
            ?? throw new InvalidArgumentException("Section {$sourceSectionId} tidak termasuk salinan.");
    }

    /**
     * Geser tanggal sebanyak $days hari kalender (jam dinding WIB tetap), hasil dalam UTC.
     */
    public function shift(?CarbonInterface $at): ?CarbonImmutable
    {
        return $at === null ? null : self::shiftBy($at, $this->days);
    }

    public static function shiftBy(CarbonInterface $at, int $days): CarbonImmutable
    {
        return CarbonImmutable::instance($at)->setTimezone(self::TIMEZONE)->addDays($days)->utc();
    }

    /**
     * Salin lampiran (biasanya relasi `attachments` aktif milik item asal, dimuat sekaligus) menjadi lampiran
     * $to; berkas fisik disalin ke path acak baru di disk yang sama dan tercatat untuk dibersihkan bila gagal.
     *
     * @param  iterable<Attachment>  $attachments
     */
    public function copyAttachments(iterable $attachments, Model $to): void
    {
        foreach ($attachments as $attachment) {
            if (! Storage::disk($attachment->disk)->exists($attachment->path)) {
                throw new CourseCopyException("Berkas lampiran \"{$attachment->nama_asli}\" tidak ditemukan di penyimpanan.");
            }

            $this->attachments->duplicate($attachment, $to, $this->track(...));
        }
    }

    /**
     * Catat berkas yang ditulis (mis. oleh sumber yang menyalin berkas sendiri) agar dihapus bila gagal.
     */
    public function track(string $disk, string $path): void
    {
        $this->files->track($disk, $path);
    }
}
