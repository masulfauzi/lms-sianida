<?php

namespace App\Http\Modules\Course\Requests;

use App\Http\Modules\Course\Models\Course;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class JoinCourseRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('join', Course::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['kode_gabung' => ['required', 'string', 'max:20']];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['kode_gabung' => 'kode gabung'];
    }
}
