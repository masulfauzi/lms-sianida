<?php

namespace App\Http\Modules\Course\Enums;

use App\Enums\Role;

/**
 * Peran di dalam course (course_members.peran). Hanya akun dengan peran aplikasi yang sama
 * yang boleh menjadi anggota dengan peran ini.
 */
enum MemberRole: string
{
    case Guru = 'guru';
    case Siswa = 'siswa';

    public function label(): string
    {
        return match ($this) {
            self::Guru => 'Guru',
            self::Siswa => 'Siswa',
        };
    }

    public function appRole(): Role
    {
        return match ($this) {
            self::Guru => Role::Guru,
            self::Siswa => Role::Siswa,
        };
    }
}
