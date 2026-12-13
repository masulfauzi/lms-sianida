<?php

namespace App\Http\Modules\Tugas\Models;

use App\Http\Modules\Tugas\Database\Factories\SubmissionFactory;
use App\Http\Modules\Tugas\Enums\SubmissionStatus;
use App\Models\Concerns\HasAttachments;
use App\Models\Concerns\IsDomainModel;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Jawaban satu siswa untuk satu tugas (satu baris aktif per pasangan). Alias morph lampiran: "jawaban".
 * Ditulis hanya lewat Services\SubmissionService (status dijaga di sana, bukan lewat mass assignment).
 *
 * @property string $id
 * @property string $assignment_id
 * @property string $siswa_id
 * @property SubmissionStatus $status
 * @property string|null $jawaban_teks
 * @property CarbonImmutable|null $dikumpulkan_pada pengumpulan terakhir
 * @property CarbonImmutable|null $pertama_dikumpulkan_pada pengumpulan pertama (dasar `terlambat`)
 * @property bool $terlambat
 * @property string|null $nilai
 * @property string|null $umpan_balik
 * @property string|null $dinilai_oleh
 * @property CarbonImmutable|null $dinilai_pada
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Assignment|null $assignment
 * @property-read User|null $siswa
 */
#[Table('submissions')]
#[UseFactory(SubmissionFactory::class)]
class Submission extends Model
{
    public const string MORPH_ALIAS = 'jawaban';

    /** @use HasFactory<SubmissionFactory> */
    use HasAttachments, HasFactory, IsDomainModel;

    protected $attributes = [
        'status' => 'belum',
        'terlambat' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SubmissionStatus::class,
            'dikumpulkan_pada' => 'datetime',
            'pertama_dikumpulkan_pada' => 'datetime',
            'terlambat' => 'boolean',
            'nilai' => 'decimal:2',
            'dinilai_pada' => 'datetime',
        ];
    }

    /**
     * Berkas jawaban ikut soft delete dan pulih bersama jawaban.
     *
     * @return list<string>
     */
    public function cascadeSoftDeletes(): array
    {
        return ['attachments'];
    }

    /**
     * @return BelongsTo<Assignment, $this>
     */
    public function assignment(): BelongsTo
    {
        return $this->belongsTo(Assignment::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function siswa(): BelongsTo
    {
        return $this->belongsTo(User::class, 'siswa_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function grader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dinilai_oleh');
    }

    /**
     * Status untuk tracking: belum / dikumpulkan / terlambat / dinilai / dikembalikan.
     */
    public static function trackingStatus(?self $submission): string
    {
        return match ($submission?->status) {
            null, SubmissionStatus::Belum => 'belum',
            SubmissionStatus::Dikumpulkan => $submission->terlambat ? 'terlambat' : 'dikumpulkan',
            SubmissionStatus::Dikembalikan => 'dikembalikan',
            SubmissionStatus::Dinilai => 'dinilai',
        };
    }
}
