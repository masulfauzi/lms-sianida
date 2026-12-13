<?php

namespace App\Http\Modules\Course\Services;

use App\Http\Modules\Course\Models\Course;
use RuntimeException;

/**
 * Kode gabung course: pendek dan tidak ambigu saat dibacakan/diketik
 * (tanpa 0/O, 1/I/L), unik di antara course aktif.
 */
final class JoinCode
{
    public const string ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public const int LENGTH = 7;

    public static function generate(?string $exceptCourseId = null): string
    {
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $code = self::random();

            if (! self::isTaken($code, $exceptCourseId)) {
                return $code;
            }
        }

        throw new RuntimeException('Gagal membuat kode gabung unik.');
    }

    public static function random(): string
    {
        $code = '';
        $max = strlen(self::ALPHABET) - 1;

        for ($i = 0; $i < self::LENGTH; $i++) {
            $code .= self::ALPHABET[random_int(0, $max)];
        }

        return $code;
    }

    /**
     * Masukan pengguna: huruf besar, tanpa spasi/tanda hubung.
     */
    public static function normalize(string $input): string
    {
        return strtoupper((string) preg_replace('/[\s\-]+/', '', $input));
    }

    /**
     * Apakah kode dipakai course aktif lain.
     */
    public static function isTaken(string $code, ?string $exceptCourseId = null): bool
    {
        return Course::query()
            ->where('kode_gabung', $code)
            ->when($exceptCourseId !== null, fn ($q) => $q->whereKeyNot($exceptCourseId))
            ->exists();
    }
}
