<?php

namespace App\Http\Modules\Tugas\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Modules\Tugas\Models\Assignment;
use App\Http\Modules\Tugas\Requests\SubmissionRequest;
use App\Http\Modules\Tugas\Services\SubmissionService;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Inertia\Inertia;

/**
 * Siswa menyimpan draf atau mengumpulkan jawabannya sendiri (AssignmentPolicy::submit).
 */
class SubmissionController extends Controller
{
    public function __construct(protected SubmissionService $submissions) {}

    public function save(SubmissionRequest $request, Assignment $assignment): RedirectResponse
    {
        /** @var User $siswa */
        $siswa = $request->user();
        $submit = $request->boolean('kumpul');
        $files = array_values(array_filter((array) $request->file('berkas', []), fn ($f) => $f instanceof UploadedFile));

        /** @var array{jawaban_teks?: string|null, hapus_berkas?: list<string>} $data */
        $data = $request->safe()->only(['jawaban_teks', 'hapus_berkas']);

        $submission = $this->submissions->save($assignment, $siswa, $data, $files, $submit);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $submit
                ? ($submission->terlambat ? 'Jawaban dikumpulkan (terlambat).' : 'Jawaban dikumpulkan.')
                : 'Draf jawaban disimpan.',
        ]);

        return back();
    }
}
