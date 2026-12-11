<?php

namespace App\Console\Commands;

use App\Support\Modules\ModuleRegistry;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;

class MakeModule extends Command
{
    protected $signature = 'make:module
        {name : Nama modul dalam StudlyCase, mis. Kelas atau MataPelajaran}
        {--group=Menu : Grup menu sidebar}
        {--path= : Folder induk modul (bawaan app/Http/Modules; dipakai untuk test)}';

    protected $description = 'Membuat kerangka modul baru di app/Http/Modules (module.json, route, controller, policy, halaman, migration, test)';

    public function handle(Filesystem $files): int
    {
        $name = (string) $this->argument('name');

        if (! preg_match('/^[A-Z][A-Za-z0-9]*$/', $name)) {
            $this->components->error('Nama modul harus StudlyCase (huruf/angka, diawali huruf kapital), mis. Kelas atau MataPelajaran.');

            return self::FAILURE;
        }

        $basePath = rtrim((string) ($this->option('path') ?: app(ModuleRegistry::class)->basePath()), '/');
        $target = $basePath.'/'.$name;

        if ($files->exists($target)) {
            $this->components->error("Modul [{$name}] sudah ada di {$target}.");

            return self::FAILURE;
        }

        $replacements = $this->replacements($name);
        $stubDir = base_path('stubs/module');

        foreach ($files->allFiles($stubDir, true) as $stub) {
            $relative = Str::replaceLast('.stub', '', strtr($stub->getRelativePathname(), $replacements));
            $path = $target.'/'.$relative;

            $files->ensureDirectoryExists(dirname($path));
            $files->put($path, strtr($stub->getContents(), $replacements));
        }

        $this->components->info("Modul [{$name}] dibuat di {$target}.");

        $this->components->bulletList([
            "Sesuaikan kolom di Database/Migrations, lalu jalankan <comment>php artisan migrate</comment> (tabel {$replacements['{{table}}']}).",
            'Isi "roles" permission di module.json bila guru/siswa perlu akses, lalu jalankan <comment>php artisan permission:sync-modules</comment> (admin otomatis mendapat semua permission).',
            'Wayfinder membuat ulang actions/routes saat <comment>npm run dev</comment>/<comment>npm run build</comment>.',
            "Halaman: <comment>/{$replacements['{{module}}']}</comment>, test: <comment>php artisan test --testsuite=Modules</comment>.",
        ]);

        return self::SUCCESS;
    }

    /**
     * @return array<string, string>
     */
    protected function replacements(string $name): array
    {
        return [
            '{{Module}}' => $name,
            '{{module}}' => Str::kebab($name),
            '{{permission}}' => Str::snake($name),
            '{{table}}' => Str::snake($name),
            '{{variable}}' => Str::camel($name),
            '{{label}}' => Str::headline($name),
            // Masuk ke module.json: di-escape sebagai isi string JSON.
            '{{group}}' => substr((string) json_encode((string) $this->option('group'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 1, -1),
            '{{timestamp}}' => now()->format('Y_m_d_His'),
        ];
    }
}
