<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\NotificationService;
use App\Support\Modules\ModuleRegistry;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        /** @var User|null $user */
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                // Salinan tanpa relasi agar roles/permissions yang dimuat di bawah tidak ikut terserialisasi.
                'user' => $user?->withoutRelations(),
                // Hanya untuk menampilkan/menyembunyikan UI; otorisasi tetap di server (policy + permission).
                'roles' => fn () => $user?->getRoleNames()->values()->all() ?? [],
                'permissions' => fn () => $user?->getAllPermissions()->pluck('name')->values()->all() ?? [],
            ],
            // Menu sidebar dari module.json, sudah difilter sesuai permission pengguna.
            'menu' => fn () => app(ModuleRegistry::class)->menuFor($user),
            // Lonceng: jumlah notifikasi belum dibaca (satu COUNT ber-index); daftarnya dimuat saat dibuka.
            'notifikasi' => fn () => $user ? ['belum_dibaca' => app(NotificationService::class)->unreadCount($user)] : null,
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
