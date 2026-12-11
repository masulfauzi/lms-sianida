<?php

namespace Tests\Feature;

use Illuminate\Filesystem\Filesystem;
use Tests\TestCase;

class MakeModuleCommandTest extends TestCase
{
    protected string $basePath;

    protected function setUp(): void
    {
        parent::setUp();

        // Folder sementara di luar app/ agar tidak ada sisa modul di repositori.
        $this->basePath = sys_get_temp_dir().'/lms-make-module-'.bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->basePath);

        parent::tearDown();
    }

    public function test_it_scaffolds_a_complete_module(): void
    {
        $this->artisan('make:module', ['name' => 'MataPelajaran', '--path' => $this->basePath, '--group' => 'Akademik'])
            ->assertSuccessful();

        $module = $this->basePath.'/MataPelajaran';
        $migrations = glob($module.'/Database/Migrations/*_create_mata_pelajaran_table.php') ?: [];

        $this->assertCount(1, $migrations);

        foreach ([
            'module.json',
            'routes/web.php',
            'Controllers/MataPelajaranController.php',
            'Requests/MataPelajaranRequest.php',
            'Models/MataPelajaran.php',
            'Policies/MataPelajaranPolicy.php',
            'Services/MataPelajaranService.php',
            'Pages/Index.vue',
            'Database/Factories/MataPelajaranFactory.php',
            'Database/Seeders/MataPelajaranSeeder.php',
            'Tests/Feature/MataPelajaranTest.php',
        ] as $file) {
            $this->assertFileExists($module.'/'.$file);
        }

        $manifest = json_decode((string) file_get_contents($module.'/module.json'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('MataPelajaran', $manifest['name']);
        $this->assertSame('mata-pelajaran.index', $manifest['menu'][0]['route']);
        $this->assertSame('Akademik', $manifest['menu'][0]['group']);
        $this->assertArrayHasKey('mata_pelajaran.lihat', $manifest['permissions']);

        $controller = (string) file_get_contents($module.'/Controllers/MataPelajaranController.php');
        $this->assertStringContainsString('namespace App\Http\Modules\MataPelajaran\Controllers;', $controller);
        $this->assertStringContainsString("Inertia::render('MataPelajaran::Index'", $controller);
        $this->assertStringContainsString("Route::put('/{mataPelajaran}'", (string) file_get_contents($module.'/routes/web.php'));
        $this->assertStringContainsString("Schema::create('mata_pelajaran'", (string) file_get_contents($migrations[0]));
        $this->assertStringContainsString('{{ item.name }}', (string) file_get_contents($module.'/Pages/Index.vue'));

        // Tidak boleh ada placeholder stub yang tertinggal.
        foreach ((new Filesystem)->allFiles($module) as $file) {
            $this->assertDoesNotMatchRegularExpression('/\{\{[A-Za-z]+\}\}/', $file->getContents(), $file->getRelativePathname());
            $this->assertStringNotContainsString('{{', $file->getRelativePathname());
        }

        // Semua file PHP hasil generator valid secara sintaks.
        foreach (glob($module.'/{,*/,*/*/}*.php', GLOB_BRACE) ?: [] as $php) {
            exec(escapeshellarg(PHP_BINARY).' -l '.escapeshellarg($php).' 2>&1', $output, $exit);
            $this->assertSame(0, $exit, implode("\n", $output));
        }
    }

    public function test_it_refuses_invalid_or_existing_names(): void
    {
        $this->artisan('make:module', ['name' => 'bukan-studly', '--path' => $this->basePath])->assertFailed();

        $this->artisan('make:module', ['name' => 'Kelas', '--path' => $this->basePath])->assertSuccessful();
        $this->artisan('make:module', ['name' => 'Kelas', '--path' => $this->basePath])->assertFailed();
    }
}
