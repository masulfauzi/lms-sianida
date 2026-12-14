<?php

namespace App\Http\Modules\Pengguna\Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use App\Services\AdminSafeguard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role as RoleModel;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use InteractsWithRoles, RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncRolesAndPermissions();
        $this->admin = $this->userWithRole(Role::Admin);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function payload(array $overrides = []): array
    {
        return [
            'name' => 'Budi Guru',
            'email' => 'budi@example.test',
            'password' => 'rahasia-panjang-123',
            'password_confirmation' => 'rahasia-panjang-123',
            'roles' => [Role::Guru->value],
            ...$overrides,
        ];
    }

    /**
     * @param  iterable<array{items: list<array{route: string}>}>  $menu
     * @return list<string>
     */
    protected function menuRoutes(iterable $menu): array
    {
        $routes = [];

        foreach ($menu as $group) {
            foreach ($group['items'] as $item) {
                $routes[] = $item['route'];
            }
        }

        return $routes;
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('pengguna.index'))->assertRedirect(route('login'));
    }

    public function test_guru_siswa_and_roleless_users_are_forbidden_on_every_action(): void
    {
        $target = $this->userWithRole(Role::Siswa);

        foreach ([Role::Guru, Role::Siswa, null] as $role) {
            $user = $this->userWithRole($role);

            $this->actingAs($user)->get(route('pengguna.index'))->assertForbidden();
            $this->actingAs($user)->get(route('pengguna.create'))->assertForbidden();
            $this->actingAs($user)->post(route('pengguna.store'), $this->payload(['email' => "x{$user->id}@example.test"]))->assertForbidden();
            $this->actingAs($user)->get(route('pengguna.edit', $target))->assertForbidden();
            $this->actingAs($user)->put(route('pengguna.update', $target), $this->payload(['email' => $target->email, 'roles' => ['admin']]))->assertForbidden();
            $this->actingAs($user)->patch(route('pengguna.status', $target), ['active' => false])->assertForbidden();
            $this->actingAs($user)->delete(route('pengguna.destroy', $target))->assertForbidden();
            $this->actingAs($user)->get(route('pengguna.index', ['status' => 'deleted']))->assertForbidden();
        }

        $this->assertFalse($target->refresh()->isAdmin());
        $this->assertTrue($target->isActive());
    }

    public function test_admin_sees_user_list_and_menu(): void
    {
        $this->userWithRole(Role::Guru, ['name' => 'Ani Guru']);

        $this->actingAs($this->admin)
            ->get(route('pengguna.index', ['role' => 'guru']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pengguna::Index')
                ->has('users.data', 1)
                ->where('users.data.0.name', 'Ani Guru')
                ->where('users.data.0.roles', ['guru'])
                ->where('can.create', true)
                ->where('menu', fn ($menu) => in_array('pengguna.index', $this->menuRoutes($menu), true))
                ->where('auth.roles', ['admin']));
    }

    public function test_menu_item_is_hidden_without_permission(): void
    {
        $this->actingAs($this->userWithRole(Role::Guru))
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('menu', fn ($menu) => ! in_array('pengguna.index', $this->menuRoutes($menu), true))
                ->where('auth.roles', ['guru']));
    }

    public function test_admin_can_create_user_with_role(): void
    {
        $this->actingAs($this->admin)
            ->post(route('pengguna.store'), $this->payload(['email' => 'BUDI@Example.test']))
            ->assertRedirect(route('pengguna.index'))
            ->assertSessionHasNoErrors();

        $user = User::query()->where('email', 'budi@example.test')->sole();
        $this->assertTrue($user->hasRole('guru'));
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue(Hash::check('rahasia-panjang-123', $user->password));
    }

    public function test_create_validates_roles(): void
    {
        $this->actingAs($this->admin)
            ->post(route('pengguna.store'), $this->payload(['roles' => ['superadmin']]))
            ->assertSessionHasErrors('roles.0');

        $this->assertDatabaseMissing('users', ['email' => 'budi@example.test']);
    }

    public function test_admin_can_update_user_and_change_roles(): void
    {
        $user = $this->userWithRole(Role::Siswa);
        $oldPassword = $user->password;

        $this->actingAs($this->admin)
            ->put(route('pengguna.update', $user), $this->payload([
                'email' => $user->email,
                'password' => '',
                'password_confirmation' => '',
                'roles' => ['guru'],
            ]))
            ->assertRedirect(route('pengguna.index'))
            ->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertSame('Budi Guru', $user->name);
        $this->assertSame(['guru'], $user->getRoleNames()->all());
        $this->assertSame($oldPassword, $user->password);
    }

    public function test_admin_cannot_remove_own_admin_role(): void
    {
        $this->userWithRole(Role::Admin); // admin lain ada, tetap tidak boleh

        $this->actingAs($this->admin)
            ->put(route('pengguna.update', $this->admin), $this->payload([
                'email' => $this->admin->email,
                'password' => '',
                'password_confirmation' => '',
                'roles' => ['guru'],
            ]))
            ->assertSessionHasErrors('roles');

        $this->assertTrue($this->admin->refresh()->isAdmin());
    }

    public function test_last_active_admin_cannot_be_demoted_by_a_non_admin_manager(): void
    {
        // Peran non-admin yang diberi permission pengguna.* tetap tidak boleh menyentuh admin.
        $manager = $this->userWithRole(Role::Guru);
        $manager->givePermissionTo(['pengguna.lihat', 'pengguna.ubah', 'pengguna.hapus']);

        $this->actingAs($manager)
            ->put(route('pengguna.update', $this->admin), $this->payload(['email' => $this->admin->email, 'roles' => []]))
            ->assertForbidden();
        $this->actingAs($manager)->patch(route('pengguna.status', $this->admin), ['active' => false])->assertForbidden();
        $this->actingAs($manager)->delete(route('pengguna.destroy', $this->admin))->assertForbidden();

        // ...dan tidak boleh memberi peran admin.
        $siswa = $this->userWithRole(Role::Siswa);
        $this->actingAs($manager)
            ->put(route('pengguna.update', $siswa), $this->payload(['email' => $siswa->email, 'password' => '', 'password_confirmation' => '', 'roles' => ['admin']]))
            ->assertForbidden();

        $this->assertTrue($this->admin->refresh()->isAdmin());
        $this->assertFalse($siswa->refresh()->isAdmin());
    }

    public function test_admin_can_demote_another_admin_when_not_last(): void
    {
        $other = $this->userWithRole(Role::Admin);

        $this->actingAs($this->admin)
            ->put(route('pengguna.update', $other), $this->payload(['email' => $other->email, 'password' => '', 'password_confirmation' => '', 'roles' => ['guru']]))
            ->assertSessionHasNoErrors();

        $this->assertFalse($other->refresh()->isAdmin());
    }

    public function test_safeguard_protects_last_active_admin_even_when_policy_would_allow(): void
    {
        // Admin lain yang nonaktif tidak dihitung.
        $this->userWithRole(Role::Admin, ['deactivated_at' => now()]);
        $someone = $this->userWithRole(Role::Guru);
        $safeguard = app(AdminSafeguard::class);

        $this->assertTrue($safeguard->isLastActiveAdmin($this->admin));

        try {
            $safeguard->ensureCanChangeRoles($someone, $this->admin, ['guru']);
            $this->fail('Admin aktif terakhir seharusnya tidak bisa diturunkan.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('roles', $e->errors());
        }

        try {
            $safeguard->ensureCanRemove($someone, $this->admin);
            $this->fail('Admin aktif terakhir seharusnya tidak bisa dihapus/nonaktifkan.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('user', $e->errors());
        }

        // Mempertahankan peran admin selalu boleh.
        $safeguard->ensureCanChangeRoles($someone, $this->admin, ['admin', 'guru']);
    }

    public function test_deactivated_users_are_logged_out(): void
    {
        $user = $this->userWithRole(Role::Admin, ['deactivated_at' => now()]);

        $this->actingAs($user)->get(route('pengguna.index'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_admin_cannot_deactivate_or_delete_themselves(): void
    {
        $this->actingAs($this->admin)->patch(route('pengguna.status', $this->admin), ['active' => false])->assertForbidden();
        $this->actingAs($this->admin)->delete(route('pengguna.destroy', $this->admin))->assertForbidden();

        $this->assertTrue($this->admin->refresh()->isActive());
        $this->assertModelExists($this->admin);
    }

    public function test_admin_can_deactivate_and_reactivate_user_who_is_then_logged_out(): void
    {
        $user = $this->userWithRole(Role::Siswa);

        $this->actingAs($this->admin)
            ->patch(route('pengguna.status', $user), ['active' => false])
            ->assertSessionHasNoErrors();
        $this->assertFalse($user->refresh()->isActive());

        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();

        $this->actingAs($this->admin)
            ->patch(route('pengguna.status', $user), ['active' => true])
            ->assertSessionHasNoErrors();
        $this->assertTrue($user->refresh()->isActive());
    }

    public function test_admin_can_delete_another_user_and_admin(): void
    {
        $siswa = $this->userWithRole(Role::Siswa);
        $otherAdmin = $this->userWithRole(Role::Admin);

        $this->actingAs($this->admin)->delete(route('pengguna.destroy', $siswa))->assertRedirect(route('pengguna.index'));
        $this->actingAs($this->admin)->delete(route('pengguna.destroy', $otherAdmin))->assertRedirect(route('pengguna.index'));

        $this->assertSoftDeleted($siswa);
        $this->assertSoftDeleted($otherAdmin);
        // Peran disimpan agar ikut kembali saat dipulihkan.
        $this->assertTrue(User::withTrashed()->findOrFail($siswa->id)->hasRole('siswa'));
        $this->assertSame(1, app(AdminSafeguard::class)->activeAdminCount());
    }

    public function test_admin_sees_deleted_users_and_can_restore_them_with_roles(): void
    {
        $siswa = $this->userWithRole(Role::Siswa, ['name' => 'Sinta Siswa']);
        $this->userWithRole(Role::Guru, ['name' => 'Gilang Guru']);
        $siswa->delete();

        $this->actingAs($this->admin)
            ->get(route('pengguna.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('can.viewTrashed', true)
                ->where('users.data', fn (Collection $rows) => ! $rows->contains('name', 'Sinta Siswa')));

        $this->actingAs($this->admin)
            ->get(route('pengguna.index', ['status' => 'deleted']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('users.data', 1)
                ->where('users.data.0.id', $siswa->id)
                ->where('users.data.0.deleted_at', fn ($value) => is_string($value))
                ->where('users.data.0.can.restore', true)
                ->where('users.data.0.can.update', false)
                ->where('users.data.0.can.updateStatus', false)
                ->where('users.data.0.can.delete', false));

        $this->actingAs($this->admin)
            ->patch(route('pengguna.restore', $siswa->id))
            ->assertSessionHasNoErrors();

        $restored = User::findOrFail($siswa->id);
        $this->assertTrue($restored->hasRole('siswa'));
    }

    public function test_deleted_users_are_not_reachable_through_other_actions(): void
    {
        $siswa = $this->userWithRole(Role::Siswa);
        $siswa->delete();

        $this->actingAs($this->admin)->get(route('pengguna.edit', $siswa->id))->assertNotFound();
        $this->actingAs($this->admin)->patch(route('pengguna.status', $siswa->id), ['active' => false])->assertNotFound();
        $this->actingAs($this->admin)->delete(route('pengguna.destroy', $siswa->id))->assertNotFound();
    }

    public function test_restore_requires_permission_and_a_deleted_target(): void
    {
        $siswa = $this->userWithRole(Role::Siswa);
        $deletedAdmin = $this->userWithRole(Role::Admin);
        $siswa->delete();
        $deletedAdmin->delete();

        foreach ([Role::Guru, Role::Siswa, null] as $role) {
            $this->actingAs($this->userWithRole($role))->patch(route('pengguna.restore', $siswa->id))->assertForbidden();
        }

        // Pengelola non-admin dengan pengguna.pulihkan: boleh siswa, tidak boleh admin.
        $manager = $this->userWithRole(Role::Guru);
        $manager->givePermissionTo(['pengguna.lihat', 'pengguna.pulihkan']);
        $this->actingAs($manager)->patch(route('pengguna.restore', $deletedAdmin->id))->assertForbidden();
        $this->actingAs($manager)->patch(route('pengguna.restore', $siswa->id))->assertSessionHasNoErrors();

        // Pengguna yang tidak terhapus tidak bisa "dipulihkan".
        $this->actingAs($this->admin)->patch(route('pengguna.restore', $siswa->id))->assertForbidden();

        $this->assertNotSoftDeleted($siswa);
        $this->assertSoftDeleted($deletedAdmin);
    }

    public function test_admin_without_restore_permission_cannot_view_or_restore_deleted_users(): void
    {
        $siswa = $this->userWithRole(Role::Siswa);
        $siswa->delete();
        RoleModel::findByName(Role::Admin->value)->revokePermissionTo('pengguna.pulihkan');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->admin->refresh();

        $this->actingAs($this->admin)->get(route('pengguna.index', ['status' => 'deleted']))->assertForbidden();
        $this->actingAs($this->admin)->patch(route('pengguna.restore', $siswa->id))->assertForbidden();
        $this->assertSoftDeleted($siswa);
    }

    public function test_restore_is_refused_when_email_is_used_by_another_active_user(): void
    {
        $old = $this->userWithRole(Role::Siswa, ['email' => 'sama@example.test']);
        $old->delete();
        // Bisa terjadi lewat data lama/impor: database hanya menjaga keunikan di antara akun aktif.
        $this->userWithRole(Role::Siswa, ['email' => 'sama@example.test']);

        $this->actingAs($this->admin)
            ->patch(route('pengguna.restore', $old->id))
            ->assertSessionHasErrors('user');

        $this->assertSoftDeleted($old);
    }

    public function test_creating_or_renaming_to_an_email_of_a_deleted_user_points_to_restore(): void
    {
        $old = $this->userWithRole(Role::Siswa, ['email' => 'budi@example.test']);
        $old->delete();

        $this->actingAs($this->admin)
            ->post(route('pengguna.store'), $this->payload())
            ->assertSessionHasErrors(['email' => 'Email ini milik pengguna yang sudah dihapus. Pulihkan akun tersebut dari daftar "Terhapus".']);
        $this->assertSame(1, User::withTrashed()->where('email', 'budi@example.test')->count());

        $other = $this->userWithRole(Role::Guru);
        $this->actingAs($this->admin)
            ->put(route('pengguna.update', $other), $this->payload(['password' => '', 'password_confirmation' => '']))
            ->assertSessionHasErrors('email');

        // Email akun aktif lain tetap ditolak dengan pesan unik biasa.
        $this->actingAs($this->admin)
            ->post(route('pengguna.store'), $this->payload(['email' => $other->email]))
            ->assertSessionHasErrors('email');
    }

    public function test_deleted_admins_do_not_count_as_active_admins(): void
    {
        $other = $this->userWithRole(Role::Admin);
        $this->actingAs($this->admin)->delete(route('pengguna.destroy', $other))->assertSessionHasNoErrors();

        $this->assertTrue(app(AdminSafeguard::class)->isLastActiveAdmin($this->admin));

        // Admin yang dipulihkan kembali dihitung.
        $this->actingAs($this->admin)->patch(route('pengguna.restore', $other->id))->assertSessionHasNoErrors();
        $this->assertSame(2, app(AdminSafeguard::class)->activeAdminCount());
    }

    public function test_deleted_user_is_logged_out_on_next_request(): void
    {
        $siswa = $this->userWithRole(Role::Siswa);
        $this->actingAs($this->admin)->delete(route('pengguna.destroy', $siswa))->assertSessionHasNoErrors();

        $this->assertNull(auth()->guard('web')->getProvider()->retrieveById($siswa->id));
    }

    public function test_daftar_menandai_akun_sianida_dan_bisa_dicari_by_username(): void
    {
        $this->userWithRole(Role::Guru, ['name' => 'Pak Budi', 'username' => 'pakbudi', 'sianida_user_id' => 'sid-1']);
        $this->userWithRole(Role::Guru, ['name' => 'Bu Lokal']);

        $this->actingAs($this->admin)
            ->get(route('pengguna.index', ['search' => 'pakbudi']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('users.data', 1)
                ->where('users.data.0.username', 'pakbudi')
                ->where('users.data.0.sianida', true));
    }

    public function test_admin_tidak_bisa_mengganti_password_akun_sianida(): void
    {
        $user = $this->userWithRole(Role::Guru, ['username' => 'pakbudi', 'sianida_user_id' => 'sid-1']);
        $oldPassword = $user->password;

        $this->actingAs($this->admin)
            ->put(route('pengguna.update', $user), $this->payload([
                'email' => $user->email,
                'password' => 'Baru-sekali-123!',
                'password_confirmation' => 'Baru-sekali-123!',
                'roles' => ['guru'],
            ]))
            ->assertSessionHasErrors('password');

        $this->assertSame($oldPassword, $user->refresh()->password);
    }

    public function test_akun_sianida_tidak_bisa_dijadikan_admin(): void
    {
        $user = $this->userWithRole(Role::Guru, ['username' => 'pakbudi', 'sianida_user_id' => 'sid-1']);

        $this->actingAs($this->admin)
            ->put(route('pengguna.update', $user), $this->payload([
                'email' => $user->email,
                'password' => '',
                'password_confirmation' => '',
                'roles' => ['guru', 'admin'],
            ]))
            ->assertSessionHasErrors('roles');

        $this->assertFalse($user->refresh()->isAdmin());
    }

    public function test_akun_sianida_tetap_bisa_diubah_perannya_tanpa_password(): void
    {
        $user = $this->userWithRole(Role::Siswa, ['username' => 'budi', 'sianida_user_id' => 'sid-2']);

        $this->actingAs($this->admin)
            ->put(route('pengguna.update', $user), $this->payload([
                'email' => $user->email,
                'password' => '',
                'password_confirmation' => '',
                'roles' => ['guru'],
            ]))
            ->assertSessionHasNoErrors();

        $this->assertSame(['guru'], $user->refresh()->getRoleNames()->all());
    }
}
