<?php

namespace App\Models\Concerns;

use App\Support\Database\UniqueActive;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Konvensi semua tabel domain (docs/RENCANA-LMS.md):
 * primary key UUID v7 (HasUuids), soft delete, dan soft delete/pulih berantai.
 *
 * Pasangan migration-nya: `$table->uuid('id')->primary()`, `$table->softDeletes(precision: 6)`,
 * foreign key `foreignUuid(...)->constrained()->restrictOnDelete()`, dan
 * `$table->uniqueActive(...)` untuk kolom yang harus unik di antara data aktif.
 *
 * @mixin Model
 */
trait IsDomainModel
{
    use CascadesSoftDeletes, HasUuids;

    /**
     * Kolom bantu index unik-aktif tidak perlu ikut ke JSON/Inertia.
     */
    public function initializeIsDomainModel(): void
    {
        $this->makeHidden(UniqueActive::COLUMN);
    }
}
