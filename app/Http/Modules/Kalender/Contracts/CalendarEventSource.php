<?php

namespace App\Http\Modules\Kalender\Contracts;

use App\Http\Modules\Kalender\Support\CalendarEvent;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Sumber kejadian kalender yang didaftarkan modul hilir lewat CalendarService::register()
 * (mis. Tugas: tenggat tugas). Kalender tidak mengenal modul hilir; ia hanya menggabungkan kejadian
 * dari semua sumber, sehingga dependensi tetap satu arah (Tugas -> Kalender).
 */
interface CalendarEventSource
{
    /**
     * Kejadian yang boleh dilihat $user (sudah disaring sesuai aturan tampil modul dan periode aktif
     * sesinya) dengan waktu di [$from, $to). Jumlah query tetap, tidak bergantung jumlah kejadian.
     *
     * @return iterable<CalendarEvent>
     */
    public function eventsFor(User $user, CarbonImmutable $from, CarbonImmutable $to): iterable;
}
