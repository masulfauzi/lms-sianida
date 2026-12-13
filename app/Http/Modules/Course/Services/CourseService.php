<?php

namespace App\Http\Modules\Course\Services;

use App\Http\Modules\Course\Enums\CaraMasuk;
use App\Http\Modules\Course\Enums\CourseStatus;
use App\Http\Modules\Course\Enums\MemberRole;
use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Models\CourseMember;
use App\Http\Modules\Course\Models\CourseSection;
use App\Http\Modules\Periode\Services\PeriodeAktif;
use App\Http\Modules\Periode\Services\TahunAjaranService;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Logika bisnis course dan aturan "tampil" (docs/RENCANA-LMS.md, bagian Course).
 * API publik untuk modul lain (Materi, Tugas): isVisibleTo(), canManage(), isSiswaMember(), siswaOf(),
 * dan untuk proses tanpa sesi (antrean, scheduler): isOpenToSiswa(), openSectionsQuery(), activeSiswaQuery().
 *
 * Tampil, selalu dibatasi periode aktif sesi (PeriodeAktif):
 * - admin (permission course.semua): semua course pada periode aktif sesinya;
 * - guru: course yang ia ajar (anggota guru aktif) pada periode aktif sesinya, termasuk draft;
 * - siswa: anggota siswa aktif, course terbit, dan periode aktifnya default (siswa selalu default).
 */
class CourseService
{
    public function __construct(
        protected PeriodeAktif $periode,
        protected TahunAjaranService $tahunAjaran,
    ) {}

    /**
     * Query course yang boleh dilihat pengguna pada periode aktif sesinya.
     *
     * @return Builder<Course>
     */
    public function visibleQuery(User $user): Builder
    {
        $query = Course::query();
        $periodeId = $this->periode->id();

        if ($periodeId === null) {
            return $query->whereRaw('1 = 0');
        }

        $query->where('tahun_ajaran_id', $periodeId);

        if ($user->can('course.semua')) {
            return $query;
        }

        $isDefault = $this->periode->isDefault();

        return $query->where(function (Builder $q) use ($user, $isDefault) {
            $q->whereHas('members', fn (Builder $m) => $m
                ->where('user_id', $user->id)
                ->where('peran', MemberRole::Guru->value));

            if ($isDefault) {
                $q->orWhere(fn (Builder $q) => $q
                    ->where('status', CourseStatus::Terbit->value)
                    ->whereHas('members', fn (Builder $m) => $m
                        ->where('user_id', $user->id)
                        ->where('peran', MemberRole::Siswa->value)));
            }
        });
    }

    /**
     * Course terlihat yang dikelola pengguna: admin (course.semua) semua course di periode aktif
     * sesinya, selain itu course tempat ia anggota guru. Untuk modul hilir (mis. dashboard tugas).
     *
     * @return Builder<Course>
     */
    public function managedQuery(User $user): Builder
    {
        $query = $this->visibleQuery($user);

        if ($user->can('course.semua')) {
            return $query;
        }

        return $query->whereHas('members', fn (Builder $m) => $m
            ->where('user_id', $user->id)
            ->where('peran', MemberRole::Guru->value));
    }

    /**
     * Course terlihat tempat pengguna menjadi anggota siswa (bukan semua course admin).
     *
     * @return Builder<Course>
     */
    public function siswaCoursesQuery(User $user): Builder
    {
        return $this->visibleQuery($user)->whereHas('members', fn (Builder $m) => $m
            ->where('user_id', $user->id)
            ->where('peran', MemberRole::Siswa->value));
    }

    /**
     * Padanan visibleQuery() untuk satu course (dipakai policy; akses lewat URL langsung).
     */
    public function isVisibleTo(User $user, Course $course): bool
    {
        if ($course->trashed() || $course->tahun_ajaran_id !== $this->periode->id()) {
            return false;
        }

        if ($user->can('course.semua')) {
            return true;
        }

        return match ($course->memberRoleOf($user)) {
            MemberRole::Guru => true,
            MemberRole::Siswa => $this->periode->isDefault() && $course->isPublished(),
            null => false,
        };
    }

