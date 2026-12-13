<?php

namespace App\Http\Modules\Kalender\Tests\Feature;

use App\Enums\Role;
use App\Http\Modules\Kalender\Services\CalendarService;
use App\Http\Modules\Kalender\Support\CalendarEvent;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * Halaman dan endpoint kalender dengan sumber tiruan (tanpa modul hilir). Aturan tampil tenggat tugas
 * diuji di modul Tugas (TugasCalendarTest).
 */
class CalendarTest extends TestCase
{
    use InteractsWithRoles, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncRolesAndPermissions();
        FakeCalendarSource::$events = [];
        FakeCalendarSource::$calls = [];
        CalendarService::register('Zfake', FakeCalendarSource::class);
    }

    protected function tearDown(): void
    {
        CalendarService::unregister('Zfake');

        parent::tearDown();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('kalender.index'))->assertRedirect(route('login'));
        $this->get(route('kalender.kejadian', ['mulai' => '2026-12-01', 'sampai' => '2027-01-01']))->assertRedirect(route('login'));
    }

    public function test_user_without_permission_is_forbidden(): void
    {
        $user = $this->userWithRole(null);

        $this->actingAs($user)->get(route('kalender.index'))->assertForbidden();
        $this->actingAs($user)->getJson(route('kalender.kejadian', ['mulai' => '2026-12-01', 'sampai' => '2027-01-01']))->assertForbidden();
        $this->assertSame([], FakeCalendarSource::$calls);
    }

    public function test_every_role_sees_page_and_sidebar_menu(): void
    {
        foreach ([Role::Admin, Role::Guru, Role::Siswa] as $role) {
            $response = $this->actingAs($this->userWithRole($role))
                ->get(route('kalender.index'))
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->component('Kalender::Index')
                    ->where('zonaWaktu', 'Asia/Jakarta'));

            /** @var list<array{items: list<array{route: string}>}> $menu */
            $menu = $response->viewData('page')['props']['menu'];
            $this->assertContains('kalender.index', array_merge(...array_map(fn (array $group) => array_column($group['items'], 'route'), $menu)));
        }
    }

    public function test_range_is_validated(): void
    {
        $this->actingAs($this->userWithRole(Role::Siswa));

        $invalid = [
            [[], ['mulai', 'sampai']],
            [['mulai' => '2026-12-01'], ['sampai']],
            [['mulai' => '01-12-2026', 'sampai' => '2027-01-01'], ['mulai']],
            [['mulai' => '2026-12-01', 'sampai' => '2026-12-01T00:00:00'], ['sampai']],
            [['mulai' => '2026-12-01', 'sampai' => '2026-12-01'], ['sampai']],
            [['mulai' => '2026-12-01', 'sampai' => '2026-11-01'], ['sampai']],
            [['mulai' => '2026-02-30', 'sampai' => '2026-03-05'], ['mulai']],
            // Lebih dari 93 hari.
            [['mulai' => '2026-12-01', 'sampai' => '2027-03-05'], ['sampai']],
            [['mulai' => ['x'], 'sampai' => '2027-01-01'], ['mulai', 'sampai']],
        ];

        foreach ($invalid as [$query, $errors]) {
            $this->getJson(route('kalender.kejadian', $query))->assertUnprocessable()->assertOnlyJsonValidationErrors($errors);
        }

        $this->assertSame([], FakeCalendarSource::$calls);

        // Tepat 93 hari diterima.
        $this->getJson(route('kalender.kejadian', ['mulai' => '2026-12-01', 'sampai' => '2027-03-04']))->assertOk();
    }

    public function test_range_uses_jakarta_dates_and_end_is_exclusive(): void
    {
        $user = $this->userWithRole(Role::Guru);

        FakeCalendarSource::$events = [
            $this->event('sebelum', '2026-11-30 16:59:59'), // 30 Nov 23.59.59 WIB
            $this->event('awal', '2026-11-30 17:00:00'),    // 1 Des 00.00 WIB
            $this->event('akhir', '2026-12-31 16:59:59'),   // 31 Des 23.59.59 WIB
            $this->event('sesudah', '2026-12-31 17:00:00'), // 1 Jan 00.00 WIB
        ];

        $response = $this->actingAs($user)
            ->getJson(route('kalender.kejadian', ['mulai' => '2026-12-01', 'sampai' => '2027-01-01']))
            ->assertOk();

        $this->assertSame(['awal', 'akhir'], array_column($response->json('events'), 'judul'));
        $this->assertSame('2026-12-01T00:00:00', $response->json('events.0.mulai'));
        $this->assertSame('2026-11-30T17:00:00+00:00', $response->json('events.0.waktu'));

        // Sumber menerima rentang dalam UTC untuk pengguna yang login.
        [$calledUser, $from, $to] = FakeCalendarSource::$calls[0];
        $this->assertTrue($calledUser->is($user));
        $this->assertSame('2026-11-30 17:00:00', $from->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-31 17:00:00', $to->utc()->format('Y-m-d H:i:s'));
    }

    public function test_events_are_sorted_with_stable_course_colours_and_legend(): void
    {
        FakeCalendarSource::$events = [
            $this->event('B', '2026-12-10 05:00:00', 'course-b', 'Biologi'),
            $this->event('A', '2026-12-05 05:00:00', 'course-a', 'Matematika', status: 'belum', menunggu: null),
            $this->event('C', '2026-12-10 05:00:00', 'course-a', 'Matematika', draf: true, menunggu: 3),
        ];

        $response = $this->actingAs($this->userWithRole(Role::Admin))
            ->getJson(route('kalender.kejadian', ['mulai' => '2026-12-01', 'sampai' => '2027-01-01']))
            ->assertOk();

        $this->assertSame(['A', 'B', 'C'], array_column($response->json('events'), 'judul'));
        $this->assertSame([
            ['id' => 'course-b', 'nama' => 'Biologi', 'warna' => CalendarService::colorOf('course-b')],
            ['id' => 'course-a', 'nama' => 'Matematika', 'warna' => CalendarService::colorOf('course-a')],
        ], $response->json('courses'));
        $this->assertSame(CalendarService::colorOf('course-a'), $response->json('events.0.warna'));
        $this->assertSame(CalendarService::colorOf('course-a'), $response->json('events.2.warna'));
        $this->assertSame('belum', $response->json('events.0.status'));
        $this->assertTrue($response->json('events.2.draf'));
        $this->assertSame(3, $response->json('events.2.menunggu'));

        foreach (['course-a', 'course-b', '019b1f7e-0000-7000-8000-000000000000'] as $id) {
            $this->assertSame(CalendarService::colorOf($id), CalendarService::colorOf($id));
            $this->assertGreaterThanOrEqual(0, CalendarService::colorOf($id));
            $this->assertLessThan(CalendarService::COLORS, CalendarService::colorOf($id));
        }
    }

    protected function event(string $judul, string $utc, string $courseId = 'course-a', string $course = 'Matematika', bool $draf = false, ?string $status = null, ?int $menunggu = null): CalendarEvent
    {
        return new CalendarEvent(
            id: 'fake:'.$judul,
            jenis: 'tenggat',
            judul: $judul,
            waktu: CarbonImmutable::parse($utc, 'UTC'),
            url: '/fake/'.$judul,
            courseId: $courseId,
            courseNama: $course,
            draf: $draf,
            status: $status,
            statusLabel: $status,
            menunggu: $menunggu,
        );
    }
}
