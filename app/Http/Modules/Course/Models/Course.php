<?php

namespace App\Http\Modules\Course\Models;

use App\Http\Modules\Course\Database\Factories\CourseFactory;
use App\Http\Modules\Course\Enums\CourseStatus;
use App\Http\Modules\Course\Enums\MemberRole;
use App\Http\Modules\Course\Services\JoinCode;
use App\Http\Modules\Periode\Models\TahunAjaran;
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
 * Course pada satu tahun ajaran. Modul lain memakai Services\CourseService, bukan model ini langsung.
 *
 * @property string $id
 * @property string $tahun_ajaran_id
 * @property string $nama
 * @property string|null $kode
 * @property string|null $deskripsi
 * @property string|null $cover
 * @property string $dibuat_oleh
 * @property CourseStatus $status
 * @property string $kode_gabung
 * @property bool $gabung_aktif
 * @property string|null $disalin_dari course asal bila course ini hasil "Salin course"
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read int|null $siswa_count
 */
#[Table('courses')]
#[Fillable(['nama', 'kode', 'deskripsi', 'status', 'gabung_aktif'])]
#[UseFactory(CourseFactory::class)]
class Course extends Model
{
    /** @use HasFactory<CourseFactory> */
    use HasFactory, IsDomainModel;

    /**
     * Peran pengguna di course ini, di-cache per instance (policy dipanggil berkali-kali per request).
     *
     * @var array<string, MemberRole|null>
     */
    protected array $memberRoleCache = [];

    protected static function booted(): void
    {
        // Kode gabung unik di antara course aktif: bila saat dipulihkan kodenya sudah dipakai
        // course aktif lain, buat kode baru agar index unik tidak menolak pemulihan.
        static::restoring(function (Course $course) {
            if (JoinCode::isTaken($course->kode_gabung, $course->id)) {
                $course->kode_gabung = JoinCode::generate();
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => CourseStatus::class,
            'gabung_aktif' => 'boolean',
        ];
    }

    /**
     * Anggota dan section ikut di-soft-delete dan dipulihkan bersama course.
     *
     * @return list<string>
     */
    public function cascadeSoftDeletes(): array
    {
        return ['members', 'sections'];
    }

    /**
     * @return HasMany<CourseMember, $this>
     */
    public function members(): HasMany
    {
        return $this->hasMany(CourseMember::class);
    }

    /**
     * @return HasMany<CourseMember, $this>
     */
    public function guruMembers(): HasMany
    {
        return $this->members()->where('peran', MemberRole::Guru->value);
    }

    /**
     * Tanpa urutan bawaan (dipakai cascade yang memaginasi per id); urutan tampil ada di
     * CourseSectionService.
     *
     * @return HasMany<CourseSection, $this>
     */
    public function sections(): HasMany
    {
        return $this->hasMany(CourseSection::class);
    }

    /**
     * Course asal salinan, termasuk yang sudah dihapus.
     *
     * @return BelongsTo<Course, $this>
     */
    public function copiedFrom(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'disalin_dari')->withTrashed();
    }

    /**
     * Tahun ajaran course ini, termasuk yang sudah dihapus.
     *
     * @return BelongsTo<TahunAjaran, $this>
     */
    public function tahunAjaran(): BelongsTo
    {
        return $this->belongsTo(TahunAjaran::class, 'tahun_ajaran_id')->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh');
    }

    /**
     * Peran aktif pengguna di course ini (null bila bukan anggota aktif).
     */
    public function memberRoleOf(User $user): ?MemberRole
    {
        if (! array_key_exists($user->id, $this->memberRoleCache)) {
            $this->memberRoleCache[$user->id] = $this->members()->where('user_id', $user->id)->first(['peran'])?->peran;
        }

        return $this->memberRoleCache[$user->id];
    }

    public function forgetMemberRoles(): void
    {
        $this->memberRoleCache = [];
    }

    public function isPublished(): bool
    {
        return $this->status === CourseStatus::Terbit;
    }
}
