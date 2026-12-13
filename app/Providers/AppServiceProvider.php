<?php

namespace App\Providers;

use App\Services\AttachmentPreviewService;
use App\Services\AttachmentService;
use App\Support\Database\UniqueActive;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        // $table->uniqueActive(...) untuk migration tabel ber-soft-delete.
        UniqueActive::register();

        // Pratinjau lampiran ikut disalin (atau diantrekan ulang) saat lampiran diduplikasi, mis. salin course.
        AttachmentService::afterDuplicate(
            fn ($source, $copy, $track) => $this->app->make(AttachmentPreviewService::class)->duplicate($source, $copy, $track),
            'pratinjau',
        );
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
