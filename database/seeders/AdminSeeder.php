<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Membuat akun admin awal (admin@mail.com, "Administrator").
 *
 * Kata sandi hanya dari env SEED_ADMIN_PASSWORD (config roles.seed_admin_password);
 * tidak ada kata sandi bawaan. Idempoten: bila akun sudah ada, kata sandinya tidak
 * diubah; hanya peran admin dan status email terverifikasi yang dipastikan.
 */
class AdminSeeder extends Seeder
{
    public const string EMAIL = 'admin@mail.com';

    public const string NAME = 'Administrator';

    public function run(): void
    {
        $password = (string) config('roles.seed_admin_password');

        if (trim($password) === '') {
            throw new RuntimeException(
                'SEED_ADMIN_PASSWORD belum diisi. Isi kata sandi admin awal di file .env '
                .'(tidak ada kata sandi bawaan), lalu jalankan ulang seeder.'
            );
        }

        $user = User::query()->where('email', self::EMAIL)->first();

        if (! $user) {
            $user = new User;
            $user->forceFill([
                'name' => self::NAME,
                'email' => self::EMAIL,
                'password' => $password,
                'email_verified_at' => now(),
            ])->save();

            $this->command?->info('Admin awal '.self::EMAIL.' dibuat.');
        } else {
            if ($user->email_verified_at === null) {
                $user->forceFill(['email_verified_at' => now()])->save();
            }

            $this->command?->warn('Pengguna '.self::EMAIL.' sudah ada; kata sandi tidak diubah.');
        }

        $user->assignRole(Role::Admin->value);
    }
}
