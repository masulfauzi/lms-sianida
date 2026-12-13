<?php

namespace App\Http\Modules\Tugas\Services;

use App\Http\Modules\Tugas\Enums\SubmissionStatus;
use App\Http\Modules\Tugas\Models\Assignment;
use App\Http\Modules\Tugas\Models\Submission;
use App\Models\Attachment;
use App\Models\User;
use App\Services\AttachmentService;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Jawaban siswa dan penilaian; satu-satunya penulis `submissions`. Menjaga mesin status
 * (lihat Enums\SubmissionStatus) di server:
 *
 * - Siswa menyimpan draf (status tetap belum/dikembalikan) atau mengumpulkan (-> dikumpulkan).
 *   Baris draf dibuat saat siswa pertama kali menyimpan (teks atau berkas) tanpa mengumpulkan.
 * - Jendela siswa: tugas daring, sudah dibuka, dan belum melewati tenggat (atau batas_terlambat
 *   bila boleh terlambat; tanpa batas bila boleh terlambat tanpa batas_terlambat atau tanpa tenggat).
 *   Jawaban dikembalikan boleh diubah dan dikumpulkan ulang kapan pun sampai dinilai lagi.
 *   Jawaban dinilai tidak bisa diubah siswa.
 * - `pertama_dikumpulkan_pada` diisi sekali, saat jawaban pertama kali benar-benar dikumpulkan, dan
 *   tidak berubah oleh kumpul ulang maupun revisi; `dikumpulkan_pada` = waktu pengumpulan terakhir.
 * - `terlambat` dihitung server dari `pertama_dikumpulkan_pada` dibandingkan tenggat (tanpa tenggat =
 *   tidak pernah terlambat), sehingga revisi setelah dikembalikan tidak membuat jawaban terlambat dan
 *   jawaban yang pertama kali dikumpulkan terlambat tetap terlambat. Perubahan tenggat menghitung
 *   ulang dari kolom yang sama (AssignmentService). Jawaban yang belum pernah dikumpulkan (dinilai tanpa
 *   jawaban lalu dikembalikan) mendapat `pertama_dikumpulkan_pada` saat revisinya dikumpulkan.
 * - Guru/admin menilai siswa mana pun di course (membuat baris bila belum ada, termasuk tugas luring)
 *   dan mengembalikan jawaban dikumpulkan/dinilai untuk revisi (nilai dikosongkan, komentar wajib).
 * - Notifikasi (setelah commit, lewat antrean): mengumpulkan -> ringkasan "jawaban masuk" ke guru;
 *   menilai -> "nilai keluar"; mengembalikan -> "tugas dikembalikan" (AssignmentNotificationService).
 */
class SubmissionService
{
    public function __construct(
        protected AttachmentService $attachments,
        protected AssignmentNotificationService $notifier,
    ) {}

    public function find(Assignment $assignment, User $siswa): ?Submission
    {
        return Submission::query()
            ->where('assignment_id', $assignment->id)
            ->where('siswa_id', $siswa->id)
            ->first();
    }

    /**
     * Siswa boleh mengubah jawabannya saat ini (dipakai UI dan save()).
     */
    public function canEdit(Assignment $assignment, ?Submission $submission): bool
    {
        if (! $assignment->cara_kumpul->isOnline()) {
            return false;
        }

        return match ($submission?->status) {
            SubmissionStatus::Dinilai => false,
            SubmissionStatus::Dikembalikan => true,
            default => $assignment->acceptsSubmissionsAt(now()),
        };
    }

    /**
     * Simpan jawaban siswa (draf) atau kumpulkan ($submit). Berkas di $data['hapus_berkas'] (milik
     * jawaban ini) dilepas, $files ditambahkan (jumlah total paling banyak Assignment::maxFiles()).
     *
     * @param  array{jawaban_teks?: string|null, hapus_berkas?: list<string>}  $data
     * @param  list<UploadedFile>  $files
     */
    public function save(Assignment $assignment, User $siswa, array $data, array $files, bool $submit): Submission
    {
        $submission = $this->upsert($assignment, $siswa, function (Submission $submission) use ($assignment, $siswa, $data, $files, $submit) {
            $this->ensureEditable($assignment, $submission, $submit);

            $cara = $assignment->cara_kumpul;

            if ($cara->acceptsText() && array_key_exists('jawaban_teks', $data)) {
                $submission->jawaban_teks = $this->cleanText($data['jawaban_teks']);
            }

            // Semua pemeriksaan sebelum berkas apa pun disimpan ke disk.
            $remove = $submission->exists && ($data['hapus_berkas'] ?? []) !== []
                ? $submission->attachments()->whereKey($data['hapus_berkas'])->get()
                : collect();
            $remaining = ($submission->exists ? $submission->attachments()->count() : 0) - $remove->count();

            if ($files !== [] && ! $cara->acceptsFiles()) {
                throw ValidationException::withMessages(['berkas' => 'Tugas ini tidak menerima berkas.']);
            }

            if ($files !== [] && $remaining + count($files) > $assignment->maxFiles()) {
                throw ValidationException::withMessages(['berkas' => "Paling banyak {$assignment->maxFiles()} berkas untuk tugas ini."]);
            }

            if ($submit) {
                $this->ensureHasContent($assignment, $submission, $remaining + count($files));
            }

            // Baris baru disimpan dulu agar berkas bisa dilampirkan.
            $submission->save();
            $remove->each(fn (Attachment $a) => $this->attachments->delete($a));
            $this->attachments->storeMany($submission, $files, $siswa);

            if ($submit) {
                $now = now();
                $submission->pertama_dikumpulkan_pada ??= $now;
                $submission->terlambat = $assignment->isLateAt($submission->pertama_dikumpulkan_pada);
                $submission->status = SubmissionStatus::Dikumpulkan;
                $submission->dikumpulkan_pada = $now;
            }
        });

        if ($submit) {
            $this->notifier->submissionReceived($assignment, $siswa);
        }

        return $submission;
    }

