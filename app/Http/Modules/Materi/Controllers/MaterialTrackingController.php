<?php

namespace App\Http\Modules\Materi\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Support\CoursePresenter;
use App\Http\Modules\Materi\Models\Material;
use App\Http\Modules\Materi\Services\MaterialTrackingService;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Tracking materi (per materi) dan progress siswa (per course), untuk guru course dan admin.
 */
class MaterialTrackingController extends Controller
{
    public function __construct(protected MaterialTrackingService $tracking) {}

    public function material(Material $material): Response
    {
        Gate::authorize('viewTracking', $material);

        $material->loadMissing('section.course');
        $section = $material->section;
        $course = $section?->course;
        abort_if(! $section || ! $course, 404);

        return Inertia::render('Materi::Tracking', [
            'course' => CoursePresenter::summary($course),
            'section' => ['id' => $section->id, 'judul' => $section->judul],
            'material' => ['id' => $material->id, 'judul' => $material->judul, 'terbit' => $material->terbit, 'jenis_label' => $material->jenis->label()],
            ...$this->tracking->forMaterial($material, $course),
        ]);
    }

    public function progress(Request $request, Course $course): Response
    {
        Gate::authorize('viewProgress', [Material::class, $course]);

        /** @var User $actor */
        $actor = $request->user();

        return Inertia::render('Materi::Progress', [
            'course' => CoursePresenter::summary($course),
            ...$this->tracking->forCourse($course),
            'can' => [
                'update' => $actor->can('update', $course),
                'manageMembers' => $actor->can('manageMembers', $course),
                'manageSections' => $actor->can('manageSections', $course),
                'delete' => $actor->can('delete', $course),
            ],
        ]);
    }
}
