<?php

namespace App\Http\Modules\Kalender\Tests\Feature;

use App\Http\Modules\Kalender\Contracts\CalendarEventSource;
use App\Http\Modules\Kalender\Support\CalendarEvent;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Sumber tiruan: mengembalikan semua kejadian apa adanya (CalendarService tetap menyaring rentang).
 */
class FakeCalendarSource implements CalendarEventSource
{
    /** @var list<CalendarEvent> */
    public static array $events = [];

    /** @var list<array{0: User, 1: CarbonImmutable, 2: CarbonImmutable}> */
    public static array $calls = [];

    public function eventsFor(User $user, CarbonImmutable $from, CarbonImmutable $to): iterable
    {
        self::$calls[] = [$user, $from, $to];

        return self::$events;
    }
}
