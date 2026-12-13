<?php

namespace App\Http\Modules\Course\Models;

use App\Http\Modules\Course\Database\Factories\CourseSectionFactory;
use App\Models\Concerns\IsDomainModel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $course_id
 * @property string $judul
 * @property string|null $deskripsi
 * @property int $urutan
 * @property bool $tampil
 * @property Carbon|null $tampil_mulai
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Table('course_sections')]
#[Fillable(['judul', 'deskripsi', 'tampil', 'tampil_mulai'])]
#[UseFactory(CourseSectionFactory::class)]
class CourseSection extends Model
{
    /** @use HasFactory<CourseSectionFactory> */
    use HasFactory, IsDomainModel;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'urutan' => 'integer',
            'tampil' => 'boolean',
            'tampil_mulai' => 'datetime',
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
     * Section yang terlihat siswa: tampil dan sudah dibuka (tampil_mulai kosong atau sudah lewat).
     *
     * @param  Builder<self>  $query
     */
    protected function scopeVisibleToSiswa(Builder $query): void
    {
        $query->where('tampil', true)
            ->where(fn (Builder $q) => $q->whereNull('tampil_mulai')->orWhere('tampil_mulai', '<=', now()));
    }

    public function isVisibleToSiswa(): bool
    {
        return $this->tampil && ($this->tampil_mulai === null || $this->tampil_mulai->lte(now()));
    }
}
