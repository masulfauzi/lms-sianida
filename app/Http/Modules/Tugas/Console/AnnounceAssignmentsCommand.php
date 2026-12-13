<?php

namespace App\Http\Modules\Tugas\Console;

use App\Http\Modules\Tugas\Services\AssignmentNotificationService;
use Illuminate\Console\Command;

/**
 * Dijadwalkan tiap jam (TugasServiceProvider): umumkan tugas terbit yang baru terlihat siswa
 * (section dibuka, tampil_mulai/dibuka_pada tercapai, course diterbitkan) dan belum pernah diumumkan.
 */
class AnnounceAssignmentsCommand extends Command
{
    protected $signature = 'tugas:umumkan';

    protected $description = 'Antrekan notifikasi tugas baru untuk tugas terbit yang kini terlihat siswa';

    public function handle(AssignmentNotificationService $notifier): int
    {
        $this->info("Tugas diantrekan untuk diumumkan: {$notifier->queuePendingAnnouncements()}");

        return self::SUCCESS;
    }
}
