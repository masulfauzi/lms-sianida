<?php

namespace App\Http\Modules\Tugas\Notifications;

use App\Http\Modules\Tugas\Enums\ReminderKind;
use Carbon\CarbonImmutable;

/**
 * Siswa yang belum mengumpulkan: pengingat 24 jam / 3 jam sebelum tenggat. Dikirim dari job
 * SendDeadlineReminders (sudah di antrean). Waktu disimpan UTC; teks memakai Asia/Jakarta (WIB).
 */
class PengingatTenggatNotification extends AssignmentNotification
{
    public function __construct(
        string $assignmentId,
        string $judul,
        string $courseNama,
        public string $tenggat,
        public ReminderKind $kind,
    ) {
        parent::__construct($assignmentId, $judul, $courseNama);
    }

    public static function type(): string
    {
        return 'tugas.pengingat';
    }

    protected function payload(): array
    {
        /** @var CarbonImmutable $tenggat */
        $tenggat = (new CarbonImmutable($this->tenggat))->setTimezone('Asia/Jakarta')->locale('id');

        return [
            ...$this->base(
                "Tenggat kurang dari {$this->kind->hours()} jam",
                "{$this->judul} — {$this->courseNama}: tenggat {$tenggat->translatedFormat('l, j F Y H.i')} WIB.",
            ),
            'tenggat' => $this->tenggat,
            'pengingat' => $this->kind->value,
        ];
    }
}
