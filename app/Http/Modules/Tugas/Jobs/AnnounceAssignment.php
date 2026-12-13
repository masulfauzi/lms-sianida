<?php

namespace App\Http\Modules\Tugas\Jobs;

use App\Http\Modules\Tugas\Services\AssignmentNotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Umumkan tugas baru ke semua siswa anggota (fan-out di antrean, per 200 penerima, satu transaksi:
 * gagal di tengah = tidak ada yang terkirim dan job diulang).
 */
class AnnounceAssignment implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(public string $assignmentId) {}

    public function handle(AssignmentNotificationService $notifier): void
    {
        $notifier->announce($this->assignmentId);
    }
}
