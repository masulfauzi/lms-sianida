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
    | Peran untuk pendaftaran mandiri
    |--------------------------------------------------------------------------
    |
    | Pengguna yang mendaftar sendiri lewat /register TIDAK mendapat peran apa
    | pun secara default; admin yang menetapkan perannya. Nilai yang diizinkan
    | hanya null atau "siswa" (lihat App\Actions\Fortify\CreateNewUser),
    | peran admin/guru tidak pernah bisa didapat lewat pendaftaran mandiri.
    |
    */

    'registration_role' => env('REGISTRATION_ROLE') ?: null,

    /*
    |--------------------------------------------------------------------------
    | Akun admin awal
    |--------------------------------------------------------------------------
    |
    | Dibaca oleh Database\Seeders\AdminSeeder. Tidak ada kata sandi bawaan:
    | seeder gagal bila SEED_ADMIN_EMAIL atau SEED_ADMIN_PASSWORD kosong.
    |
    */

    'seed_admin' => [
        'name' => env('SEED_ADMIN_NAME') ?: 'Administrator',
        'email' => env('SEED_ADMIN_EMAIL'),
        'password' => env('SEED_ADMIN_PASSWORD'),
    ],

];
