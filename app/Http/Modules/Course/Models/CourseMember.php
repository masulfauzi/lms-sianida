<?php

namespace App\Http\Modules\Course\Models;

use App\Http\Modules\Course\Database\Factories\CourseMemberFactory;
use App\Http\Modules\Course\Enums\CaraMasuk;
use App\Http\Modules\Course\Enums\MemberRole;
use App\Models\Concerns\IsDomainModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Tidak ada atribut fillable: semua kolom diisi CourseMemberService lewat forceFill.
 *
 * @property string $id
 * @property string $course_id
 * @property string $user_id
 * @property MemberRole $peran
 * @property CaraMasuk $cara_masuk
 * @property string|null $ditambahkan_oleh
 * @property Carbon $bergabung_pada
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Table('course_members')]
#[UseFactory(CourseMemberFactory::class)]
class CourseMember extends Model
{
    /** @use HasFactory<CourseMemberFactory> */
    use HasFactory, IsDomainModel;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'peran' => MemberRole::class,
            'cara_masuk' => CaraMasuk::class,
            'bergabung_pada' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Course, $this>
     */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ditambahkan_oleh');
    }
}
