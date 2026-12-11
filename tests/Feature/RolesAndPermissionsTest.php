<?php

namespace Tests\Feature;

use App\Actions\Fortify\CreateNewUser;
use App\Enums\Role;
use App\Models\User;
use Database\Seeders\AdminSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use LogicException;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role as RoleModel;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

class RolesAndPermissionsTest extends TestCase
{
    use InteractsWithRoles, RefreshDatabase;

    public function test_sync_creates_roles_and_module_permissions_idempotently(): void
    {
        $this->syncRolesAndPermissions();
        $this->syncRolesAndPermissions();

        $this->assertEqualsCanonicalizing(['admin', 'guru', 'siswa'], RoleModel::pluck('name')->all());
        $this->assertSame(1, Permission::where('name', 'pengguna.lihat')->count());

        $admin = RoleModel::findByName('admin');
        $this->assertSame(Permission::count(), $admin->permissions()->count());
        $this->assertFalse(RoleModel::findByName('guru')->hasPermissionTo('pengguna.lihat'));
        $this->assertFalse(RoleModel::findByName('siswa')->hasPermissionTo('pengguna.lihat'));
    }

    public function test_sync_prune_removes_undeclared_permissions(): void
    {
        $this->syncRolesAndPermissions();
        Permission::findOrCreate('usang.lihat', 'web');

        $this->artisan('permission:sync-modules', ['--prune' => true])->assertSuccessful();

        $this->assertDatabaseMissing('permissions', ['name' => 'usang.lihat']);
        $this->assertDatabaseHas('permissions', ['name' => 'pengguna.lihat']);
    }

    public function test_self_registered_users_get_no_role_by_default(): void
    {
        $this->syncRolesAndPermissions();

        $this->post(route('register.store'), [
            'name' => 'Pendaftar',
            'email' => 'pendaftar@example.test',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertRedirect(route('dashboard', absolute: false));

        $user = User::where('email', 'pendaftar@example.test')->sole();
        $this->assertSame([], $user->getRoleNames()->all());
    }

    public function test_registration_role_can_only_be_siswa(): void
    {
        $this->syncRolesAndPermissions();

        config(['roles.registration_role' => 'siswa']);
        $this->assertSame(Role::Siswa, CreateNewUser::registrationRole());

        $user = (new CreateNewUser)->create([
            'name' => 'Siswa Baru',
            'email' => 'siswa@example.test',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);
        $this->assertSame(['siswa'], $user->getRoleNames()->all());

        config(['roles.registration_role' => 'admin']);
        $this->expectException(LogicException::class);
        CreateNewUser::registrationRole();
    }

    public function test_admin_seeder_fails_without_credentials(): void
    {
        $this->syncRolesAndPermissions();
        config(['roles.seed_admin' => ['name' => null, 'email' => 'admin@example.test', 'password' => null]]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('SEED_ADMIN_PASSWORD');

        $this->seed(AdminSeeder::class);
    }

    public function test_database_seeder_creates_roles_and_admin_from_env_config(): void
    {
        config(['roles.seed_admin' => [
            'name' => 'Admin Sekolah',
            'email' => 'Admin@Example.test',
            'password' => 'sandi-dari-env-123',
        ]]);

        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class); // idempoten

        $admin = User::where('email', 'admin@example.test')->sole();
        $this->assertTrue($admin->isAdmin());
        $this->assertTrue($admin->can('pengguna.hapus'));
        $this->assertNotNull($admin->email_verified_at);
        $this->assertTrue(Hash::check('sandi-dari-env-123', $admin->password));
        $this->assertSame(1, User::count());
    }

    public function test_admin_cannot_delete_own_account_from_profile_settings(): void
    {
        $this->syncRolesAndPermissions();
        $admin = $this->userWithRole(Role::Admin);

        $this->actingAs($admin)
            ->from(route('profile.edit'))
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertSessionHasErrors('password')
            ->assertRedirect(route('profile.edit'));

        $this->assertModelExists($admin);
        $this->assertAuthenticated();
    }
}
