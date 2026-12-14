<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use App\Services\Sianida\SianidaAccountProvisioner;
use App\Services\Sianida\SianidaClient;
use App\Services\Sianida\SianidaUnavailableException;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Tautkan akun guru LMS lama ke akun Sianida berdasarkan email (tanpa membedakan
 * huruf besar/kecil). Hanya guru aktif, bukan admin, dan belum tertaut.
 *
 * Tanpa --force hanya menampilkan pratinjau. Guru yang tidak cocok atau ganda
 * dilaporkan agar email-nya bisa diperbaiki lalu command dijalankan ulang.
 */
class TautkanGuru extends Command
{
    protected $signature = 'sso:tautkan-guru
        {--force : Benar-benar menautkan; tanpa opsi ini hanya pratinjau}';

    protected $description = 'Tautkan akun guru LMS lama ke akun Sianida berdasarkan email';

    public function handle(SianidaClient $sianida, SianidaAccountProvisioner $provisioner): int
    {
        try {
            $remote = collect($sianida->guruList());
        } catch (SianidaUnavailableException $e) {
            $this->components->error('Gagal mengambil daftar guru dari Sianida: '.$e->getMessage());

            return self::FAILURE;
        }

        $byEmail = $remote
            ->filter(fn (array $g) => $g['email'] !== null)
            ->groupBy(fn (array $g) => Str::lower(trim((string) $g['email'])));

        $alreadyLinked = User::withTrashed()->whereNotNull('sianida_user_id')->pluck('sianida_user_id')->flip();

        $guru = User::query()
            ->whereNull('sianida_user_id')
            ->whereNull('deactivated_at')
            ->whereHas('roles', fn (Builder $q) => $q->where('name', Role::Guru->value))
            ->whereDoesntHave('roles', fn (Builder $q) => $q->where('name', Role::Admin->value))
            ->orderBy('name')
            ->get();

        $cocok = [];
        $masalah = [];
        $dipakai = [];

        foreach ($guru as $user) {
            $matches = $byEmail->get(Str::lower(trim($user->email)), collect());

            if ($matches->isEmpty()) {
                $masalah[] = [$user->name, $user->email, 'tidak ada guru Sianida dengan email ini'];

                continue;
            }

            if ($matches->count() > 1) {
                $masalah[] = [$user->name, $user->email, 'email dipakai '.$matches->count().' akun guru Sianida'];

                continue;
            }

            $match = $matches->first();

            if ($alreadyLinked->has($match['user_id']) || isset($dipakai[$match['user_id']])) {
                $masalah[] = [$user->name, $user->email, "akun Sianida {$match['username']} sudah tertaut ke akun LMS lain"];

                continue;
            }

            $dipakai[$match['user_id']] = true;
            $cocok[] = ['user' => $user, 'remote' => $match];
        }

        if ($cocok !== []) {
            $this->components->info(count($cocok).' guru cocok');
            $this->table(['Nama LMS', 'Email', 'Username Sianida', 'NIP', 'Aktif di Sianida'], array_map(fn ($c) => [
                $c['user']->name,
                $c['user']->email,
                $c['remote']['username'],
                $c['remote']['nip'] ?? '-',
                $c['remote']['is_aktif'] ? 'ya' : 'TIDAK',
            ], $cocok));
        }

        if ($masalah !== []) {
            $this->components->warn(count($masalah).' guru tidak bisa ditautkan (tetap login dengan email sampai diperbaiki)');
            $this->table(['Nama LMS', 'Email', 'Alasan'], $masalah);
        }

        if ($cocok === []) {
            $this->components->info('Tidak ada guru yang bisa ditautkan.');

            return self::SUCCESS;
        }

        if (! $this->option('force')) {
            $this->components->warn('Pratinjau saja. Jalankan ulang dengan --force untuk menautkan.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($cocok, $provisioner) {
            foreach ($cocok as $c) {
                $provisioner->linkGuru($c['user'], $c['remote']['user_id'], $c['remote']['username'], $c['remote']['nip']);
            }
        });

        $this->components->info(count($cocok).' guru ditautkan. Mulai sekarang mereka login dengan username Sianida.');

        return self::SUCCESS;
    }
}
