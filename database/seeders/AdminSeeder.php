<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Membuat akun admin awal dari env SEED_ADMIN_NAME, SEED_ADMIN_EMAIL, SEED_ADMIN_PASSWORD.
 * Tidak ada kata sandi bawaan. Bila akun dengan email tersebut sudah ada, kata sandinya
 * tidak diubah; hanya peran admin yang dipastikan terpasang.
 */
class AdminSeeder extends Seeder
{
    public function run(): void
    {
        /** @var array{name: string|null, email: string|null, password: string|null} $config */
        $config = config('roles.seed_admin');

        $email = trim((string) $config['email']);
        $password = (string) $config['password'];

        if ($email === '' || $password === '') {
            throw new RuntimeException(
                'SEED_ADMIN_EMAIL dan SEED_ADMIN_PASSWORD wajib diisi di .env sebelum menjalankan AdminSeeder (tidak ada kata sandi bawaan).'
            );
        }

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException("SEED_ADMIN_EMAIL [{$email}] bukan alamat email yang valid.");
        }

        $user = User::query()->where('email', strtolower($email))->first();

        if (! $user) {
            $user = new User;
            $user->forceFill([
                'name' => $config['name'] ?: 'Administrator',
                'email' => strtolower($email),
                'password' => $password,
                'email_verified_at' => now(),
            ])->save();

            $this->command?->info("Admin awal {$user->email} dibuat.");
        } else {
            $this->command?->warn("Pengguna {$user->email} sudah ada; kata sandi tidak diubah.");
        }

        $user->assignRole(Role::Admin->value);
    }
}