    /**
     * Nilai (0..nilai_maks, divalidasi GradeRequest) dan umpan balik. Bisa untuk siswa tanpa jawaban,
     * tugas luring, maupun menilai ulang.
     */
    public function grade(Assignment $assignment, User $siswa, User $grader, float $nilai, ?string $umpanBalik): Submission
    {
        $submission = $this->upsert($assignment, $siswa, function (Submission $submission) use ($grader, $nilai, $umpanBalik) {
            $submission->status = SubmissionStatus::Dinilai;
            $submission->nilai = number_format($nilai, 2, '.', '');
            $submission->umpan_balik = $this->cleanText($umpanBalik);
            $submission->dinilai_oleh = $grader->id;
            $submission->dinilai_pada = now();
        });

        $this->notifier->graded($assignment, $siswa);

        return $submission;
    }

    /**
     * Kembalikan untuk revisi: hanya dari dikumpulkan atau dinilai, tugas daring, dengan komentar.
     * Nilai lama dikosongkan sampai dinilai lagi.
     */
    public function returnForRevision(Assignment $assignment, User $siswa, User $grader, string $komentar): Submission
    {
        $submission = $this->upsert($assignment, $siswa, function (Submission $submission) use ($assignment, $grader, $komentar) {
            if (! $assignment->cara_kumpul->isOnline()) {
                throw ValidationException::withMessages(['umpan_balik' => 'Tugas luring tidak bisa dikembalikan untuk revisi.']);
            }

            if (! in_array($submission->status, [SubmissionStatus::Dikumpulkan, SubmissionStatus::Dinilai], true) || ! $submission->exists) {
                throw ValidationException::withMessages(['umpan_balik' => 'Hanya jawaban yang sudah dikumpulkan atau dinilai yang bisa dikembalikan.']);
            }

            $submission->status = SubmissionStatus::Dikembalikan;
            $submission->nilai = null;
            $submission->umpan_balik = $this->cleanText($komentar);
            $submission->dinilai_oleh = $grader->id;
            $submission->dinilai_pada = now();
        });

        $this->notifier->returned($assignment, $siswa);

        return $submission;
    }

    protected function ensureEditable(Assignment $assignment, Submission $submission, bool $submit): void
    {
        if ($submission->status === SubmissionStatus::Dinilai) {
            throw ValidationException::withMessages(['jawaban' => 'Jawaban sudah dinilai dan tidak bisa diubah lagi.']);
        }

        if (! $this->canEdit($assignment, $submission->exists ? $submission : null)) {
            throw ValidationException::withMessages(['jawaban' => $assignment->isOpened()
                ? 'Batas waktu pengumpulan sudah lewat.'
                : 'Tugas belum dibuka.']);
        }

        if (! $submit && $submission->status === SubmissionStatus::Dikumpulkan) {
            throw ValidationException::withMessages(['jawaban' => 'Jawaban sudah dikumpulkan. Perubahan disimpan dengan mengumpulkan ulang.']);
        }
    }

    protected function ensureHasContent(Assignment $assignment, Submission $submission, int $fileCount): void
    {
        $cara = $assignment->cara_kumpul;
        $hasText = $cara->acceptsText() && $submission->jawaban_teks !== null;
        $hasFiles = $cara->acceptsFiles() && $fileCount > 0;

        if (! $hasText && ! $hasFiles) {
            throw ValidationException::withMessages(['jawaban' => match (true) {
                ! $cara->acceptsText() => 'Unggah minimal satu berkas sebelum mengumpulkan.',
                ! $cara->acceptsFiles() => 'Isi jawaban sebelum mengumpulkan.',
                default => 'Isi jawaban atau unggah berkas sebelum mengumpulkan.',
            }]);
        }
    }

    protected function cleanText(?string $text): ?string
    {
        $text = trim((string) $text);

        return $text !== '' ? $text : null;
    }

    /**
     * Ambil (dan kunci) baris aktif siswa untuk tugas ini, atau pulihkan baris terhapus, atau buat baru
     * (status belum), lalu terapkan $apply dan simpan. Dua permintaan bersamaan ditangani lewat index
     * unik-aktif (diulang).
     *
     * @param  Closure(Submission): void  $apply
     */
    protected function upsert(Assignment $assignment, User $siswa, Closure $apply): Submission
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(function () use ($assignment, $siswa, $apply) {
                    $submission = Submission::withTrashed()
                        ->where('assignment_id', $assignment->id)
                        ->where('siswa_id', $siswa->id)
                        ->orderByRaw('deleted_at is null desc')
                        ->latest('deleted_at')
                        ->lockForUpdate()
                        ->first();

                    if ($submission === null) {
                        $submission = new Submission;
                        $submission->forceFill([
                            'assignment_id' => $assignment->id,
                            'siswa_id' => $siswa->id,
                            'status' => SubmissionStatus::Belum,
                        ]);
                    } elseif ($submission->trashed()) {
                        $submission->restore();
                    }

                    $apply($submission);
                    $submission->save();

                    return $submission;
                });
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= 3) {
                    throw $e;
                }
            }
        }
    }
}
