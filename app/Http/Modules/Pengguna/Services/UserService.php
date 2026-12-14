<?php

namespace App\Http\Modules\Pengguna\Services;

use App\Enums\Role;
use App\Models\User;
use App\Services\AdminSafeguard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('username', 'like', "%{$search}%")))
            ->when($role === 'none', fn (Builder $query) => $query->doesntHave('roles'))
            ->when($role !== null && in_array($role, Role::values(), true), fn (Builder $query) => $query->role($role))
            ->when($status === 'deleted', fn (Builder $query) => $query->onlyTrashed())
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

            if ($user->isSianidaAccount()) {
                $this->ensureSianidaAccountChange($user, $data);
            }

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

    /**
     * Soft delete: data akun tetap ada dan bisa dipulihkan; sesi akun ikut diakhiri (lihat User::booted()).
     */
    public function delete(User $actor, User $user): void
    {
        DB::transaction(function () use ($actor, $user) {
            $this->lockAdmins();
            $this->safeguard->ensureCanRemove($actor, $user);

            $user->delete();
        });
    }

    /**
     * Pulihkan akun terhapus beserta perannya. Status nonaktif (deactivated_at) tidak diubah.
     *
     * @throws ValidationException bila email akun sudah dipakai akun aktif lain.
     */
    public function restore(User $user): void
    {
        DB::transaction(function () use ($user) {
            $taken = User::query()
                ->where('email', $user->email)
                ->whereKeyNot($user->getKey())
                ->lockForUpdate()
                ->exists();

            if ($taken) {
                throw ValidationException::withMessages([
                    'user' => "Email {$user->email} sudah dipakai pengguna aktif lain. Ubah email pengguna itu terlebih dahulu.",
                ]);
            }

            $user->restore();
        });
    }

    /**
     * Kunci baris admin selama transaksi agar dua admin tidak saling menurunkan secara bersamaan.
     */
    /**
     * Akun SSO Sianida: kata sandi dikelola Sianida, dan tidak bisa dijadikan admin
     * (admin login lokal; akun SSO tidak punya kata sandi LMS).
     *
     * @param  array<string, mixed>  $data
     */
    protected function ensureSianidaAccountChange(User $user, array $data): void
    {
        if (filled($data['password'] ?? null)) {
            throw ValidationException::withMessages([
                'password' => 'Kata sandi akun Sianida diubah melalui Sianida.',
            ]);
        }

        if (in_array(Role::Admin->value, $data['roles'], true) && ! $user->isAdmin()) {
            throw ValidationException::withMessages([
                'roles' => 'Akun Sianida tidak dapat dijadikan admin. Admin memakai akun lokal dengan email.',
            ]);
        }
    }

    protected function lockAdmins(): void
    {
        User::role(Role::Admin->value)->lockForUpdate()->pluck('id');
    }
}
