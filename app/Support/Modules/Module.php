<?php

namespace App\Support\Modules;

use JsonException;
use RuntimeException;

/**
 * Representasi satu modul di app/Http/Modules beserta isi module.json-nya.
 */
final readonly class Module
{
    /**
     * @param  list<array{label?: string, route: string, icon?: string, permission?: string|null, group?: string, order?: int}>  $menu
     * @param  array<string, array{label?: string, roles?: list<string>}>  $permissions
     * @param  array<class-string, class-string>  $policies  model di luar modul => policy di dalam modul
     * @param  list<class-string>  $providers  service provider modul yang didaftarkan otomatis
     * @param  list<class-string>  $seeders  seeder data wajib yang dijalankan DatabaseSeeder
     */
    public function __construct(
        public string $name,
        public string $path,
        public string $label,
        public string $icon,
        public int $order,
        public array $menu = [],
        public array $permissions = [],
        public array $policies = [],
        public array $providers = [],
        public array $seeders = [],
    ) {}

    public static function fromPath(string $path): self
    {
        $name = basename($path);
        $manifest = [];
        $file = $path.'/module.json';

        if (is_file($file)) {
            try {
                $manifest = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
            } catch (JsonException $e) {
                throw new RuntimeException("module.json modul [{$name}] tidak valid: {$e->getMessage()}", previous: $e);
            }
        }

        /** @var array{label?: string, icon?: string, order?: int, menu?: list<array{label?: string, route: string, icon?: string, permission?: string|null, group?: string, order?: int}>, permissions?: array<string, array{label?: string, roles?: list<string>}>, policies?: array<class-string, class-string>, providers?: list<class-string>, seeders?: list<class-string>} $manifest */
        return new self(
            name: $name,
            path: $path,
            label: $manifest['label'] ?? $name,
            icon: $manifest['icon'] ?? 'box',
            order: (int) ($manifest['order'] ?? 100),
            menu: $manifest['menu'] ?? [],
            permissions: $manifest['permissions'] ?? [],
            policies: $manifest['policies'] ?? [],
            providers: $manifest['providers'] ?? [],
            seeders: $manifest['seeders'] ?? [],
        );
    }

    public function namespace(string $suffix = ''): string
    {
        return 'App\\Http\\Modules\\'.$this->name.($suffix !== '' ? '\\'.$suffix : '');
    }

    public function path(string $relative = ''): string
    {
        return $this->path.($relative !== '' ? '/'.$relative : '');
    }
}
