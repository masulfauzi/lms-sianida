<?php

namespace App\Http\Modules\Pengguna\Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use App\Services\AdminSafeguard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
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

        $this->assertModelMissing($siswa);
        $this->assertModelMissing($otherAdmin);
        $this->assertSame(1, app(AdminSafeguard::class)->activeAdminCount());
    }
}
