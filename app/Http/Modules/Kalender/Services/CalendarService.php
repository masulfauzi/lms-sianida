<?php

namespace App\Http\Modules\Kalender\Services;

use App\Http\Modules\Kalender\Contracts\CalendarEventSource;
use App\Http\Modules\Kalender\Support\CalendarEvent;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Kalender tenggat (docs/RENCANA-FITUR-2.md Tahap C). Menggabungkan kejadian dari sumber yang
 * didaftarkan modul hilir dari service provider-nya:
 * `CalendarService::register('Tugas', AssignmentCalendarEvents::class)`.
 *
 * Tanggal di UI dan rentang permintaan memakai Asia/Jakarta (WIB); waktu disimpan UTC.
 */
class CalendarService
{
    public const string TIMEZONE = 'Asia/Jakarta';

    /** Rentang permintaan maksimum (hari), cukup untuk tampilan bulan (6 minggu) dan agenda. */
    public const int MAX_RANGE_DAYS = 93;

    /** Jumlah warna course di frontend (Components/colors.ts). */
    public const int COLORS = 10;

    /**
     * @var array<string, class-string<CalendarEventSource>>
     */
    protected static array $sources = [];

    /**
     * Idempoten (aman dipanggil setiap boot aplikasi).
     *
     * @param  class-string<CalendarEventSource>  $source
     */
    public static function register(string $modul, string $source): void
    {
        static::$sources[$modul] = $source;
    }

    /**
     * Lepas sumber (mis. di test yang mendaftarkan sumber tiruan).
     */
    public static function unregister(string $modul): void
    {
        unset(static::$sources[$modul]);
    }

    /**
     * Kejadian semua sumber pada [$from, $to), urut waktu lalu judul, beserta legenda course.
     *
     * @return array{
     *     events: list<array{id: string, jenis: string, judul: string, waktu: string, mulai: string, url: string, course_id: string, course: string, warna: int, draf: bool, status: string|null, status_label: string|null, menunggu: int|null}>,
     *     courses: list<array{id: string, nama: string, warna: int}>
     * }
     */
    public function eventsFor(User $user, CarbonImmutable $from, CarbonImmutable $to): array
    {
        ksort(static::$sources);

        $events = [];

        foreach (static::$sources as $class) {
            /** @var CalendarEventSource $source */
            $source = app($class);

            foreach ($source->eventsFor($user, $from, $to) as $event) {
                if ($event->waktu->gte($from) && $event->waktu->lt($to)) {
                    $events[] = $event;
                }
            }
        }

        usort($events, fn (CalendarEvent $a, CalendarEvent $b) => [$a->waktu->getTimestamp(), $a->judul, $a->id]
            <=> [$b->waktu->getTimestamp(), $b->judul, $b->id]);

        $courses = [];

        foreach ($events as $event) {
            $courses[$event->courseId] ??= ['id' => $event->courseId, 'nama' => $event->courseNama, 'warna' => self::colorOf($event->courseId)];
        }

        usort($courses, fn (array $a, array $b) => [$a['nama'], $a['id']] <=> [$b['nama'], $b['id']]);

        return [
            'events' => array_map(fn (CalendarEvent $e) => [
                'id' => $e->id,
                'jenis' => $e->jenis,
                'judul' => $e->judul,
                'waktu' => $e->waktu->toIso8601String(),
                // Jam dinding WIB tanpa offset, untuk FullCalendar (timeZone Asia/Jakarta tanpa plugin).
                'mulai' => CarbonImmutable::instance($e->waktu)->setTimezone(self::TIMEZONE)->format('Y-m-d\TH:i:s'),
                'url' => $e->url,
                'course_id' => $e->courseId,
                'course' => $e->courseNama,
                'warna' => self::colorOf($e->courseId),
                'draf' => $e->draf,
                'status' => $e->status,
                'status_label' => $e->statusLabel,
                'menunggu' => $e->menunggu,
            ], $events),
            'courses' => $courses,
        ];
    }

    /**
     * Indeks warna stabil per course (0..COLORS-1), sama di setiap rentang dan sesi.
     */
    public static function colorOf(string $courseId): int
    {
        return crc32($courseId) % self::COLORS;
    }
}
