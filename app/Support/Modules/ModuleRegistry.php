<?php

namespace App\Support\Modules;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;

/**
 * Memindai app/Http/Modules/* dan menyediakan daftar modul, menu sidebar,
 * serta daftar permission yang dideklarasikan di module.json.
 */
class ModuleRegistry
{
    /** @var Collection<int, Module>|null */
    protected ?Collection $modules = null;

    public function __construct(protected string $basePath) {}

    public function basePath(): string
    {
        return $this->basePath;
    }

    /**
     * @return Collection<int, Module>
     */
    public function all(): Collection
    {
        return $this->modules ??= collect(glob($this->basePath.'/*', GLOB_ONLYDIR) ?: [])
            ->filter(fn (string $path) => is_file($path.'/module.json'))
            ->map(fn (string $path) => Module::fromPath($path))
            ->sortBy([['order', 'asc'], ['name', 'asc']])
            ->values();
    }

    public function find(string $name): ?Module
    {
        return $this->all()->first(fn (Module $module) => $module->name === $name);
    }

    /**
     * Seeder data wajib dari `"seeders"` di module.json, urut sesuai urutan modul.
     *
     * @return list<class-string>
     */
    public function seeders(): array
    {
        return array_values($this->all()->flatMap(fn (Module $module) => $module->seeders)->all());
    }

    /**
     * Semua permission dari module.json setiap modul ditambah config/roles.php.
     *
     * @return array<string, array{label: string, roles: list<string>}>
     */
    public function permissions(): array
    {
        $permissions = [];

        /** @var array<string, array{label?: string, roles?: list<string>}> $extra */
        $extra = config('roles.permissions', []);

        $sources = $this->all()
            ->map(fn (Module $module) => $module->permissions)
            ->push($extra);

        foreach ($sources as $source) {
            foreach ($source as $name => $definition) {
                $permissions[$name] = [
                    'label' => $definition['label'] ?? $permissions[$name]['label'] ?? $name,
                    'roles' => array_values(array_unique([
                        ...($permissions[$name]['roles'] ?? []),
                        ...($definition['roles'] ?? []),
                    ])),
                ];
            }
        }

        ksort($permissions);

        return $permissions;
    }

    /**
     * Menu sidebar yang boleh dilihat user, dikelompokkan per grup.
     *
     * @return array<int, array{label: string, items: array<int, array{title: string, icon: string, route: string, href: string}>}>
     */
    public function menuFor(?User $user): array
    {
        if (! $user) {
            return [];
        }

        return $this->all()
            ->flatMap(fn (Module $module) => collect($module->menu)->map(fn (array $item) => [
                'title' => $item['label'] ?? $module->label,
                'icon' => $item['icon'] ?? $module->icon,
                'route' => $item['route'],
                'permission' => $item['permission'] ?? null,
                'group' => $item['group'] ?? 'Menu',
                'order' => $item['order'] ?? $module->order,
            ]))
            ->filter(fn (array $item) => Route::has($item['route']))
            ->filter(fn (array $item) => $item['permission'] === null || $user->can($item['permission']))
            ->sortBy('order')
            ->groupBy('group')
            ->map(fn (Collection $items, string $group) => [
                'label' => $group,
                'items' => $items->map(fn (array $item) => [
                    'title' => $item['title'],
                    'icon' => $item['icon'],
                    'route' => $item['route'],
                    'href' => route($item['route'], absolute: false),
                ])->values()->all(),
            ])
            ->values()
            ->all();
    }
}
