<?php

namespace App\Http\Modules\Course\Requests;

use App\Http\Modules\Course\Models\Course;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class SectionRequest extends FormRequest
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
        return [
            'judul' => ['required', 'string', 'max:150'],
            'deskripsi' => ['nullable', 'string', 'max:5000'],
            'tampil' => ['required', 'boolean'],
            // ISO 8601 (dikirim dari browser dalam UTC); kosong = langsung terbuka.
            'tampil_mulai' => ['nullable', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['tampil_mulai' => 'waktu mulai tampil'];
    }
}