    /**
     * Course terlihat oleh siswa anggotanya, tanpa melihat sesi (untuk antrean/scheduler, mis. notifikasi):
     * belum dihapus, terbit, dan di tahun ajaran default saat ini. Padanan isVisibleTo() untuk siswa.
     */
    public function isOpenToSiswa(Course $course): bool
    {
        return ! $course->trashed()
            && $course->isPublished()
            && $course->tahun_ajaran_id === $this->tahunAjaran->default()?->id;
    }

    /**
     * Section yang saat ini terlihat oleh siswa anggota: section tampil dan sudah dibuka, di course
     * terbit (belum dihapus) pada tahun ajaran default. Tanpa sesi (antrean/scheduler).
     *
     * @return Builder<CourseSection>
     */
    public function openSectionsQuery(): Builder
    {
        $defaultId = $this->tahunAjaran->default()?->id;

        return CourseSection::query()
            ->visibleToSiswa()
            ->whereHas('course', fn (Builder $q) => $q
                ->where('status', CourseStatus::Terbit->value)
                ->where('tahun_ajaran_id', $defaultId ?? ''));
    }

    /**
     * Siswa anggota aktif yang akunnya belum dihapus dan tidak dinonaktifkan (penerima notifikasi).
     *
     * @return Builder<User>
     */
    public function activeSiswaQuery(Course $course): Builder
    {
        return User::query()
            ->active()
            ->whereIn('id', $course->members()->where('peran', MemberRole::Siswa->value)->select('user_id'));
    }

    /**
     * Guru anggota aktif yang akunnya belum dihapus dan tidak dinonaktifkan (penerima notifikasi).
     *
     * @return Builder<User>
     */
    public function activeGuruQuery(Course $course): Builder
    {
        return User::query()
            ->active()
            ->whereIn('id', $course->members()->where('peran', MemberRole::Guru->value)->select('user_id'));
    }

    /**
     * Anggota siswa aktif di course (untuk modul hilir, mis. catatan baca materi dan pengumpulan tugas).
     */
    public function isSiswaMember(User $user, Course $course): bool
    {
        return $course->memberRoleOf($user) === MemberRole::Siswa;
    }

    /**
     * Boleh mengelola (dengan permission $permission): admin semua course yang terlihat,
     * guru hanya course yang ia ajar. Periode lama tidak dibatasi (spec: guru boleh mengubah apa pun).
     */
    public function canManage(User $user, Course $course, string $permission): bool
    {
        if (! $user->can($permission) || ! $this->isVisibleTo($user, $course)) {
            return false;
        }

        return $user->can('course.semua') || $course->memberRoleOf($user) === MemberRole::Guru;
    }

