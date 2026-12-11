<?php

namespace Tests\Concerns;

use App\Enums\Role;
use App\Models\User;
use Spatie\Permission\PermissionRegistrar;

/**
 * Helper test: sinkronkan peran/permission dari module.json dan buat pengguna berperan.
 */
trait InteractsWithRoles
{
    protected function syncRolesAndPermissions(): void
    {
        $this->artisan('permission:sync-modules')->assertSuccessful();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function userWithRole(?Role $role, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);

        if ($role) {
            $user->assignRole($role->value);
        }

        return $user;
    }
}
