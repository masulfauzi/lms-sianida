<?php

namespace App\Models\Concerns;

use App\Models\Casts\PreciseTimestamp;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOneOrMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use LogicException;

/**
 * Soft delete berantai sesuai docs/RENCANA-LMS.md:
 *
 * - Soft delete induk men-soft-delete turunannya (relasi di cascadeSoftDeletes())
 *   dalam satu transaksi dengan timestamp `deleted_at` yang sama, termasuk cucu dan seterusnya.
 * - Memulihkan induk hanya memulihkan turunan yang `deleted_at`-nya sama dengan induk
 *   (terhapus bersamanya), bukan turunan yang sudah terhapus lebih dulu.
 * - Hapus permanen (forceDelete) tidak berantai; foreign key restrictOnDelete menolaknya
 *   bila induk masih punya turunan.
 *
 * Trait ini sudah memuat SoftDeletes; jangan tambahkan SoftDeletes lagi di model.
 * Turunan wajib memakai trait ini juga (lewat IsDomainModel).
 *
 * `deleted_at` berpresisi mikrodetik (migration: `softDeletes(precision: 6)`, cast PreciseTimestamp)
 * dan dibandingkan persis, sehingga turunan yang dihapus sendiri pada detik yang sama dengan induk
 * tidak ikut dipulihkan.
 *
 * @mixin Model
 */
trait CascadesSoftDeletes
{
    use SoftDeletes {
        restore as protected restoreWithoutCascade;
    }

    /**
     * Timestamp penghapusan dari induk selama cascade berjalan.
     */
    protected mixed $cascadeDeletedAt = null;

    /**
     * Relasi turunan yang didaftarkan dari luar model (mis. oleh modul hilir), per kelas model.
     *
     * @var array<class-string, list<string>>
     */
    protected static array $registeredCascadeSoftDeletes = [];

    /**
     * `deleted_at` disimpan dan dibaca dengan presisi mikrodetik.
     */
    public function initializeCascadesSoftDeletes(): void
    {
        $this->mergeCasts([$this->getDeletedAtColumn() => PreciseTimestamp::class]);
    }

    /**
     * Nama relasi HasMany/HasOne/MorphMany/MorphOne yang ikut di-soft-delete dan dipulihkan.
     *
     * @return list<string>
     */
    public function cascadeSoftDeletes(): array
    {
        return [];
    }

    /**
     * Daftarkan relasi turunan tambahan dari luar model, agar modul hulu tidak perlu mengenal
     * modul hilir. Relasinya sendiri didaftarkan pemanggil lewat `Model::resolveRelationUsing()`.
     * Idempoten (aman dipanggil berulang, mis. setiap boot aplikasi di test).
     */
    public static function cascadeSoftDeletesTo(string $relation): void
    {
        $current = static::$registeredCascadeSoftDeletes[static::class] ?? [];

        if (! in_array($relation, $current, true)) {
            static::$registeredCascadeSoftDeletes[static::class] = [...$current, $relation];
        }
    }

    /**
     * Semua relasi yang ikut berantai: cascadeSoftDeletes() milik model + yang didaftarkan dari luar.
     *
     * @return list<string>
     */
    public function cascadeSoftDeleteRelations(): array
    {
        return array_values(array_unique([
            ...$this->cascadeSoftDeletes(),
            ...(static::$registeredCascadeSoftDeletes[static::class] ?? []),
        ]));
    }

    /**
     * Soft delete (berantai) dalam satu transaksi. Force delete tetap memakai perilaku bawaan.
     *
     * @return bool|null
     */
    public function delete()
    {
        if ($this->isForceDeleting()) {
            return parent::delete();
        }

        return $this->getConnection()->transaction(function () {
            $result = parent::delete();

            if ($result && $this->trashed()) {
                $this->cascadeSoftDeleteChildren();
            }

            return $result;
        });
    }

