<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * Hapus (soft delete) akun siswa lama yang dibuat manual di LMS, sebelum login siswa
 * beralih ke SSO Sianida. Akun siswa SSO (`sianida_user_id` terisi) dan akun yang juga
 * guru/admin tidak disentuh. Soft delete: akun bisa dipulihkan admin lewat modul Pengguna.
 *
 * Tanpa --force hanya menampilkan daftar (dry run).
 */
class HapusSiswaLokal extends Command
{
    protected $signature = 'sso:hapus-siswa-lokal
        {--force : Benar-benar menghapus; tanpa opsi ini hanya pratinjau}';

    protected $description = 'Soft delete akun siswa lama (non-SSO) yang dibuat manual di LMS';

    public function handle(): int
    {
        $query = User::query()
            ->whereNull('sianida_user_id')
            ->whereHas('roles', fn (Builder $q) => $q->where('name', Role::Siswa->value))
            ->whereDoesntHave('roles', fn (Builder $q) => $q->whereIn('name', [Role::Admin->value, Role::Guru->value]));

        $total = (clone $query)->count();

        if ($total === 0) {
            $this->components->info('Tidak ada akun siswa lokal.');

            return self::SUCCESS;
        }

        $this->table(['Nama', 'Email', 'Dibuat'], (clone $query)
            ->orderBy('name')
            ->limit(50)
            ->get(['name', 'email', 'created_at'])
            ->map(fn (User $u) => [$u->name, $u->email, $u->created_at?->toDateString()])
            ->all());

        if ($total > 50) {
            $this->line('… dan '.($total - 50).' akun lain.');
        }

        if (! $this->option('force')) {
            $this->components->warn("{$total} akun siswa lokal akan dihapus. Jalankan ulang dengan --force untuk menghapus.");

            return self::SUCCESS;
        }

        $deleted = 0;
        $query->chunkById(200, function ($users) use (&$deleted) {
            foreach ($users as $user) {
                // delete() lewat model agar sesi & token "ingat saya" ikut diakhiri.
                $user->delete();
                $deleted++;
            }
        });

        $this->components->info("{$deleted} akun siswa lokal dihapus (soft delete).");

        return self::SUCCESS;
    }
}
