<?php

namespace App\Console\Commands;

use App\Support\Modules\ModuleRegistry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class SyncModulePermissions extends Command
{
    protected $signature = 'permission:sync-modules {--prune : Hapus permission yang tidak lagi dideklarasikan}';

    protected $description = 'Membuat peran & permission dari config/roles.php dan module.json setiap modul (idempoten)';

    public function handle(): int
    {
        /** @var string $table */
        $table = config('permission.table_names.permissions');

        if (! Schema::hasTable($table)) {
            $this->components->error('Tabel permission belum ada, jalankan migrate terlebih dahulu.');

            return self::FAILURE;
        }

        // Registry dibuat ulang supaya modul yang baru di-generate ikut terbaca.
        $registry = new ModuleRegistry(app(ModuleRegistry::class)->basePath());
        $permissions = $registry->permissions();
        /** @var string $guard */
        $guard = config('auth.defaults.guard');

        /** @var list<string> $roleNames */
        $roleNames = config('roles.roles', []);
        $roles = collect($roleNames)->mapWithKeys(fn (string $role) => [$role => Role::findOrCreate($role, $guard)]);

        /** @var list<string> $allPermissionRoles */
        $allPermissionRoles = config('roles.all_permissions_roles', []);

        /** @var array<string, list<string>> $desired peran => permission */
        $desired = $roles->map(fn () => [])->all();

        foreach ($permissions as $name => $definition) {
            Permission::findOrCreate($name, $guard);

            foreach ($definition['roles'] as $roleName) {
                if (! $roles->has($roleName)) {
                    $this->components->warn("Peran [{$roleName}] pada permission [{$name}] tidak dikenal, dilewati.");

                    continue;
                }

                $desired[$roleName][] = $name;
            }
        }

        foreach ($allPermissionRoles as $roleName) {
            if (! $roles->has($roleName)) {
                $roles->put($roleName, Role::findOrCreate($roleName, $guard));
            }

            $desired[$roleName] = array_keys($permissions);
        }

        // Deklaratif: permission setiap peran disamakan persis dengan deklarasi.
        foreach ($desired as $roleName => $names) {
            $roles->get($roleName)?->syncPermissions(array_values(array_unique($names)));
        }

        if ($this->option('prune')) {
            $deleted = Permission::query()->whereNotIn('name', array_keys($permissions))->delete();
            $this->components->info("{$deleted} permission usang dihapus.");
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->components->info(count($permissions).' permission & '.$roles->count().' peran disinkronkan.');

        return self::SUCCESS;
    }
}
