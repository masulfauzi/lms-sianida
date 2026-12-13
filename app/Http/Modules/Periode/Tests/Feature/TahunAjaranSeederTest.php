<?php

namespace App\Http\Modules\Periode\Tests\Feature;

use App\Http\Modules\Periode\Database\Seeders\TahunAjaranSeeder;
use App\Http\Modules\Periode\Models\TahunAjaran;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class TahunAjaranSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_fresh_database_gets_a_default_period_and_seeder_is_idempotent(): void
    {
        $this->seed(TahunAjaranSeeder::class);
        $this->seed(TahunAjaranSeeder::class);

        $this->assertSame(2, TahunAjaran::withTrashed()->count());

        $default = TahunAjaran::query()->default()->sole();
        $this->assertSame('2026/2027', $default->nama);
        $this->assertSame('2026-07-01', $default->mulai->toDateString());
        $this->assertSame('2027-06-30', $default->selesai->toDateString());

        $lama = TahunAjaran::query()->where('nama', '2025/2026')->sole();
        $this->assertFalse($lama->is_default);
        $this->assertSame('2025-07-01', $lama->mulai->toDateString());
        $this->assertSame('2026-06-30', $lama->selesai->toDateString());
    }

    public function test_it_never_changes_an_existing_default(): void
    {
        $existing = TahunAjaran::factory()->tahun(2030)->default()->create();

        $this->seed(TahunAjaranSeeder::class);

        $this->assertTrue($existing->refresh()->is_default);
        $this->assertSame(1, TahunAjaran::query()->default()->count());
        $this->assertFalse(TahunAjaran::query()->where('nama', '2026/2027')->sole()->is_default);
    }

    public function test_it_makes_existing_2026_2027_default_only_when_no_default_exists(): void
    {
        $row = TahunAjaran::factory()->tahun(2026)->create();

        $this->seed(TahunAjaranSeeder::class);

        $this->assertTrue($row->refresh()->is_default);
        $this->assertSame(1, TahunAjaran::query()->where('nama', '2026/2027')->count());
    }

    public function test_it_does_not_recreate_or_restore_deleted_periods(): void
    {
        $default = TahunAjaran::factory()->tahun(2030)->default()->create();
        $deleted = TahunAjaran::factory()->tahun(2025)->create();
        $deleted->delete();

        $this->seed(TahunAjaranSeeder::class);

        $this->assertSoftDeleted($deleted);
        $this->assertSame(0, TahunAjaran::query()->where('nama', '2025/2026')->count());
        $this->assertTrue($default->refresh()->is_default);
    }

    public function test_database_seeder_runs_module_seeders(): void
    {
        config(['roles.seed_admin_password' => 'sandi-uji-'.Str::random(12)]);

        $this->seed(DatabaseSeeder::class);

        $this->assertSame('2026/2027', TahunAjaran::query()->default()->sole()->nama);
    }
}
