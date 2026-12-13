<?php

namespace App\Http\Modules\Course\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Requests\JoinCourseRequest;
use App\Http\Modules\Course\Services\CourseMemberService;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Siswa bergabung dengan kode gabung. Dibatasi:
 * - per akun: USER_ATTEMPTS percobaan per menit (berhasil maupun gagal);
 * - per IP: IP_FAILURES percobaan gagal per menit (longgar karena satu sekolah sering
 *   berbagi satu IP publik, tetapi tetap menahan penebakan kode dari banyak akun).
 */
class JoinCourseController extends Controller
{
    public const int USER_ATTEMPTS = 5;

    public const int IP_FAILURES = 30;

    public function __construct(protected CourseMemberService $members) {}

    public function create(): Response
    {
        Gate::authorize('join', Course::class);

        return Inertia::render('Course::Join');
    }

    public function store(JoinCourseRequest $request): RedirectResponse
    {
        Gate::authorize('join', Course::class);

        /** @var User $siswa */
        $siswa = $request->user();
        $userKey = 'course-gabung:user:'.$siswa->id;
        $ipKey = 'course-gabung:ip:'.$request->ip();

        foreach ([[$userKey, self::USER_ATTEMPTS], [$ipKey, self::IP_FAILURES]] as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $seconds = RateLimiter::availableIn($key);

                throw ValidationException::withMessages([
                    'kode_gabung' => "Terlalu banyak percobaan. Coba lagi dalam {$seconds} detik.",
                ]);
            }
        }

        RateLimiter::hit($userKey, 60);

        try {
            [$course, $result] = $this->members->join($siswa, $request->string('kode_gabung')->toString());
        } catch (ValidationException $e) {
            RateLimiter::hit($ipKey, 60);

            throw $e;
        }

        Inertia::flash('toast', [
            'type' => $result === CourseMemberService::ALREADY_MEMBER ? 'info' : 'success',
            'message' => match ($result) {
                CourseMemberService::ALREADY_MEMBER => "Anda sudah menjadi anggota {$course->nama}.",
                CourseMemberService::RESTORED => "Anda bergabung kembali ke {$course->nama}.",
                default => "Berhasil bergabung ke {$course->nama}.",
            },
        ]);

        return to_route('course.show', $course);
    }
}
