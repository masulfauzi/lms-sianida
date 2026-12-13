<?php

namespace App\Http\Modules\Course\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Models\CourseSection;
use App\Http\Modules\Course\Requests\MoveSectionRequest;
use App\Http\Modules\Course\Requests\SectionRequest;
use App\Http\Modules\Course\Requests\ToggleRequest;
use App\Http\Modules\Course\Services\CourseSectionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Section selalu diambil lewat route scoped ({course}/section/{section}), sehingga section milik
 * course lain menghasilkan 404.
 */
class CourseSectionController extends Controller
{
    public function __construct(protected CourseSectionService $sections) {}

    public function store(SectionRequest $request, Course $course): RedirectResponse
    {
        Gate::authorize('manageSections', $course);

        /** @var array{judul: string, deskripsi?: string|null, tampil: bool, tampil_mulai?: string|null} $data */
        $data = $request->validated();
        $this->sections->create($course, $data);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Section ditambahkan.']);

        return back();
    }

    public function update(SectionRequest $request, Course $course, CourseSection $section): RedirectResponse
    {
        Gate::authorize('manageSections', $course);

        /** @var array{judul: string, deskripsi?: string|null, tampil: bool, tampil_mulai?: string|null} $data */
        $data = $request->validated();
        $this->sections->update($section, $data);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Section diperbarui.']);

        return back();
    }

    public function setVisible(ToggleRequest $request, Course $course, CourseSection $section): RedirectResponse
    {
        Gate::authorize('manageSections', $course);

        $this->sections->setVisible($section, $request->boolean('aktif'));

        return back();
    }

    public function move(MoveSectionRequest $request, Course $course, CourseSection $section): RedirectResponse
    {
        Gate::authorize('manageSections', $course);

        $this->sections->move($section, $request->string('arah')->toString());

        return back();
    }

    public function destroy(Course $course, CourseSection $section): RedirectResponse
    {
        Gate::authorize('manageSections', $course);

        $this->sections->delete($section);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Section {$section->judul} dihapus."]);

        return back();
    }
}
