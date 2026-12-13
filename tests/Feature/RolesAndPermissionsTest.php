<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\AdminSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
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

    public function test_admin_seeder_fails_with_clear_message_when_password_is_empty(): void
    {
        $this->syncRolesAndPermissions();
        config(['roles.seed_admin_password' => '']);

        try {
            $this->seed(AdminSeeder::class);
            $this->fail('AdminSeeder seharusnya gagal tanpa SEED_ADMIN_PASSWORD.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('SEED_ADMIN_PASSWORD belum diisi', $e->getMessage());
        }

        $this->assertSame(0, User::count());
    }

    public function test_admin_seeder_fails_when_password_is_null(): void
    {
        $this->syncRolesAndPermissions();
        config(['roles.seed_admin_password' => null]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('SEED_ADMIN_PASSWORD');

        $this->seed(AdminSeeder::class);
    }

    public function test_database_seeder_creates_admin_with_password_from_config(): void
    {
        config(['roles.seed_admin_password' => 'sandi-uji-'.Str::random(12)]);
        $password = config('roles.seed_admin_password');

        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class); // idempoten

        $admin = User::where('email', 'admin@mail.com')->sole();
        $this->assertSame('Administrator', $admin->name);
        $this->assertTrue($admin->isAdmin());
        $this->assertTrue($admin->can('pengguna.hapus'));
        $this->assertNotNull($admin->email_verified_at);
        $this->assertTrue(Hash::check($password, $admin->password));
        $this->assertSame(1, User::count());
    }

    public function test_admin_seeder_does_not_overwrite_existing_password(): void
    {
        $this->syncRolesAndPermissions();
        $existing = User::factory()->unverified()->create([
            'name' => 'Admin Lama',
            'email' => 'admin@mail.com',
            'password' => 'sandi-lama-'.Str::random(12),
        ]);
        $oldHash = $existing->password;

        config(['roles.seed_admin_password' => 'sandi-baru-'.Str::random(12)]);
        $this->seed(AdminSeeder::class);

        $existing->refresh();
        $this->assertSame($oldHash, $existing->password);
        $this->assertSame('Admin Lama', $existing->name);
        $this->assertTrue($existing->isAdmin());
        $this->assertNotNull($existing->email_verified_at);
        $this->assertSame(1, User::count());
    }

    public function test_admin_seeder_refuses_to_recreate_soft_deleted_admin(): void
    {
        $this->syncRolesAndPermissions();
        $deleted = User::factory()->create(['email' => AdminSeeder::EMAIL]);
        $deleted->delete();

        config(['roles.seed_admin_password' => 'sandi-baru-'.Str::random(12)]);

        try {
            $this->seed(AdminSeeder::class);
            $this->fail('AdminSeeder seharusnya gagal bila admin@mail.com sudah dihapus.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('sudah dihapus', $e->getMessage());
        }

        // Tidak ada baris kedua dan akun lama tidak dipulihkan diam-diam.
        $this->assertSame(1, User::withTrashed()->where('email', AdminSeeder::EMAIL)->count());
        $this->assertSoftDeleted($deleted);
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
