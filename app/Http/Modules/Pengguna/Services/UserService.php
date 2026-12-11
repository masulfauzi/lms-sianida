<?php

namespace App\Http\Modules\Pengguna\Services;

use App\Enums\Role;
use App\Models\User;
use App\Services\AdminSafeguard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class UserService
{
    public function __construct(protected AdminSafeguard $safeguard) {}

    /**
     * @return LengthAwarePaginator<int, User>
     */
    public function paginate(string $search = '', ?string $role = null, ?string $status = null, int $perPage = 15): LengthAwarePaginator
    {
        return User::query()
            ->with('roles:id,name')
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")))
            ->when($role === 'none', fn (Builder $query) => $query->doesntHave('roles'))
            ->when($role !== null && in_array($role, Role::values(), true), fn (Builder $query) => $query->role($role))
            ->when($status === 'active', fn (Builder $query) => $query->whereNull('deactivated_at'))
            ->when($status === 'inactive', fn (Builder $query) => $query->whereNotNull('deactivated_at'))
            ->orderBy('name')
            ->paginate(min(max($perPage, 5), 100))
            ->withQueryString();
    }

    /**
     * @param  array{name: string, email: string, password: string, roles: list<string>}  $data
     */
    public function create(array $data): User
    {
        return DB::transaction(function () use ($data) {
            $user = new User;
            // Akun dibuat admin dengan email yang dikenal sekolah, jadi langsung dianggap terverifikasi.
            $user->forceFill([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'email_verified_at' => now(),
            ])->save();

            $user->syncRoles($data['roles']);

            return $user;
        });
    }

    /**
     * @param  array{name: string, email: string, password?: string|null, roles: list<string>}  $data
     */
    public function update(User $actor, User $user, array $data): User
    {
        return DB::transaction(function () use ($actor, $user, $data) {
            $this->lockAdmins();
            $this->safeguard->ensureCanChangeRoles($actor, $user, $data['roles']);

            $user->fill([
                'name' => $data['name'],
                'email' => $data['email'],
            ]);

            if ($user->isDirty('email')) {
                $user->forceFill(['email_verified_at' => now()]);
            }

            if (filled($data['password'] ?? null)) {
                $user->password = (string) $data['password'];
            }

            $user->save();
            $user->syncRoles($data['roles']);

            return $user;
        });
    }

    public function setActive(User $actor, User $user, bool $active): void
    {
        DB::transaction(function () use ($actor, $user, $active) {
            if (! $active) {
                $this->lockAdmins();
                $this->safeguard->ensureCanRemove($actor, $user);
            }

            $user->forceFill(['deactivated_at' => $active ? null : now()])->save();
        });
    }

    public function delete(User $actor, User $user): void
    {
        DB::transaction(function () use ($actor, $user) {
            $this->lockAdmins();
            $this->safeguard->ensureCanRemove($actor, $user);

            $user->delete();
        });
    }

    /**
     * Kunci baris admin selama transaksi agar dua admin tidak saling menurunkan secara bersamaan.
     */
    protected function lockAdmins(): void
    {
        User::role(Role::Admin->value)->lockForUpdate()->pluck('id');
    }
}
