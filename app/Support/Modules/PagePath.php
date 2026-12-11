<?php

namespace App\Support\Modules;

/**
 * Memetakan nama komponen Inertia ke file sumbernya (untuk @vite di app.blade.php):
 * "Pengguna::Index" => app/Http/Modules/Pengguna/Pages/Index.vue,
 * "settings/Profile" => resources/js/pages/settings/Profile.vue.
 */
final class PagePath
{
    public static function for(string $component): string
    {
        if (str_contains($component, '::')) {
            [$module, $page] = explode('::', $component, 2);

            return "app/Http/Modules/{$module}/Pages/{$page}.vue";
        }

        return "resources/js/pages/{$component}.vue";
    }
}
