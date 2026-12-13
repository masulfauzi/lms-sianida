<?php

namespace Tests\Fixtures\Cascade;

use App\Models\Concerns\IsDomainModel;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Table('cascade_parents')]
class CascadeParent extends Model
{
    use IsDomainModel;

    protected $guarded = [];

    public function cascadeSoftDeletes(): array
    {
        return ['children', 'note'];
    }

    /**
     * @return HasMany<CascadeChild, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(CascadeChild::class, 'parent_id');
    }

    /**
     * @return HasOne<CascadeNote, $this>
     */
    public function note(): HasOne
    {
        return $this->hasOne(CascadeNote::class, 'parent_id');
    }
}
