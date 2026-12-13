<?php

namespace App\Http\Modules\Course\Requests;

use App\Http\Modules\Course\Models\Course;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Saklar boolean (gabung_aktif course, tampil section).
 */
class ToggleRequest extends FormRequest
{
    /**
     * Otorisasi sebelum validasi: gabung-aktif butuh ubah course, tampil section butuh kelola section.
     */
    public function authorize(): Response
    {
        $course = $this->route('course');

        if (! $course instanceof Course) {
            return Response::denyAsNotFound();
        }

        return Gate::inspect($this->routeIs('course.gabung-aktif') ? 'update' : 'manageSections', $course);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['aktif' => ['required', 'boolean']];
    }
}
