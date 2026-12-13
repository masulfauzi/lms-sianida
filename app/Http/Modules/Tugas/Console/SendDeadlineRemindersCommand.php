<?php

namespace App\Http\Modules\Tugas\Console;

use App\Http\Modules\Tugas\Services\AssignmentNotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Date;

/**
 * Dijadwalkan tiap jam (TugasServiceProvider): antrekan pengingat tenggat 24 jam dan 3 jam.
 */
class SendDeadlineRemindersCommand extends Command
{
    protected $signature = 'tugas:pengingat-tenggat';

    protected $description = 'Antrekan pengingat tenggat tugas (24 jam dan 3 jam sebelum tenggat)';

    public function handle(AssignmentNotificationService $notifier): int
    {
        $this->info("Tugas dengan pengingat diantrekan: {$notifier->queueDueReminders(Date::now())}");

        return self::SUCCESS;
    }
}
