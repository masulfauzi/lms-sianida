<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Lonceng dan halaman notifikasi. Setiap pengguna hanya mengakses notifikasinya sendiri:
 * notifikasi dicari lewat relasi milik pengguna yang login, sehingga milik orang lain = 404.
 */
class NotificationController extends Controller
{
    public function __construct(protected NotificationService $notifications) {}

    public function index(Request $request): Response
    {
        $user = $this->user($request);

        return Inertia::render('notifikasi/Index', [
            'notifikasi' => $this->notifications->paginate($user),
        ]);
    }

    /**
     * 10 notifikasi terbaru untuk dropdown lonceng (dimuat saat dropdown dibuka).
     */
    public function latest(Request $request): JsonResponse
    {
        $user = $this->user($request);

        return response()->json([
            'items' => $this->notifications->latest($user),
            'belum_dibaca' => $this->notifications->unreadCount($user),
        ]);
    }

    /**
     * Klik notifikasi: tandai dibaca lalu buka tujuannya. Halaman tujuan memeriksa otorisasinya sendiri.
     */
    public function open(Request $request, string $notification): RedirectResponse
    {
        $item = $this->notifications->findFor($this->user($request), $notification);
        $this->notifications->markRead($item);

        return redirect($this->notifications->targetUrl($item) ?? route('notifikasi.index', absolute: false));
    }

    public function markRead(Request $request, string $notification): RedirectResponse
    {
        $this->notifications->markRead($this->notifications->findFor($this->user($request), $notification));

        return back();
    }

    public function markAllRead(Request $request): RedirectResponse
    {
        $this->notifications->markAllRead($this->user($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Semua notifikasi ditandai sudah dibaca.']);

        return back();
    }

    protected function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
