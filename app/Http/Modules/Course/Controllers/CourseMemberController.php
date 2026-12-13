<?php

namespace App\Http\Modules\Course\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Modules\Course\Enums\MemberRole;
use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Models\CourseMember;
use App\Http\Modules\Course\Requests\AddMemberRequest;
use App\Http\Modules\Course\Services\CourseMemberService;
use App\Http\Modules\Course\Support\CoursePresenter;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CourseMemberController extends Controller
{
    public function __construct(protected CourseMemberService $members) {}

    public function index(Request $request, Course $course): Response
    {
        Gate::authorize('manageMembers', $course);

        /** @var User $actor */
        $actor = $request->user();

        return Inertia::render('Course::Members', [
            'course' => CoursePresenter::summary($course),
            'members' => $this->members->list($course)->map(fn (CourseMember $member) => [
                'id' => $member->id,
                'user_id' => $member->user_id,
                'name' => (string) $member->user?->name,
                'email' => (string) $member->user?->email,
                'aktif' => $member->user?->isActive() ?? false,
                'peran' => $member->peran->value,
                'cara_masuk' => $member->cara_masuk->value,
                'cara_masuk_label' => $member->cara_masuk->label(),
                'ditambahkan_oleh' => $member->addedBy?->name,
                'bergabung_pada' => $member->bergabung_pada->toIso8601String(),
                'is_self' => $member->user_id === $actor->id,
            ])->values(),
            // Hanya dihitung saat dicari (partial reload `only: ['kandidat']`).
            'kandidat' => Inertia::optional(function () use ($request, $course) {
                $peran = MemberRole::tryFrom($request->string('peran')->toString()) ?? MemberRole::Siswa;
                $search = $request->string('cari')->trim()->limit(100, '')->toString();

                return $this->members->candidates($course, $peran, $search)
                    ->map(fn (User $user) => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email])
                    ->values();
            }),
            'can' => [
                'update' => $actor->can('update', $course),
                'manageMembers' => true,
                'manageSections' => $actor->can('manageSections', $course),
                'delete' => $actor->can('delete', $course),
            ],
        ]);
    }

    public function store(AddMemberRequest $request, Course $course): RedirectResponse
    {
        Gate::authorize('manageMembers', $course);

        /** @var User $actor */
        $actor = $request->user();
        $user = User::query()->findOrFail($request->string('user_id')->toString());
        $peran = $request->peran();

        $result = $this->members->add($actor, $course, $user, $peran);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $result === CourseMemberService::RESTORED
                ? "{$user->name} dimasukkan kembali sebagai {$peran->label()}."
                : "{$user->name} ditambahkan sebagai {$peran->label()}.",
        ]);

        return back();
    }

    public function destroy(Request $request, Course $course, CourseMember $member): RedirectResponse
    {
        Gate::authorize('manageMembers', $course);

        $this->members->remove($member);

        /** @var User $actor */
        $actor = $request->user();
        $name = User::withTrashed()->whereKey($member->user_id)->value('name') ?? 'Anggota';
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$name} dikeluarkan dari course."]);

        // Guru yang mengeluarkan dirinya sendiri tidak lagi bisa membuka course ini.
        if ($member->user_id === $actor->id && ! $actor->can('view', $course->fresh() ?? $course)) {
            return to_route('course.index');
        }

        return back();
    }
}
