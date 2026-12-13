<?php

namespace Database\Seeders;

use App\Support\Modules\ModuleRegistry;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed data wajib: peran/permission, akun admin awal (butuh SEED_ADMIN_PASSWORD di .env),
     * lalu seeder wajib modul (`"seeders"` di module.json, mis. tahun ajaran default).
     * Seeder data contoh milik modul dijalankan manual, mis.
     * php artisan db:seed --class="App\Http\Modules\{Modul}\Database\Seeders\{Modul}Seeder".
     */
    public function run(): void
    {
        $this->call([
            RolePermissionSeeder::class,
            AdminSeeder::class,
            ...app(ModuleRegistry::class)->seeders(),
        ]);
    }
}
