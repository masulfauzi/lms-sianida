<?php

namespace App\Http\Modules\Materi\Models;

use App\Http\Modules\Course\Models\CourseSection;
use App\Http\Modules\Materi\Database\Factories\MaterialFactory;
use App\Http\Modules\Materi\Enums\MaterialType;
use App\Models\Concerns\HasAttachments;
use App\Models\Concerns\IsDomainModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Materi di dalam section course. Alias morph lampiran: "materi".
 *
 * @property string $id
 * @property string $section_id
 * @property string $judul
 * @property MaterialType $jenis
 * @property string|null $isi
 * @property string|null $url
 * @property int $urutan
 * @property bool $terbit
 * @property Carbon|null $diumumkan_pada sudah diumumkan ke siswa (notifikasi materi baru)
 * @property string $dibuat_oleh
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read CourseSection|null $section
 */
#[Table('materials')]
#[Fillable(['judul', 'isi', 'url', 'terbit'])]
#[UseFactory(MaterialFactory::class)]
class Material extends Model
{
    public const string MORPH_ALIAS = 'materi';

    /** @use HasFactory<MaterialFactory> */
    use HasAttachments, HasFactory, IsDomainModel;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'jenis' => MaterialType::class,
            'urutan' => 'integer',
            'terbit' => 'boolean',
            'diumumkan_pada' => 'datetime',
        ];
    }

    /**
     * Lampiran dan catatan dibuka/selesai ikut soft delete dan pulih bersama materi.
     *
     * @return list<string>
     */
    public function cascadeSoftDeletes(): array
    {
        return ['attachments', 'views'];
    }

    /**
     * @return BelongsTo<CourseSection, $this>
     */
    public function section(): BelongsTo
    {
        return $this->belongsTo(CourseSection::class, 'section_id');
    }

    /**
     * @return HasMany<MaterialView, $this>
     */
    public function views(): HasMany
    {
        return $this->hasMany(MaterialView::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh');
    }
}
