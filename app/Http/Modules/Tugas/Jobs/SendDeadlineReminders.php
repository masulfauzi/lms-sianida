<?php

namespace App\Http\Modules\Tugas\Jobs;

use App\Http\Modules\Tugas\Enums\ReminderKind;
use App\Http\Modules\Tugas\Services\AssignmentNotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Pengingat tenggat satu tugas (24 jam / 3 jam) ke siswa yang belum mengumpulkan. Aman diulang:
 * index unik assignment_reminders mencegah pengingat ganda.
 */
class SendDeadlineReminders implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(public string $assignmentId, public ReminderKind $kind) {}

    public function handle(AssignmentNotificationService $notifier): void
    {
        $notifier->sendReminders($this->assignmentId, $this->kind);
    }
}
