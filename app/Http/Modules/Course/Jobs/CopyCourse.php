<?php

namespace App\Http\Modules\Course\Jobs;

use App\Http\Modules\Course\Exceptions\CourseCopyException;
use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Notifications\SalinanCourseNotification;
use App\Http\Modules\Course\Services\CourseCopyService;
use App\Http\Modules\Periode\Services\TahunAjaranService;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Salin course di antrean (CourseCopyService::copy), lalu beri tahu peminta lewat notifikasi `course.salinan`.
 *
 * Satu percobaan saja ($tries = 1): salinan membuat course baru, jadi mengulang setelah kegagalan yang tidak
 * pasti (mis. worker mati setelah commit) bisa menghasilkan dua course. Kegagalan sudah atomik (transaksi +
 * berkas dibersihkan), sehingga pengguna cukup mengirim ulang setelah menerima notifikasi gagal. Kegagalan di
 * handle() ditangkap dan diberitahukan di sana; failed() menangani sisanya (mis. batas waktu).
 */
class CopyCourse implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1800;

    public bool $failOnTimeout = true;

    /**
     * @param  array{tahun_ajaran_id: string, nama: string, kode?: string|null, guru_ids: list<string>}  $data
     */
    public function __construct(
        public string $sourceId,
        public string $requesterId,
        public array $data,
    ) {}

    public function handle(CourseCopyService $service): void
    {
        try {
            $actor = User::query()->find($this->requesterId);

            if ($actor === null) {
                return;
            }

            try {
                $course = $service->copy($this->sourceId, $actor, $this->data);
            } catch (Throwable $e) {
                if (! $e instanceof CourseCopyException) {
                    report($e);
                }

                $this->notifyFailure($e instanceof CourseCopyException ? $e->getMessage() : null);

                return;
            }

            $actor->notify(new SalinanCourseNotification(
                berhasil: true,
                sourceId: $this->sourceId,
                sourceNama: $this->sourceNama(),
                courseId: $course->id,
                nama: $course->nama,
                tahunAjaran: (string) $service->periodeOf($course)?->nama,
            ));
        } finally {
            $service->release($this->sourceId, $this->requesterId);
        }
    }

    public function failed(?Throwable $exception): void
    {
        app(CourseCopyService::class)->release($this->sourceId, $this->requesterId);
        $this->notifyFailure(null);
    }

    protected function notifyFailure(?string $reason): void
    {
        User::query()->find($this->requesterId)?->notify(new SalinanCourseNotification(
            berhasil: false,
            sourceId: $this->sourceId,
            sourceNama: $this->sourceNama(),
            courseId: null,
            nama: $this->data['nama'],
            tahunAjaran: (string) app(TahunAjaranService::class)
                ->find($this->data['tahun_ajaran_id'])?->nama,
            alasan: $reason ?? 'Terjadi kesalahan saat menyalin. Tidak ada yang tersimpan; silakan coba lagi.',
        ));
    }

    protected function sourceNama(): string
    {
        return (string) Course::withTrashed()->whereKey($this->sourceId)->value('nama');
    }
}
