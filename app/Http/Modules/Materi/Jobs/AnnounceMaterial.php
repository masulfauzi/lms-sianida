<?php

namespace App\Http\Modules\Materi\Jobs;

use App\Http\Modules\Materi\Services\MaterialNotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Umumkan materi baru ke semua siswa anggota (fan-out di antrean, per 200 penerima, satu transaksi).
 */
class AnnounceMaterial implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(public string $materialId) {}

    public function handle(MaterialNotificationService $notifier): void
    {
        $notifier->announce($this->materialId);
    }
}
