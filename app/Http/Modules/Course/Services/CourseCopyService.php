<?php

namespace App\Http\Modules\Course\Services;

use App\Enums\Role;
use App\Http\Modules\Course\Contracts\CourseCopySource;
use App\Http\Modules\Course\Enums\CaraMasuk;
use App\Http\Modules\Course\Enums\CourseStatus;
use App\Http\Modules\Course\Enums\MemberRole;
use App\Http\Modules\Course\Exceptions\CourseCopyException;
use App\Http\Modules\Course\Jobs\CopyCourse;
use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Models\CourseMember;
use App\Http\Modules\Course\Models\CourseSection;
use App\Http\Modules\Course\Support\CopiedFiles;
use App\Http\Modules\Course\Support\CourseCopy;
use App\Http\Modules\Periode\Models\TahunAjaran;
use App\Http\Modules\Periode\Services\TahunAjaranService;
use App\Models\User;
use App\Services\AttachmentService;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * "Salin course" ke tahun ajaran lain (docs/RENCANA-FITUR-2.md Tahap D).
 *
 * - Course menyalin dirinya (status draft, kode gabung baru, gabung_aktif dan cover ikut), guru pengampu baru,
 *   dan section; modul hilir menyalin isinya lewat sumber yang didaftarkan
 *   (`CourseCopyService::register('Materi', MaterialCourseCopy::class)`), sehingga Course tidak mengimpor
 *   kelas Materi/Tugas.
 * - Semua tanggal digeser sebesar selisih hari `mulai` tahun ajaran tujuan dan asal (hari kalender utuh di
 *   WIB, jam dinding tetap).
 * - Diproses di antrean (Jobs\CopyCourse). Penulisan database di satu transaksi; berkas yang sempat disalin
 *   dicatat (CopiedFiles) dan dihapus bila transaksi gagal: tidak ada course setengah jadi atau berkas yatim.
 * - Penanda "sedang diproses" per (course asal, pengguna) di cache mencegah kiriman ganda.
 */
class CourseCopyService
{
    /** Penanda kedaluwarsa sendiri bila job hilang (mis. antrean dikosongkan). */
    public const int PENDING_TTL = 3600;

    /** Disk cover course (kolom `courses.cover` berisi path di disk ini). */
    public const string COVER_DISK = 'public';

    /**
     * @var array<string, class-string<CourseCopySource>>
     */
    protected static array $sources = [];

    public function __construct(
        protected TahunAjaranService $tahunAjaran,
        protected AttachmentService $attachments,
    ) {}

    /**
     * Idempoten (aman dipanggil setiap boot aplikasi). Dipanggil dari service provider modul hilir.
     *
     * @param  class-string<CourseCopySource>  $source
     */
    public static function register(string $modul, string $source): void
    {
        static::$sources[$modul] = $source;
    }

    public static function unregister(string $modul): void
    {
        unset(static::$sources[$modul]);
    }

    /**
     * Selisih hari kalender `mulai` tujuan - asal (negatif bila tujuan lebih awal).
     */
    public function dayOffset(TahunAjaran $from, TahunAjaran $to): int
    {
        $a = CarbonImmutable::parse($from->mulai->toDateString(), 'UTC');
        $b = CarbonImmutable::parse($to->mulai->toDateString(), 'UTC');

        return (int) round($a->diffInDays($b, false));
    }

    /**
     * Tahun ajaran (bisa sudah dihapus) tempat course berada.
     */
    public function periodeOf(Course $course): ?TahunAjaran
    {
        return TahunAjaran::withTrashed()->find($course->tahun_ajaran_id);
    }

    /**
     * Pilihan tahun ajaran tujuan (semua yang belum dihapus) beserta pergeseran tanggalnya.
     *
     * @return list<array{id: string, nama: string, is_current: bool, geser_hari: int}>
     */
    public function targetOptions(Course $course): array
    {
        $periode = $this->periodeOf($course);

        return array_values(TahunAjaran::query()
            ->orderByDesc('mulai')
            ->orderByDesc('nama')
            ->get(['id', 'nama', 'mulai'])
            ->map(fn (TahunAjaran $t) => [
                'id' => $t->id,
                'nama' => $t->nama,
                'is_current' => $t->id === $course->tahun_ajaran_id,
                'geser_hari' => $periode ? $this->dayOffset($periode, $t) : 0,
            ])
            ->all());
    }

    public function isPending(Course $course, User $user): bool
    {
        return Cache::has($this->pendingKey($course->id, $user->id));
    }

    /**
     * Antrekan salinan. False bila salinan course ini oleh pengguna yang sama masih diproses (kiriman ganda).
     *
     * @param  array{tahun_ajaran_id: string, nama: string, kode?: string|null, guru_ids: list<string>}  $data
     */
    public function queue(Course $source, User $actor, array $data): bool
    {
        $key = $this->pendingKey($source->id, $actor->id);

        if (! Cache::add($key, now()->toIso8601String(), self::PENDING_TTL)) {
            return false;
        }

        try {
            CopyCourse::dispatch($source->id, $actor->id, $data);
        } catch (Throwable $e) {
            Cache::forget($key);

            throw $e;
        }

        return true;
    }

