<?php

namespace App\Http\Modules\Course\Requests;

use App\Http\Modules\Course\Models\Course;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class MoveSectionRequest extends FormRequest
{
    /**
     * Otorisasi sebelum validasi: course yang tidak terlihat dijawab 404, tidak dikelola 403.
     */
    public function authorize(): Response
    {
        $course = $this->route('course');

        return $course instanceof Course
            ? Gate::inspect('manageSections', $course)
            : Response::denyAsNotFound();
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['arah' => ['required', 'in:naik,turun']];
    }
}
