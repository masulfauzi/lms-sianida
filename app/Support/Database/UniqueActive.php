<?php

namespace App\Support\Database;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\ColumnDefinition;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Fluent;

/**
 * Index unik yang hanya berlaku untuk baris yang belum di-soft-delete.
 *
 * Menambahkan kolom bantu generated (virtual) `not_deleted`:
 * `CASE WHEN deleted_at IS NULL THEN 1 ELSE NULL END`, lalu index unik pada
 * (kolom..., not_deleted). Baris aktif bernilai 1 sehingga tetap unik; baris
 * terhapus bernilai NULL, dan NULL tidak pernah bentrok di index unik MySQL
 * maupun SQLite.
 *
 * Pemakaian di migration (setelah `softDeletes(precision: 6)`):
 *
 *     $table->uniqueActive('email');
 *     $table->uniqueActive(['course_id', 'user_id']);
 */
class UniqueActive
{
    public const string COLUMN = 'not_deleted';

    public static function register(): void
    {
        Blueprint::macro('uniqueActive', function (string|array $columns, ?string $index = null, string $deletedAtColumn = 'deleted_at'): Fluent {
            /** @var Blueprint $this */
            UniqueActive::ensureMarkerColumn($this, $deletedAtColumn);

            return $this->unique([...(array) $columns, UniqueActive::COLUMN], $index);
        });
    }

    /**
     * Tambahkan kolom bantu sekali per tabel (beberapa index unik-aktif memakai kolom yang sama).
     */
    public static function ensureMarkerColumn(Blueprint $table, string $deletedAtColumn = 'deleted_at'): ?ColumnDefinition
    {
        $alreadyAdded = collect($table->getAddedColumns())
            ->contains(fn (ColumnDefinition $column) => $column->get('name') === self::COLUMN);

        if ($alreadyAdded || Schema::hasColumn($table->getTable(), self::COLUMN)) {
            return null;
        }

        return $table->boolean(self::COLUMN)
            ->nullable()
            ->virtualAs("case when {$deletedAtColumn} is null then 1 else null end");
    }
}
