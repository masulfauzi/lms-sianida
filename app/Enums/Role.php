<?php

namespace App\Enums;

/**
 * Peran inti LMS. Permission tiap peran dideklarasikan di module.json modul;
 * peran admin otomatis menerima semua permission (lihat config/roles.php).
 */
enum Role: string
{
    case Admin = 'admin';
    case Guru = 'guru';
    case Siswa = 'siswa';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
            self::Guru => 'Guru',
            self::Siswa => 'Siswa',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $role) => $role->value, self::cases());
    }
}
