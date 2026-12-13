<?php

namespace App\Http\Modules\Materi\Console;

use App\Http\Modules\Materi\Services\MaterialNotificationService;
use Illuminate\Console\Command;

/**
 * Dijadwalkan tiap jam (MateriServiceProvider): umumkan materi terbit yang baru terlihat siswa
 * (section dibuka/tampil_mulai tercapai, course diterbitkan) dan belum pernah diumumkan.
 */
class AnnounceMaterialsCommand extends Command
{
    protected $signature = 'materi:umumkan';

    protected $description = 'Antrekan notifikasi materi baru untuk materi terbit yang kini terlihat siswa';

    public function handle(MaterialNotificationService $notifier): int
    {
        $this->info("Materi diantrekan untuk diumumkan: {$notifier->queuePendingAnnouncements()}");

        return self::SUCCESS;
    }
}
