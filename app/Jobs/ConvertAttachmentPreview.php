<?php

namespace App\Jobs;

use App\Exceptions\PreviewConversionException;
use App\Services\AttachmentPreviewService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Queue\TimeoutExceededException;
use Throwable;

/**
 * Konversi satu lampiran Office menjadi pratinjau PDF lewat Gotenberg (AttachmentPreviewService::convert).
 *
 * Diantrekan setelah transaksi pemanggil di-commit (lampiran pasti sudah ada; bila transaksi batal, job
 * ikut batal). Kegagalan sementara dicoba lagi dengan jeda (`pratinjau.jeda`) sampai `pratinjau.percobaan`
 * kali lewat release(), sehingga job tidak pernah melempar exception untuk kasus yang sudah dikenali;
 * percobaan terakhir atau kegagalan permanen menandai pratinjau `gagal` dengan alasan yang bisa dibaca.
 * failed() menangani sisanya (mis. batas waktu job).
 */
class ConvertAttachmentPreview implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries;

    public int $timeout;

    public bool $failOnTimeout = true;

    public function __construct(public string $attachmentId)
    {
        $this->tries = max(1, (int) config('pratinjau.percobaan', 3));
        $this->timeout = max(10, (int) config('pratinjau.timeout', 55) + 15);
    }

    public function handle(AttachmentPreviewService $previews): void
    {
        try {
            $previews->convert($this->attachmentId);
        } catch (PreviewConversionException $e) {
            if ($e->retryable && $this->attempts() < $this->tries) {
                $this->release($this->delayFor($this->attempts()));

                return;
            }

            $previews->markFailed($this->attachmentId, $e->getMessage());
        }
    }

    public function failed(?Throwable $exception): void
    {
        $timedOut = $exception === null
            || $exception instanceof TimeoutExceededException
            || $exception instanceof MaxAttemptsExceededException;

        app(AttachmentPreviewService::class)->markFailed(
            $this->attachmentId,
            $timedOut ? 'Pembuatan pratinjau melebihi batas waktu.' : 'Terjadi kesalahan saat membuat pratinjau.',
        );
    }

    /**
     * Jeda sebelum percobaan berikutnya (detik), dari daftar `pratinjau.jeda`.
     */
    public function delayFor(int $attempt): int
    {
        /** @var list<int> $delays */
        $delays = array_values((array) config('pratinjau.jeda', [30, 120]));

        if ($delays === []) {
            return 0;
        }

        return (int) ($delays[$attempt - 1] ?? $delays[array_key_last($delays)]);
    }
}
