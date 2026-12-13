<?php

namespace App\Http\Modules\Materi\Enums;

enum MaterialType: string
{
    case Teks = 'teks';
    case File = 'file';
    case Tautan = 'tautan';
    case Video = 'video';

    public function label(): string
    {
        return match ($this) {
            self::Teks => 'Teks',
            self::File => 'Berkas',
            self::Tautan => 'Tautan',
            self::Video => 'Video',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $type) => ['value' => $type->value, 'label' => $type->label()], self::cases());
    }
}
