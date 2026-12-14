<?php

namespace App\Services\Sianida;

use RuntimeException;

/**
 * Kredensial benar, tetapi akun Sianida tidak boleh masuk LMS sebagai siswa
 * (bukan akun siswa atau siswa sudah lulus).
 */
class SianidaAccessDeniedException extends RuntimeException
{
    public const string BUKAN_SISWA = 'bukan_siswa';

    public const string LULUS = 'lulus';

    public function __construct(public readonly string $reason)
    {
        parent::__construct("Akses siswa ditolak Sianida: {$reason}");
    }
}
