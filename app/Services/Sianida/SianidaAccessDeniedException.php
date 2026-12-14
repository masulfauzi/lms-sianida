<?php

namespace App\Services\Sianida;

use RuntimeException;

/**
 * Kredensial benar, tetapi akun Sianida tidak boleh masuk LMS
 * (bukan siswa/guru, siswa sudah lulus, atau guru tidak aktif).
 */
class SianidaAccessDeniedException extends RuntimeException
{
    public const string BUKAN_SISWA_ATAU_GURU = 'bukan_siswa_atau_guru';

    public const string LULUS = 'lulus';

    public const string GURU_NONAKTIF = 'guru_nonaktif';

    public function __construct(public readonly string $reason)
    {
        parent::__construct("Akses siswa ditolak Sianida: {$reason}");
    }
}
