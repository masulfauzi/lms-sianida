<?php

namespace App\Http\Modules\Kalender\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Modules\Kalender\Requests\CalendarRangeRequest;
use App\Http\Modules\Kalender\Services\CalendarService;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Halaman kalender (Inertia, tanpa data kejadian) dan data kejadian per rentang tanggal (JSON, dimuat
 * FullCalendar saat tampilan berpindah; pola sama dengan GET /notifikasi/terbaru).
 */
class CalendarController extends Controller
{
    public function __construct(protected CalendarService $calendar) {}

    public function index(): Response
    {
        Gate::authorize('kalender.lihat');

        return Inertia::render('Kalender::Index', [
            'zonaWaktu' => CalendarService::TIMEZONE,
        ]);
    }

    public function events(CalendarRangeRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json($this->calendar->eventsFor($user, $request->from(), $request->to()));
    }
}
