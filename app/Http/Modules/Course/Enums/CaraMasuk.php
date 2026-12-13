<?php

namespace App\Http\Modules\Course\Enums;

/**
 * course_members.cara_masuk: cara masuk terakhir (diperbarui saat keanggotaan lama dipulihkan).
 */
enum CaraMasuk: string
{
    case Kode = 'kode';
    case Ditambahkan = 'ditambahkan';

    public function label(): string
    {
        return match ($this) {
            self::Kode => 'Kode gabung',
            self::Ditambahkan => 'Ditambahkan',
        };
    }
}
