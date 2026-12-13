<?php

namespace App\Http\Modules\Course\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Requests\CopyCourseRequest;
use App\Http\Modules\Course\Services\CourseCopyService;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * "Salin ke tahun ajaran…" (docs/RENCANA-FITUR-2.md Tahap D): mengantrekan salinan; hasilnya dikirim lewat
 * notifikasi `course.salinan`.
 */
class CourseCopyController extends Controller
{
    public function __construct(protected CourseCopyService $copies) {}

    public function store(CopyCourseRequest $request, Course $course): RedirectResponse
    {
        Gate::authorize('copy', $course);

        /** @var User $actor */
        $actor = $request->user();
        /** @var array{tahun_ajaran_id: string, nama: string, kode?: string|null, guru_ids?: list<string>} $data */
        $data = $request->validated();

        // Guru yang menyalin menjadi satu-satunya guru course baru; admin memilih guru pengampu.
        $guruIds = $actor->can('assignGuru', Course::class) ? $data['guru_ids'] ?? [] : [$actor->id];

        $queued = $this->copies->queue($course, $actor, [
            'tahun_ajaran_id' => $data['tahun_ajaran_id'],
            'nama' => $data['nama'],
            'kode' => $data['kode'] ?? null,
            'guru_ids' => $guruIds,
        ]);

        if (! $queued) {
            throw ValidationException::withMessages([
                'salin' => 'Salinan course ini masih diproses. Tunggu notifikasinya sebelum menyalin lagi.',
            ]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Salinan sedang diproses, Anda akan mendapat notifikasi.']);

        return back();
    }
}
