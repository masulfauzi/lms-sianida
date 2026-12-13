<?php

namespace Tests\Fixtures\Cascade;

use App\Models\Concerns\IsDomainModel;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

#[Table('cascade_grandchildren')]
class CascadeGrandchild extends Model
{
    use IsDomainModel;

    protected $guarded = [];
}
