<?php

namespace App\Services\Sianida;

/**
 * Data siswa hasil verifikasi kredensial di Sianida.
 */
final readonly class SianidaSiswa
{
    public function __construct(
        public string $userId,
        public string $siswaId,
        public string $username,
        public string $name,
        public ?string $email,
        public ?string $nis,
        public ?string $nisn,
        public ?string $kelasId,
        public ?string $kelasNama,
        public ?string $tingkat,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromResponse(array $data): self
    {
        $kelas = is_array($data['kelas'] ?? null) ? $data['kelas'] : [];

        return new self(
            userId: (string) $data['user_id'],
            siswaId: (string) $data['siswa_id'],
            username: (string) $data['username'],
            name: (string) $data['name'],
            email: self::nullableString($data['email'] ?? null),
            nis: self::nullableString($data['nis'] ?? null),
            nisn: self::nullableString($data['nisn'] ?? null),
            kelasId: self::nullableString($kelas['id'] ?? null),
            kelasNama: self::nullableString($kelas['nama'] ?? null),
            tingkat: self::nullableString($kelas['tingkat'] ?? null),
        );
    }

    private static function nullableString(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_scalar($value) ? (string) $value : null;
    }
}
