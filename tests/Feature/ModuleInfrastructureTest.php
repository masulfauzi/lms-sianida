<?php

namespace Tests\Feature;

use App\Http\Modules\Pengguna\Policies\UserPolicy;
use App\Models\User;
use App\Support\Modules\ModuleRegistry;
use App\Support\Modules\PagePath;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ModuleInfrastructureTest extends TestCase
{
    public function test_modules_are_discovered_from_module_json(): void
    {
        $registry = app(ModuleRegistry::class);

        $this->assertNotNull($registry->find('Pengguna'));
        $this->assertArrayHasKey('pengguna.lihat', $registry->permissions());
        $this->assertTrue(Route::has('pengguna.index'));
    }

    public function test_module_routes_require_authentication_and_verification(): void
    {
        $middleware = Route::getRoutes()->getByName('pengguna.index')?->gatherMiddleware() ?? [];

        $this->assertContains('web', $middleware);
        $this->assertContains('auth', $middleware);
        $this->assertContains('verified', $middleware);
    }

    public function test_module_policy_and_factory_conventions(): void
    {
        $this->assertInstanceOf(UserPolicy::class, Gate::getPolicyFor(User::class));
        $this->assertSame(
            'App\Http\Modules\Kelas\Database\Factories\KelasFactory',
            Factory::resolveFactoryName('App\Http\Modules\Kelas\Models\Kelas'),
        );
        $this->assertSame(UserFactory::class, Factory::resolveFactoryName(User::class));
    }

    public function test_module_pages_resolve_for_inertia_and_vite(): void
    {
        $this->assertFileExists(app('inertia.view-finder')->find('Pengguna::Index'));
        $this->assertSame('app/Http/Modules/Pengguna/Pages/Index.vue', PagePath::for('Pengguna::Index'));
        $this->assertSame('resources/js/pages/settings/Profile.vue', PagePath::for('settings/Profile'));
    }
}
