<?php

namespace App\Services\Sianida;

use App\Enums\Role;

/**
 * Akun siswa atau guru hasil verifikasi kredensial di Sianida.
 */
final readonly class SianidaAkun
{
    public function __construct(
        public Role $peran,
        public string $userId,
        public string $username,
        public string $name,
        public ?string $email,
        public ?string $siswaId = null,
        public ?string $guruId = null,
        public ?string $nis = null,
        public ?string $nisn = null,
        public ?string $nip = null,
        public ?string $kelasId = null,
        public ?string $kelasNama = null,
        public ?string $tingkat = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromResponse(array $data): self
    {
        $peran = match ($data['peran'] ?? null) {
            'guru' => Role::Guru,
            'siswa' => Role::Siswa,
            default => throw new SianidaUnavailableException('Peran dari Sianida tidak dikenal.'),
        };
        $kelas = is_array($data['kelas'] ?? null) ? $data['kelas'] : [];

        return new self(
            peran: $peran,
            userId: (string) $data['user_id'],
            username: (string) $data['username'],
            name: (string) $data['name'],
            email: self::nullableString($data['email'] ?? null),
            siswaId: self::nullableString($data['siswa_id'] ?? null),
            guruId: self::nullableString($data['guru_id'] ?? null),
            nis: self::nullableString($data['nis'] ?? null),
            nisn: self::nullableString($data['nisn'] ?? null),
            nip: self::nullableString($data['nip'] ?? null),
            kelasId: self::nullableString($kelas['id'] ?? null),
            kelasNama: self::nullableString($kelas['nama'] ?? null),
            tingkat: self::nullableString($kelas['tingkat'] ?? null),
        );
    }

    public function isGuru(): bool
    {
        return $this->peran === Role::Guru;
    }

    private static function nullableString(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_scalar($value) ? (string) $value : null;
    }
}
