<?php

namespace App\Http\Modules\Tugas\Enums;

/**
 * Status jawaban siswa (`submissions.status`). Transisi dijaga Services\SubmissionService:
 *
 * - (tanpa baris) / belum  -> belum        simpan draf siswa (jendela pengumpulan terbuka)
 * - (tanpa baris) / belum  -> dikumpulkan  siswa mengumpulkan (jendela pengumpulan terbuka)
 * - dikumpulkan            -> dikumpulkan  siswa memperbarui jawaban (jendela pengumpulan terbuka)
 * - dikembalikan           -> dikembalikan simpan draf revisi (tanpa batas waktu)
 * - dikembalikan           -> dikumpulkan  siswa mengumpulkan revisi (tanpa batas waktu)
 * - apa pun / tanpa baris  -> dinilai      guru/admin menilai (juga tanpa jawaban dan tugas luring)
 * - dikumpulkan / dinilai  -> dikembalikan guru/admin mengembalikan untuk revisi (dengan komentar)
 *
 * Jawaban berstatus dinilai tidak bisa diubah siswa.
 */
enum SubmissionStatus: string
{
    case Belum = 'belum';
    case Dikumpulkan = 'dikumpulkan';
    case Dikembalikan = 'dikembalikan';
    case Dinilai = 'dinilai';

    public function label(): string
    {
        return match ($this) {
            self::Belum => 'Belum dikumpulkan',
            self::Dikumpulkan => 'Dikumpulkan',
            self::Dikembalikan => 'Dikembalikan untuk revisi',
            self::Dinilai => 'Dinilai',
        };
    }
}
