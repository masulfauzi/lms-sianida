<?php

namespace App\Http\Modules\Course\Services;

use App\Http\Modules\Course\Enums\CaraMasuk;
use App\Http\Modules\Course\Enums\CourseStatus;
use App\Http\Modules\Course\Enums\MemberRole;
use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Models\CourseMember;
use App\Http\Modules\Periode\Services\TahunAjaranService;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Keanggotaan course: tambah (guru/admin), gabung dengan kode (siswa), keluarkan.
 *
 * Masuk lagi setelah dikeluarkan memulihkan baris lama (unik aktif per course+user), dengan
 * `peran`, `cara_masuk`, `ditambahkan_oleh`, dan `bergabung_pada` diperbarui sesuai cara masuk
 * yang terakhir.
 */
class CourseMemberService
{
    public const string JOINED = 'joined';

    public const string RESTORED = 'restored';

    public const string ALREADY_MEMBER = 'already_member';

    public function __construct(protected TahunAjaranService $tahunAjaran) {}

    /**
     * Anggota aktif (akun belum dihapus), guru dulu lalu nama.
     *
     * @return Collection<int, CourseMember>
     */
    public function list(Course $course): Collection
    {
        return $course->members()
            ->whereHas('user')
            ->with(['user:id,name,email,deactivated_at', 'addedBy:id,name'])
            ->join('users', 'users.id', '=', 'course_members.user_id')
            ->orderByRaw('case when course_members.peran = ? then 0 else 1 end', [MemberRole::Guru->value])
            ->orderBy('users.name')
            ->select('course_members.*')
            ->get();
    }

    /**
     * Kandidat anggota: akun berperan $peran, aktif, belum dihapus, dan belum menjadi anggota aktif.
     *
     * @return Collection<int, User>
     */
    public function candidates(Course $course, MemberRole $peran, string $search, int $limit = 10): Collection
    {
        return $this->eligibleUsers($peran)
            ->whereNotIn('id', $course->members()->select('user_id'))
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")))
            ->orderBy('name')
            ->limit($limit)
            ->get(['id', 'name', 'email']);
    }

    /**
     * Akun yang boleh menjadi anggota dengan peran $peran.
     *
     * @return Builder<User>
     */
    public function eligibleUsers(MemberRole $peran): Builder
    {
        return User::query()->active()->role($peran->appRole()->value);
    }

    /**
     * Guru/admin menambahkan akun. Ditolak bila sudah anggota aktif.
     *
     * @return self::JOINED|self::RESTORED
     */
    public function add(User $actor, Course $course, User $user, MemberRole $peran): string
    {
        $result = $this->enroll($course, $user, $peran, CaraMasuk::Ditambahkan, $actor);

        if ($result === self::ALREADY_MEMBER) {
            throw ValidationException::withMessages(['user_id' => "{$user->name} sudah menjadi anggota course ini."]);
        }

        return $result;
    }

    /**
     * Siswa bergabung dengan kode. Hanya course terbit, gabung_aktif, di periode default.
     * Sudah anggota: no-op (ALREADY_MEMBER). Pesan gagal sengaja seragam agar kode tidak bisa ditebak.
     *
     * @return array{0: Course, 1: self::JOINED|self::RESTORED|self::ALREADY_MEMBER}
     */
    public function join(User $siswa, string $code): array
    {
        $default = $this->tahunAjaran->default();
        $course = $default === null ? null : Course::query()
            ->where('kode_gabung', JoinCode::normalize($code))
            ->where('tahun_ajaran_id', $default->id)
            ->where('status', CourseStatus::Terbit->value)
            ->where('gabung_aktif', true)
            ->first();

        if (! $course) {
            throw ValidationException::withMessages([
                'kode_gabung' => 'Kode gabung tidak valid atau course tidak menerima anggota baru.',
            ]);
        }

        return [$course, $this->enroll($course, $siswa, MemberRole::Siswa, CaraMasuk::Kode, null)];
    }

    /**
     * Keluarkan anggota (soft delete). Guru aktif terakhir tidak bisa dikeluarkan.
     */
    public function remove(CourseMember $member): void
    {
        DB::transaction(function () use ($member) {
            // Kunci baris course agar dua guru tidak saling mengeluarkan bersamaan.
            Course::query()->whereKey($member->course_id)->lockForUpdate()->first();

            $fresh = CourseMember::query()->whereKey($member->id)->lockForUpdate()->first();

            if (! $fresh) {
                return;
            }

            if ($fresh->peran === MemberRole::Guru) {
                $otherGurus = CourseMember::query()
                    ->where('course_id', $fresh->course_id)
                    ->where('peran', MemberRole::Guru->value)
                    ->whereKeyNot($fresh->id)
                    ->whereHas('user')
                    ->lockForUpdate()
                    ->count();

                if ($otherGurus === 0) {
                    throw ValidationException::withMessages([
                        'member' => 'Guru terakhir tidak bisa dikeluarkan. Tambahkan guru lain terlebih dahulu.',
                    ]);
                }
            }

            $fresh->delete();
            $member->setRawAttributes($fresh->getAttributes(), true);
        });
    }

    /**
     * @return self::JOINED|self::RESTORED|self::ALREADY_MEMBER
     */
    protected function enroll(Course $course, User $user, MemberRole $peran, CaraMasuk $cara, ?User $actor): string
    {
        try {
            return DB::transaction(function () use ($course, $user, $peran, $cara, $actor) {
                $rows = CourseMember::withTrashed()
                    ->where('course_id', $course->id)
                    ->where('user_id', $user->id)
                    ->lockForUpdate()
                    ->orderByDesc('deleted_at')
                    ->get();

                if ($rows->contains(fn (CourseMember $m) => ! $m->trashed())) {
                    return self::ALREADY_MEMBER;
                }

                $attributes = [
                    'peran' => $peran,
                    'cara_masuk' => $cara,
                    'ditambahkan_oleh' => $actor?->id,
                    'bergabung_pada' => now(),
                ];

                // Pulihkan keanggotaan terakhir yang dikeluarkan, bukan membuat baris baru.
                $old = $rows->first();

                if ($old) {
                    $old->forceFill($attributes)->restore();
                    $course->forgetMemberRoles();

                    return self::RESTORED;
                }

                $member = new CourseMember;
                $member->forceFill([...$attributes, 'course_id' => $course->id, 'user_id' => $user->id])->save();
                $course->forgetMemberRoles();

                return self::JOINED;
            });
        } catch (UniqueConstraintViolationException) {
            // Permintaan bersamaan sudah menambahkan keanggotaan aktif.
            return self::ALREADY_MEMBER;
        }
    }
}
