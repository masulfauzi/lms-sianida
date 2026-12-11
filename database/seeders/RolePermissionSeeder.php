<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use RuntimeException;

/**
 * Membuat peran (admin, guru, siswa) dan permission dari module.json. Idempoten.
 */
class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        if (Artisan::call('permission:sync-modules') !== 0) {
            throw new RuntimeException('Sinkronisasi permission gagal: '.Artisan::output());
        }
    }
}
