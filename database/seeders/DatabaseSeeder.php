<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed data wajib: peran/permission lalu akun admin awal (butuh SEED_ADMIN_PASSWORD di .env).
     * Seeder data contoh milik modul dijalankan manual, mis.
     * php artisan db:seed --class="App\Http\Modules\{Modul}\Database\Seeders\{Modul}Seeder".
     */
    public function run(): void
    {
        $this->call([
            RolePermissionSeeder::class,
            AdminSeeder::class,
        ]);
    }
}
