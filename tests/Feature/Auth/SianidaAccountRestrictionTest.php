<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Http\Middleware\RestrictSianidaAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithRoles;
use Tests\TestCase;

/**
 * Siswa SSO tidak punya kata sandi LMS: fitur yang bergantung padanya ditutup (termasuk 2FA).
 */
class SianidaAccountRestrictionTest extends TestCase
{
    use InteractsWithRoles, RefreshDatabase;

    private User $siswa;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncRolesAndPermissions();

        $this->siswa = $this->userWithRole(Role::Siswa, [
            'name' => 'Budi',
            'username' => 'budi',
            'sianida_user_id' => '11111111-1111-1111-1111-111111111111',
        ]);
    }

    public function test_halaman_keamanan_dialihkan_ke_profil(): void
    {
        $this->actingAs($this->siswa)
            ->get(route('security.edit'))
            ->assertRedirect(route('profile.edit'));
    }

    public function test_tidak_bisa_mengaktifkan_2fa(): void
    {
        $this->actingAs($this->siswa)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->postJson(route('two-factor.enable'))
            ->assertForbidden();

        $this->assertNull($this->siswa->refresh()->two_factor_secret);
    }

    public function test_tidak_bisa_mendaftarkan_passkey(): void
    {
        $this->actingAs($this->siswa)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->getJson(route('passkey.registration-options'))
            ->assertForbidden();
    }

    public function test_tidak_bisa_mengganti_password(): void
    {
        $before = $this->siswa->password;

        $this->actingAs($this->siswa)
            ->put(route('user-password.update'), [
                'current_password' => 'password',
                'password' => 'baru-sekali-123',
                'password_confirmation' => 'baru-sekali-123',
            ])
            ->assertRedirect(route('profile.edit'));

        $this->assertSame($before, $this->siswa->refresh()->password);
    }

    public function test_tidak_bisa_mengubah_atau_menghapus_profil(): void
    {
        $this->actingAs($this->siswa)
            ->patch(route('profile.update'), ['name' => 'Ganti', 'email' => 'ganti@example.com'])
            ->assertRedirect(route('profile.edit'));

        $this->actingAs($this->siswa)
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertRedirect(route('profile.edit'));

        $this->siswa->refresh();
        $this->assertSame('Budi', $this->siswa->name);
        $this->assertFalse($this->siswa->trashed());
    }

    public function test_konfirmasi_password_ditutup(): void
    {
        $this->actingAs($this->siswa)
            ->post(route('password.confirm.store'), ['password' => 'password'])
            ->assertRedirect(route('profile.edit'));
    }

    public function test_halaman_profil_tetap_bisa_dibuka(): void
    {
        $this->actingAs($this->siswa)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/Profile')
                ->where('auth.user.sianida_user_id', '11111111-1111-1111-1111-111111111111')
                ->where('auth.user.username', 'budi'));
    }

    public function test_pengguna_lokal_tidak_terdampak(): void
    {
        $guru = $this->userWithRole(Role::Guru);

        $this->actingAs($guru)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('security.edit'))
            ->assertOk();
    }

    public function test_daftar_route_yang_diblokir_memang_ada(): void
    {
        foreach (RestrictSianidaAccount::BLOCKED_ROUTES as $name) {
            $this->assertTrue(app('router')->has($name), "Route {$name} tidak ada.");
        }
    }
}
