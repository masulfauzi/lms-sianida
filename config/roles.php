<?php

use App\Enums\Role;

return [

    /*
    |--------------------------------------------------------------------------
    | Peran
    |--------------------------------------------------------------------------
    |
    | Peran yang selalu dibuat oleh `php artisan permission:sync-modules`.
    | Sumber kebenarannya enum App\Enums\Role.
    |
    */

    'roles' => Role::values(),

    /*
    |--------------------------------------------------------------------------
    | Peran dengan semua permission
    |--------------------------------------------------------------------------
    |
    | Peran ini otomatis mendapat setiap permission yang dideklarasikan,
    | termasuk permission modul baru.
    |
    */

    'all_permissions_roles' => [Role::Admin->value],

    /*
    |--------------------------------------------------------------------------
    | Permission tambahan
    |--------------------------------------------------------------------------
    |
    | Permission normalnya dideklarasikan di module.json setiap modul. Gunakan
    | daftar ini hanya untuk permission lintas modul.
    | Format: 'modul.aksi' => ['label' => '...', 'roles' => ['guru']].
    |
    */

    'permissions' => [],

    /*
    |--------------------------------------------------------------------------
    | Kata sandi admin awal
    |--------------------------------------------------------------------------
    |
    | Dibaca oleh Database\Seeders\AdminSeeder (email admin@mail.com, nama
    | Administrator). Tidak ada kata sandi bawaan: seeder gagal bila
    | SEED_ADMIN_PASSWORD kosong. Isi hanya di .env, jangan di file yang di-commit.
    |
    */

    'seed_admin_password' => env('SEED_ADMIN_PASSWORD'),

];
