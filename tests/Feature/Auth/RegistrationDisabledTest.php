<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;
use Tests\TestCase;

/**
 * Pendaftaran mandiri dimatikan: akun hanya dibuat oleh admin lewat modul Pengguna.
 */
class RegistrationDisabledTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_feature_and_routes_are_disabled(): void
    {
        $this->assertFalse(Features::enabled(Features::registration()));
        $this->assertFalse(Route::has('register'));
        $this->assertFalse(Route::has('register.store'));
    }

    public function test_register_screen_is_not_available(): void
    {
        $this->get('/register')->assertNotFound();
    }

    public function test_posting_to_register_does_not_create_a_user(): void
    {
        $this->post('/register', [
            'name' => 'Pendaftar',
            'email' => 'pendaftar@example.test',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertNotFound();

        $this->assertGuest();
        $this->assertSame(0, User::count());
        $this->assertDatabaseMissing('users', ['email' => 'pendaftar@example.test']);
    }

    public function test_login_page_does_not_offer_registration(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/Login')
                ->missing('canRegister'));

        foreach (['auth/Login.vue', 'Welcome.vue'] as $page) {
            $source = (string) file_get_contents(resource_path("js/pages/{$page}"));

            $this->assertStringNotContainsString('register', $source, "{$page} masih menautkan ke pendaftaran.");
            $this->assertStringNotContainsString('Sign up', $source, "{$page} masih menawarkan pendaftaran.");
        }
    }
}
