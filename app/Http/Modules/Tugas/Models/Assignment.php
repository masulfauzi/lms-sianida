<?php

namespace App\Http\Modules\Tugas\Models;

use App\Http\Modules\Course\Models\CourseSection;
use App\Http\Modules\Tugas\Database\Factories\AssignmentFactory;
use App\Http\Modules\Tugas\Enums\CaraKumpul;
use App\Models\Concerns\HasAttachments;
use App\Models\Concerns\IsDomainModel;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Tugas di dalam section course. Alias morph lampiran (berkas instruksi guru): "tugas".
 *
 * @property string $id
 * @property string $section_id
 * @property string $judul
 * @property string|null $instruksi
 * @property CaraKumpul $cara_kumpul
 * @property CarbonImmutable|null $dibuka_pada
 * @property CarbonImmutable|null $tenggat
 * @property bool $boleh_terlambat
 * @property CarbonImmutable|null $batas_terlambat
 * @property int $nilai_maks
 * @property list<string>|null $jenis_file
 * @property int|null $maks_file
 * @property int $urutan
 * @property bool $terbit
 * @property CarbonImmutable|null $diumumkan_pada sudah diumumkan ke siswa (notifikasi tugas baru)
 * @property string $dibuat_oleh
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read CourseSection|null $section
 */
#[Table('assignments')]
#[Fillable([
    'judul', 'instruksi', 'cara_kumpul', 'dibuka_pada', 'tenggat', 'boleh_terlambat', 'batas_terlambat',
    'nilai_maks', 'jenis_file', 'maks_file', 'terbit',
])]
#[UseFactory(AssignmentFactory::class)]
class Assignment extends Model
{
    public const string MORPH_ALIAS = 'tugas';

    /** @use HasFactory<AssignmentFactory> */
    use HasAttachments, HasFactory, IsDomainModel;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cara_kumpul' => CaraKumpul::class,
            'dibuka_pada' => 'datetime',
            'tenggat' => 'datetime',
            'boleh_terlambat' => 'boolean',
            'batas_terlambat' => 'datetime',
            'nilai_maks' => 'integer',
            'jenis_file' => 'array',
            'maks_file' => 'integer',
            'urutan' => 'integer',
            'terbit' => 'boolean',
            'diumumkan_pada' => 'datetime',
        ];
    }

    /**
     * Lampiran instruksi dan jawaban siswa (beserta lampirannya) ikut soft delete dan pulih bersama tugas.
     *
     * @return list<string>
     */
    public function cascadeSoftDeletes(): array
    {
        return ['attachments', 'submissions'];
    }

    /**
     * @return BelongsTo<CourseSection, $this>
     */
    public function section(): BelongsTo
    {
        return $this->belongsTo(CourseSection::class, 'section_id');
    }

    /**
     * @return HasMany<Submission, $this>
     */
    public function submissions(): HasMany
    {
        return $this->hasMany(Submission::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh');
    }

    /**
     * Sudah dibuka untuk siswa (dibuka_pada kosong atau sudah lewat).
     */
    public function isOpened(?CarbonInterface $at = null): bool
    {
        return $this->dibuka_pada === null || $this->dibuka_pada->lte($at ?? now());
    }

    /**
     * Batas akhir pengumpulan (dan perubahan jawaban) oleh siswa: tenggat, atau batas_terlambat bila
     * boleh terlambat. Null = tanpa batas (tanpa tenggat, atau boleh terlambat tanpa batas).
     */
    public function closesAt(): ?CarbonImmutable
    {
        if ($this->tenggat === null) {
            return null;
        }

        return $this->boleh_terlambat ? $this->batas_terlambat : $this->tenggat;
    }

    /**
     * Jendela pengumpulan terbuka: tugas daring, sudah dibuka, dan belum melewati batas akhir.
     */
    public function acceptsSubmissionsAt(CarbonInterface $at): bool
    {
        $closesAt = $this->closesAt();

        return $this->cara_kumpul->isOnline()
            && $this->isOpened($at)
            && ($closesAt === null || $at->lte($closesAt));
    }

    /**
     * Pengumpulan pada $at melewati tenggat (dihitung server).
     */
    public function isLateAt(CarbonInterface $at): bool
    {
        return $this->tenggat !== null && $at->gt($this->tenggat);
    }

    /**
     * Jumlah berkas maksimum per jawaban siswa.
     */
    public function maxFiles(): int
    {
        return $this->maks_file ?? max(1, (int) config('lampiran.maks_per_unggah', 10));
    }

    /**
     * Ekstensi berkas jawaban yang diterima: jenis_file tugas (bila diisi) yang juga diizinkan global.
     *
     * @return list<string>
     */
    public function allowedExtensions(): array
    {
        /** @var list<string> $global */
        $global = config('lampiran.ekstensi', []);

        if (! $this->jenis_file) {
            return $global;
        }

        return array_values(array_intersect($this->jenis_file, $global));
    }
}
