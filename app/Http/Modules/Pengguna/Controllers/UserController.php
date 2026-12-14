<?php

namespace App\Http\Modules\Pengguna\Controllers;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Modules\Pengguna\Requests\StoreUserRequest;
use App\Http\Modules\Pengguna\Requests\UpdateUserRequest;
use App\Http\Modules\Pengguna\Services\UserService;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function __construct(protected UserService $users) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', User::class);

        /** @var User $actor */
        $actor = $request->user();
        $filters = [
            'search' => $request->string('search')->trim()->limit(100, '')->toString(),
            'role' => $request->string('role')->toString() ?: null,
            'status' => $request->string('status')->toString() ?: null,
        ];

        if ($filters['status'] === 'deleted') {
            Gate::authorize('viewTrashed', User::class);
        }

        $users = $this->users
            ->paginate($filters['search'], $filters['role'], $filters['status'])
            ->through(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'username' => $user->username,
                'sianida' => $user->isSianidaAccount(),
                'roles' => $user->roles->pluck('name')->values()->all(),
                'active' => $user->isActive(),
                'deleted_at' => $user->deleted_at?->toIso8601String(),
                'email_verified' => $user->email_verified_at !== null,
                'is_self' => $actor->is($user),
                'can' => [
                    'update' => ! $user->trashed() && $actor->can('update', $user),
                    'updateStatus' => ! $user->trashed() && $actor->can('updateStatus', $user),
                    'delete' => $actor->can('delete', $user),
                    'restore' => $actor->can('restore', $user),
                ],
            ]);

        return Inertia::render('Pengguna::Index', [
            'users' => $users,
            'filters' => $filters,
            'roles' => $this->roleOptions(),
            'can' => [
                'create' => $actor->can('create', User::class),
                'viewTrashed' => $actor->can('viewTrashed', User::class),
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', User::class);

        return Inertia::render('Pengguna::Create', [
            'roles' => $this->roleOptions(),
            'canAssignAdmin' => $request->user()?->can('assignAdmin', User::class) ?? false,
        ]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        /** @var array{name: string, email: string, password: string, roles: list<string>} $data */
        $data = $request->validated();
        $this->authorizeAdminRole($data['roles']);

        $this->users->create($data);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pengguna berhasil ditambahkan.']);

        return to_route('pengguna.index');
    }

    public function edit(Request $request, User $user): Response
    {
        Gate::authorize('update', $user);

        return Inertia::render('Pengguna::Edit', [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'username' => $user->username,
                'sianida' => $user->isSianidaAccount(),
                'roles' => $user->getRoleNames()->values()->all(),
                'active' => $user->isActive(),
                'is_self' => $request->user()?->is($user) ?? false,
            ],
            'roles' => $this->roleOptions(),
            'canAssignAdmin' => $request->user()?->can('assignAdmin', User::class) ?? false,
        ]);
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        /** @var array{name: string, email: string, password?: string|null, roles: list<string>} $data */
        $data = $request->validated();
        $this->authorizeAdminRole($data['roles'], $user);

        /** @var User $actor */
        $actor = $request->user();
        $this->users->update($actor, $user, $data);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pengguna berhasil diperbarui.']);

        return to_route('pengguna.index');
    }

    public function updateStatus(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('updateStatus', $user);

        $active = $request->validate(['active' => ['required', 'boolean']])['active'];

        /** @var User $actor */
        $actor = $request->user();
        $this->users->setActive($actor, $user, (bool) $active);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $active ? 'Pengguna diaktifkan.' : 'Pengguna dinonaktifkan.',
        ]);

        return back();
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('delete', $user);

        /** @var User $actor */
        $actor = $request->user();
        $this->users->delete($actor, $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pengguna berhasil dihapus.']);

        return to_route('pengguna.index');
    }

    public function restore(User $user): RedirectResponse
    {
        Gate::authorize('restore', $user);

        $this->users->restore($user);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pengguna berhasil dipulihkan.']);

        return back();
    }

    /**
     * Memberi atau mencabut peran admin hanya boleh dilakukan oleh admin.
     *
     * @param  list<string>  $roles
     */
    protected function authorizeAdminRole(array $roles, ?User $target = null): void
    {
        $touchesAdmin = in_array(Role::Admin->value, $roles, true) !== ($target?->isAdmin() ?? false);

        if ($touchesAdmin) {
            Gate::authorize('assignAdmin', User::class);
        }
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    protected function roleOptions(): array
    {
        return array_map(
            fn (Role $role) => ['value' => $role->value, 'label' => $role->label()],
            Role::cases(),
        );
    }
}