    public function release(string $sourceId, string $userId): void
    {
        Cache::forget($this->pendingKey($sourceId, $userId));
    }

    /**
     * Jalankan salinan (dari job antrean). Exception = tidak ada yang tersimpan dan berkas salinan sudah dihapus.
     *
     * @param  array{tahun_ajaran_id: string, nama: string, kode?: string|null, guru_ids: list<string>}  $data
     *
     * @throws CourseCopyException alasan yang boleh ditampilkan ke pengguna
     */
    public function copy(string $sourceId, User $actor, array $data): Course
    {
        $source = Course::withTrashed()->find($sourceId);

        if ($source === null || $source->trashed()) {
            throw new CourseCopyException('Course asal sudah dihapus sebelum salinan diproses.');
        }

        $from = $this->periodeOf($source);
        $to = $this->tahunAjaran->find($data['tahun_ajaran_id']);

        if ($from === null || $to === null) {
            throw new CourseCopyException('Tahun ajaran tujuan sudah dihapus.');
        }

        $guruIds = $this->activeGuruIds($data['guru_ids']);

        if ($guruIds === []) {
            throw new CourseCopyException('Guru pengampu yang dipilih sudah tidak aktif.');
        }

        $days = $this->dayOffset($from, $to);

        for ($attempt = 1; ; $attempt++) {
            $files = new CopiedFiles;

            try {
                return DB::transaction(fn () => $this->copyInTransaction($source, $to, $actor, $data, $guruIds, $days, $files));
            } catch (Throwable $e) {
                $files->discard();

                // Kode gabung bisa bertabrakan dengan course yang dibuat bersamaan: ulangi dengan kode baru.
                if (! $e instanceof UniqueConstraintViolationException || $attempt >= 3) {
                    throw $e;
                }
            }
        }
    }

    /**
     * @param  array{tahun_ajaran_id: string, nama: string, kode?: string|null, guru_ids: list<string>}  $data
     * @param  list<string>  $guruIds
     */
    protected function copyInTransaction(Course $source, TahunAjaran $to, User $actor, array $data, array $guruIds, int $days, CopiedFiles $files): Course
    {
        $course = new Course;
        $course->forceFill([
            'tahun_ajaran_id' => $to->id,
            'nama' => $data['nama'],
            'kode' => ($data['kode'] ?? null) ?: null,
            'deskripsi' => $source->deskripsi,
            'cover' => $this->copyCover($source, $files),
            'dibuat_oleh' => $actor->id,
            'status' => CourseStatus::Draft,
            'kode_gabung' => JoinCode::generate(),
            'gabung_aktif' => $source->gabung_aktif,
            'disalin_dari' => $source->id,
        ])->save();

        foreach ($guruIds as $guruId) {
            $member = new CourseMember;
            $member->forceFill([
                'course_id' => $course->id,
                'user_id' => $guruId,
                'peran' => MemberRole::Guru,
                'cara_masuk' => CaraMasuk::Ditambahkan,
                'ditambahkan_oleh' => $actor->id,
                'bergabung_pada' => now(),
            ])->save();
        }

        $sectionMap = [];

        foreach ($source->sections()->orderBy('urutan')->orderBy('id')->get() as $section) {
            /** @var CourseSection $section */
            $new = $section->replicate();
            $new->forceFill([
                'course_id' => $course->id,
                'tampil_mulai' => $section->tampil_mulai ? CourseCopy::shiftBy($section->tampil_mulai, $days) : null,
            ])->save();

            $sectionMap[$section->id] = $new->id;
        }

        $copy = new CourseCopy($source, $course, $actor, $days, $sectionMap, $files, $this->attachments);

        ksort(static::$sources);

        foreach (static::$sources as $class) {
            app($class)->copy($copy);
        }

        return $course;
    }

    /**
     * Salin berkas cover (bila ada di disk) ke path acak baru; cover yang berkasnya hilang tidak ikut.
     */
    protected function copyCover(Course $source, CopiedFiles $files): ?string
    {
        if ($source->cover === null || $source->cover === '') {
            return null;
        }

        $disk = Storage::disk(self::COVER_DISK);

        if (! $disk->exists($source->cover)) {
            return null;
        }

        $extension = pathinfo($source->cover, PATHINFO_EXTENSION);
        $path = trim(dirname($source->cover) === '.' ? '' : dirname($source->cover), '/');
        $path = ($path !== '' ? $path.'/' : '').Str::random(40).($extension !== '' ? '.'.$extension : '');

        $disk->copy($source->cover, $path);
        $files->track(self::COVER_DISK, $path);

        return $path;
    }

    /**
     * Guru pilihan yang masih akun guru aktif, urutan masukan dipertahankan.
     *
     * @param  list<string>  $ids
     * @return list<string>
     */
    protected function activeGuruIds(array $ids): array
    {
        $ids = array_values(array_unique($ids));
        $active = User::query()->active()->role(Role::Guru->value)->whereIn('id', $ids)->pluck('id')->all();

        return array_values(array_filter($ids, fn (string $id) => in_array($id, $active, true)));
    }

    protected function pendingKey(string $courseId, string $userId): string
    {
        return "course-salin:{$courseId}:{$userId}";
    }
}
