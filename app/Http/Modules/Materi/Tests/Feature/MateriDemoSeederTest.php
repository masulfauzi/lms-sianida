<?php

namespace App\Http\Modules\Materi\Tests\Feature;

use App\Http\Modules\Course\Database\Seeders\CourseDemoSeeder;
use App\Http\Modules\Materi\Database\Seeders\MateriDemoSeeder;
use App\Http\Modules\Materi\Enums\MaterialType;
use App\Http\Modules\Materi\Models\Material;
use App\Models\Attachment;

class MateriDemoSeederTest extends MateriTestCase
{
    protected function runAs(string $env): void
    {
        config(['roles.seed_admin_password' => 'rahasia-lokal-123']);
        $this->app->detectEnvironment(fn () => $env);

        try {
            (new CourseDemoSeeder)->setContainer($this->app)->__invoke();
            (new MateriDemoSeeder)->setContainer($this->app)->__invoke();
        } finally {
            $this->app->detectEnvironment(fn () => 'testing');
        }
    }

    public function test_it_does_nothing_outside_local(): void
    {
        $this->runAs('production');

        $this->assertSame(0, Material::withTrashed()->count());
    }

    public function test_it_adds_one_text_and_one_link_material_once(): void
    {
        $this->runAs('local');
        $this->runAs('local');

        $materials = Material::query()->orderBy('urutan')->get();
        $this->assertCount(2, $materials);
        $this->assertSame([MaterialType::Teks, MaterialType::Tautan], $materials->pluck('jenis')->all());
        $this->assertTrue($materials->every(fn (Material $m) => $m->terbit));
        $this->assertStringStartsWith('https://', (string) $materials[1]->url);
        $this->assertSame(0, Attachment::query()->count(), 'Tanpa berkas biner.');
    }

    public function test_it_is_registered_after_the_course_demo_seeder(): void
    {
        $seeders = json_decode((string) file_get_contents(app_path('Http/Modules/Materi/module.json')), true)['seeders'] ?? [];

        $this->assertSame([MateriDemoSeeder::class], $seeders);
    }
}
