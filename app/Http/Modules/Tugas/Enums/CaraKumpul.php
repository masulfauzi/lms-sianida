<?php

namespace App\Http\Modules\Tugas\Enums;

/**
 * Cara siswa mengumpulkan tugas (`assignments.cara_kumpul`).
 */
enum CaraKumpul: string
{
    case File = 'file';
    case Teks = 'teks';
    case Keduanya = 'keduanya';
    case Luring = 'luring';

    public function label(): string
    {
        return match ($this) {
            self::File => 'Unggah berkas',
            self::Teks => 'Jawaban teks',
            self::Keduanya => 'Berkas dan/atau teks',
            self::Luring => 'Luring (tanpa unggahan)',
        };
    }

    public function acceptsFiles(): bool
    {
        return $this === self::File || $this === self::Keduanya;
    }

    public function acceptsText(): bool
    {
        return $this === self::Teks || $this === self::Keduanya;
    }

    /**
     * Luring: siswa tidak mengumpulkan lewat aplikasi; guru langsung menilai.
     */
    public function isOnline(): bool
    {
        return $this !== self::Luring;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $c) => ['value' => $c->value, 'label' => $c->label()], self::cases());
    }
}
