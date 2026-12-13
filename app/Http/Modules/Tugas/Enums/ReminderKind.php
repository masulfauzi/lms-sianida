<?php

namespace App\Http\Modules\Tugas\Enums;

/**
 * Jenis pengingat tenggat (`assignment_reminders.jenis`): 24 jam dan 3 jam sebelum tenggat.
 */
enum ReminderKind: string
{
    case H24 = '24j';
    case H3 = '3j';

    public function hours(): int
    {
        return match ($this) {
            self::H24 => 24,
            self::H3 => 3,
        };
    }

    /**
     * Pengingat yang jatuh tempo bila tenggat tinggal $hoursLeft jam lagi: dalam 3 jam terakhir hanya
     * pengingat 3 jam (pengingat 24 jam yang terlewat tidak dikirim lagi), antara 3 dan 24 jam pengingat
     * 24 jam, selain itu tidak ada. Setelah tenggat tidak pernah ada pengingat.
     */
    public static function dueFor(float $hoursLeft): ?self
    {
        return match (true) {
            $hoursLeft <= 0 => null,
            $hoursLeft <= self::H3->hours() => self::H3,
            $hoursLeft <= self::H24->hours() => self::H24,
            default => null,
        };
    }
}