    /**
     * Pulihkan model beserta turunan yang terhapus bersamanya, dalam satu transaksi.
     */
    public function restore(): bool
    {
        $deletedAt = PreciseTimestamp::format($this->getAttributes()[$this->getDeletedAtColumn()] ?? null);

        return $this->getConnection()->transaction(function () use ($deletedAt) {
            $restored = $this->restoreWithoutCascade();

            if ($restored && $deletedAt !== null) {
                $this->cascadeRestoreChildren($deletedAt);
            }

            return $restored;
        });
    }

    /**
     * Sama dengan SoftDeletes::runSoftDelete(), tetapi `deleted_at` ditulis dengan mikrodetik
     * (bawaan Laravel memformatnya dengan `Y-m-d H:i:s` sehingga pecahan detik hilang).
     */
    protected function runSoftDelete(): void
    {
        $query = $this->setKeysForSaveQuery($this->newModelQuery());

        $time = $this->freshTimestamp();

        $columns = [$this->getDeletedAtColumn() => PreciseTimestamp::format($time)];

        $this->{$this->getDeletedAtColumn()} = $time;

        if ($this->usesTimestamps() && ! is_null($this->getUpdatedAtColumn())) {
            $this->{$this->getUpdatedAtColumn()} = $time;

            $columns[$this->getUpdatedAtColumn()] = $this->fromDateTime($time);
        }

        $query->update($columns);

        $this->syncOriginalAttributes(array_keys($columns));

        $this->fireModelEvent('trashed', false);
    }

    /**
     * Saat cascade, pakai timestamp induk agar seluruh rantai punya `deleted_at` yang sama.
     *
     * @return mixed
     */
    public function freshTimestamp()
    {
        return $this->cascadeDeletedAt ?? parent::freshTimestamp();
    }

    /**
     * Soft delete sebagai bagian cascade induk, memakai `deleted_at` milik induk.
     *
     * @internal dipanggil oleh induk lewat CascadesSoftDeletes.
     */
    public function deleteAsCascadeOf(mixed $deletedAt): ?bool
    {
        $this->cascadeDeletedAt = $deletedAt;

        try {
            return $this->delete();
        } finally {
            $this->cascadeDeletedAt = null;
        }
    }

    protected function cascadeSoftDeleteChildren(): void
    {
        $deletedAt = $this->{$this->getDeletedAtColumn()};

        foreach ($this->cascadeSoftDeleteRelations() as $name) {
            $this->cascadeRelation($name)->lazyById()->each(function (Model $child) use ($deletedAt) {
                $this->ensureCascadable($child);

                /** @var Model&self $child */
                if ($child->deleteAsCascadeOf($deletedAt) === false) {
                    throw new LogicException('Soft delete berantai dibatalkan oleh '.$child::class.'.');
                }
            });
        }
    }

    protected function cascadeRestoreChildren(string $deletedAt): void
    {
        foreach ($this->cascadeSoftDeleteRelations() as $name) {
            $relation = $this->cascadeRelation($name);
            $related = $relation->getRelated();
            $this->ensureCascadable($related);

            /** @var Model&self $related */
            $relation->getQuery()
                ->withoutGlobalScope(SoftDeletingScope::class)
                ->where($related->getQualifiedDeletedAtColumn(), $deletedAt)
                ->lazyById()
                ->each(function (Model $child) {
                    /** @var Model&self $child */
                    $child->restore();
                });
        }
    }

    /**
     * @return HasOneOrMany<Model, $this, mixed>
     */
    protected function cascadeRelation(string $name): HasOneOrMany
    {
        // Juga mendukung relasi dinamis (resolveRelationUsing) yang didaftarkan modul hilir.
        $relation = $this->{$name}();

        if (! $relation instanceof HasOneOrMany) {
            throw new LogicException(static::class."::{$name}() harus relasi HasMany/HasOne/MorphMany/MorphOne untuk soft delete berantai.");
        }

        return $relation;
    }

    protected function ensureCascadable(Model $model): void
    {
        if (! in_array(CascadesSoftDeletes::class, class_uses_recursive($model), true)) {
            throw new LogicException($model::class.' harus memakai CascadesSoftDeletes (IsDomainModel) agar bisa ikut soft delete berantai.');
        }
    }
}
