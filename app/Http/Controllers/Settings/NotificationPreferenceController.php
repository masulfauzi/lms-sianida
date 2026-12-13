<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\NotificationPreferencesRequest;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pengaturan > Notifikasi: hidup/matikan per jenis notifikasi (bawaan semua hidup).
 */
class NotificationPreferenceController extends Controller
{
    public function __construct(protected NotificationService $notifications) {}

    public function edit(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('settings/Notifications', [
            'preferensi' => $this->notifications->preferencesFor($user),
        ]);
    }

    public function update(NotificationPreferencesRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->notifications->updatePreferences($user, $request->preferences());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pengaturan notifikasi disimpan.']);

        return to_route('notifikasi-pengaturan.edit');
    }
}
