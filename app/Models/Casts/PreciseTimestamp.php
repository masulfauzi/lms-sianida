<?php

namespace App\Models\Casts;

use Carbon\CarbonInterface;
use DateTimeInterface;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Database\Eloquent\SerializesCastableAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;

/**
 * Timestamp berpresisi mikrodetik (kolom `timestamp(..., 6)`).
 *
 * Cast `datetime` bawaan menyimpan dengan format tanggal grammar (`Y-m-d H:i:s`), sehingga
 * pecahan detik hilang. Cast ini selalu menyimpan `Y-m-d H:i:s.u`, jadi nilai di atribut model
 * sama persis dengan nilai di database (MySQL `TIMESTAMP(6)` maupun teks di SQLite) dan bisa
 * dibandingkan dengan `=`. Dipakai untuk `deleted_at` di semua model IsDomainModel.
 *
 * @implements CastsAttributes<CarbonInterface, mixed>
 */
class PreciseTimestamp implements CastsAttributes, SerializesCastableAttributes
{
    public const string FORMAT = 'Y-m-d H:i:s.u';

    /**
     * Ubah nilai apa pun (Carbon, DateTime, string) ke format penyimpanan mikrodetik.
     */
    public static function format(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $date = $value instanceof DateTimeInterface ? Date::instance($value) : Date::parse((string) $value);

        return $date->format(self::FORMAT);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?CarbonInterface
    {
        if ($value === null || $value === '') {
            return null;
        }

        return $value instanceof DateTimeInterface ? Date::instance($value) : Date::parse((string) $value);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return self::format($value);
    }

    /**
     * Sama dengan serialisasi tanggal bawaan Eloquent (ISO 8601, UTC).
     *
     * @param  array<string, mixed>  $attributes
     */
    public function serialize(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value instanceof CarbonInterface ? $value->toJSON() : null;
    }
}
