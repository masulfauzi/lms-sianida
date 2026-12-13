<?php

namespace App\Providers;

use App\Support\Modules\Module;
use App\Support\Modules\ModuleRegistry;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\View\FileViewFinder;

/**
 * Memuat route, migration, policy, command, factory, dan halaman Inertia setiap
 * modul di app/Http/Modules tanpa perlu didaftarkan manual. Menghapus folder
 * modul berarti route, menu, dan migration-nya ikut hilang.
 */
class ModuleServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ModuleRegistry::class, fn () => new ModuleRegistry(app_path('Http/Modules')));

        // Halaman modul dirender sebagai "Modul::Halaman" dan berada di app/Http/Modules/{Modul}/Pages.
        // Namespace view-finder dipakai Inertia untuk ensure_pages_exist & assertInertia()->component().
        $this->app->afterResolving('inertia.view-finder', function (FileViewFinder $finder): void {
            foreach ($this->app->make(ModuleRegistry::class)->all() as $module) {
                if (is_dir($module->path('Pages'))) {
                    $finder->addNamespace($module->name, $module->path('Pages'));
                }
            }
        });

        // Service provider milik modul ("providers" di module.json), mis. untuk binding atau prop Inertia bersama.
        foreach ($this->app->make(ModuleRegistry::class)->all() as $module) {
            foreach ($module->providers as $provider) {
                $this->app->register($provider);
            }
        }
    }

    public function boot(ModuleRegistry $registry): void
    {
        $this->registerPolicyGuesser();
        $this->registerFactoryGuesser();

        foreach ($registry->all() as $module) {
            foreach ($module->policies as $model => $policy) {
                Gate::policy($model, $policy);
            }

            if (is_dir($module->path('Database/Migrations'))) {
                $this->loadMigrationsFrom($module->path('Database/Migrations'));
            }

            if (! $this->app->routesAreCached()) {
                $this->registerRoutes($module);
            }

            if ($this->app->runningInConsole()) {
                $this->registerCommands($module);
            }
        }
    }

    /**
     * routes/web.php: middleware web + auth + verified, nama route bebas (mis. "pengguna.index").
     * routes/api.php: prefix "api", nama "api.", middleware "api"; autentikasi diatur oleh modul.
     */
    protected function registerRoutes(Module $module): void
    {
        if (is_file($module->path('routes/web.php'))) {
            Route::middleware(['web', 'auth', 'verified'])->group($module->path('routes/web.php'));
        }

        if (is_file($module->path('routes/api.php'))) {
            Route::prefix('api')
                ->name('api.')
                ->middleware('api')
                ->group($module->path('routes/api.php'));
        }
    }

    /**
     * Artisan command modul: app/Http/Modules/{Modul}/Console/*.php
     */
    protected function registerCommands(Module $module): void
    {
        $commands = collect(glob($module->path('Console/*.php')) ?: [])
            ->map(fn (string $file) => $module->namespace('Console\\'.basename($file, '.php')))
            ->filter(fn (string $class) => is_subclass_of($class, Command::class))
            ->values()
            ->all();

        $this->commands($commands);
    }

    /**
     * App\Http\Modules\X\Models\Y => App\Http\Modules\X\Policies\YPolicy;
     * model di luar modul tetap memakai konvensi App\Policies\YPolicy.
     */
    protected function registerPolicyGuesser(): void
    {
        Gate::guessPolicyNamesUsing(function (string $class): array {
            if (self::isModuleModel($class)) {
                return [Str::replace('\\Models\\', '\\Policies\\', $class).'Policy'];
            }

            return ['App\\Policies\\'.class_basename($class).'Policy'];
        });
    }

    /**
     * App\Http\Modules\X\Models\Y => App\Http\Modules\X\Database\Factories\YFactory;
     * model lain tetap memakai konvensi bawaan Database\Factories\*Factory.
     */
    protected function registerFactoryGuesser(): void
    {
        Factory::guessFactoryNamesUsing(function (string $modelName): string {
            if (self::isModuleModel($modelName)) {
                $factory = Str::replace('\\Models\\', '\\Database\\Factories\\', $modelName).'Factory';
            } else {
                $relative = Str::startsWith($modelName, 'App\\Models\\')
                    ? Str::after($modelName, 'App\\Models\\')
                    : Str::after($modelName, 'App\\');

                $factory = 'Database\\Factories\\'.$relative.'Factory';
            }

            /** @var class-string<Factory<Model>> $factory */
            return $factory;
        });
    }

    protected static function isModuleModel(string $class): bool
    {
        return Str::startsWith($class, 'App\\Http\\Modules\\') && Str::contains($class, '\\Models\\');
    }
}