    /**
     * Daftar course (kartu) untuk halaman index, tanpa N+1.
     *
     * @return LengthAwarePaginator<int, Course>
     */
    public function paginateFor(User $user, string $search = '', bool $trashed = false, int $perPage = 24): LengthAwarePaginator
    {
        $query = $trashed
            ? Course::onlyTrashed()->where('tahun_ajaran_id', $this->periode->id() ?? '')
            : $this->visibleQuery($user);

        return $this->withCardData($query, $user)
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('nama', 'like', "%{$search}%")
                ->orWhere('kode', 'like', "%{$search}%")))
            ->orderBy('nama')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Course terlihat untuk slot dashboard "Course saya".
     *
     * @return Collection<int, Course>
     */
    public function latestFor(User $user, int $limit = 6): Collection
    {
        return $this->withCardData($this->visibleQuery($user), $user)
            ->latest('updated_at')
            ->limit($limit)
            ->get();
    }

    /**
     * @param  Builder<Course>  $query
     * @return Builder<Course>
     */
    protected function withCardData(Builder $query, User $user): Builder
    {
        return $query
            ->with([
                'guruMembers' => fn ($q) => $q->whereHas('user')->with('user:id,name'),
                'members' => fn ($q) => $q->where('user_id', $user->id),
            ])
            ->withCount(['members as siswa_count' => fn (Builder $q) => $q
                ->where('peran', MemberRole::Siswa->value)
                ->whereHas('user')]);
    }

    /**
     * Buat course pada periode aktif sesi. Guru pembuat otomatis menjadi anggota guru;
     * course buatan admin memakai guru pilihan admin ($guruIds).
     *
     * @param  array{nama: string, kode?: string|null, deskripsi?: string|null, status: string}  $data
     * @param  list<string>  $guruIds
     */
    public function create(User $actor, array $data, array $guruIds): Course
    {
        $periodeId = $this->periode->id();

        if ($periodeId === null) {
            throw ValidationException::withMessages(['nama' => 'Belum ada tahun ajaran aktif. Hubungi admin.']);
        }

        return $this->retryOnDuplicateCode(fn () => DB::transaction(function () use ($actor, $data, $guruIds, $periodeId) {
            $course = new Course;
            $course->forceFill([
                'tahun_ajaran_id' => $periodeId,
                'nama' => $data['nama'],
                'kode' => $data['kode'] ?? null,
                'deskripsi' => $data['deskripsi'] ?? null,
                'status' => $data['status'],
                'dibuat_oleh' => $actor->id,
                'kode_gabung' => JoinCode::generate(),
                'gabung_aktif' => true,
            ])->save();

            foreach (array_values(array_unique($guruIds)) as $guruId) {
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

            return $course;
        }));
    }

    /**
     * @param  array{nama: string, kode?: string|null, deskripsi?: string|null, status: string}  $data
     */
    public function update(Course $course, array $data): Course
    {
        $course->update([
            'nama' => $data['nama'],
            'kode' => $data['kode'] ?? null,
            'deskripsi' => $data['deskripsi'] ?? null,
            'status' => $data['status'],
        ]);

        return $course;
    }

    public function regenerateJoinCode(Course $course): Course
    {
        return $this->retryOnDuplicateCode(function () use ($course) {
            $course->forceFill(['kode_gabung' => JoinCode::generate($course->id)])->save();

            return $course;
        });
    }

    public function setJoinEnabled(Course $course, bool $enabled): Course
    {
        $course->forceFill(['gabung_aktif' => $enabled])->save();

        return $course;
    }

    /**
     * Soft delete berantai (anggota dan section ikut).
     */
    public function delete(Course $course): void
    {
        $course->delete();
    }

    /**
     * Pulihkan beserta anggota dan section yang terhapus bersamanya.
     */
    public function restore(Course $course): void
    {
        $course->restore();
    }

    /**
     * Siswa anggota aktif (akun belum dihapus), untuk modul hilir (mis. tracking tugas).
     *
     * @return Collection<int, User>
     */
    public function siswaOf(Course $course): Collection
    {
        return User::query()
            ->whereIn('id', $course->members()->where('peran', MemberRole::Siswa->value)->select('user_id'))
            ->orderBy('name')
            ->get();
    }

    /**
     * Guru anggota aktif (akun belum dihapus), urut nama, untuk modul hilir (mis. ekspor rekap).
     *
     * @return Collection<int, User>
     */
    public function guruOf(Course $course): Collection
    {
        return User::query()
            ->whereIn('id', $course->members()->where('peran', MemberRole::Guru->value)->select('user_id'))
            ->orderBy('name')
            ->get();
    }

    /**
     * Id siswa anggota aktif (akun belum dihapus) per course, satu query untuk banyak course.
     *
     * @param  list<string>  $courseIds
     * @return array<string, list<string>> course_id => list user_id
     */
    public function siswaIdsByCourse(array $courseIds): array
    {
        if ($courseIds === []) {
            return [];
        }

        $result = array_fill_keys($courseIds, []);

        CourseMember::query()
            ->whereIn('course_id', $courseIds)
            ->where('peran', MemberRole::Siswa->value)
            ->whereHas('user')
            ->get(['course_id', 'user_id'])
            ->each(function (CourseMember $member) use (&$result) {
                $result[$member->course_id][] = $member->user_id;
            });

        return $result;
    }

    /**
     * Index unik kode gabung bisa menolak bila dua course mendapat kode sama bersamaan: ulangi.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    protected function retryOnDuplicateCode(callable $callback): mixed
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return $callback();
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= 3) {
                    throw $e;
                }
            }
        }
    }
}
