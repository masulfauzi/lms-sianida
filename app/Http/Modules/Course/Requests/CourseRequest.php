<?php

namespace App\Http\Modules\Course\Requests;

use App\Enums\Role;
use App\Http\Modules\Course\Enums\CourseStatus;
use App\Http\Modules\Course\Models\Course;
use App\Models\User;
use Closure;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Buat (POST) dan ubah (PUT) course. Otorisasi di controller lewat CoursePolicy.
 */
class CourseRequest extends FormRequest
{
    /**
     * Otorisasi sebelum validasi: ubah (PUT) butuh policy update, buat (POST) policy create.
     */
    public function authorize(): Response
    {
        $course = $this->route('course');

        return $course instanceof Course
            ? Gate::inspect('update', $course)
            : Gate::inspect('create', Course::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = [
            'nama' => ['required', 'string', 'max:150'],
            'kode' => ['nullable', 'string', 'max:30'],
            'deskripsi' => ['nullable', 'string', 'max:5000'],
            'status' => ['required', Rule::enum(CourseStatus::class)],
        ];

        // Hanya saat membuat course oleh admin: pilih guru pengampu (minimal satu).
        if (! $this->route('course') instanceof Course && ($this->user()?->can('assignGuru', Course::class) ?? false)) {
            $rules['guru_ids'] = ['required', 'array', 'min:1', 'max:10'];
            $rules['guru_ids.*'] = ['required', 'uuid', 'distinct', function (string $attribute, mixed $value, Closure $fail) {
                $ok = is_string($value) && User::query()->active()->whereKey($value)->role(Role::Guru->value)->exists();

                if (! $ok) {
                    $fail('Guru yang dipilih tidak valid (harus akun guru yang aktif).');
                }
            }];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'nama' => 'nama course',
            'kode' => 'kode course',
            'deskripsi' => 'deskripsi',
            'guru_ids' => 'guru pengampu',
        ];
    }
}
