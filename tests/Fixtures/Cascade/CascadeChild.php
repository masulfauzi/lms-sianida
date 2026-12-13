<?php

namespace Tests\Fixtures\Cascade;

use App\Models\Concerns\IsDomainModel;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Table('cascade_children')]
class CascadeChild extends Model
{
    use IsDomainModel;

    /** Set true di test untuk mensimulasikan penghapusan yang dibatalkan event. */
    public static bool $refuseDelete = false;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::deleting(fn () => static::$refuseDelete ? false : null);
    }

    public function cascadeSoftDeletes(): array
    {
        return ['grandchildren'];
    }

    /**
     * @return HasMany<CascadeGrandchild, $this>
     */
    public function grandchildren(): HasMany
    {
        return $this->hasMany(CascadeGrandchild::class, 'child_id');
    }
}
