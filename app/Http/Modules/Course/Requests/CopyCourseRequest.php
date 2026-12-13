<?php

namespace App\Http\Modules\Course\Requests;

use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Rules\ActiveGuru;
use App\Http\Modules\Periode\Services\TahunAjaranService;
use Closure;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * "Salin ke tahun ajaran…": tahun ajaran tujuan (mana saja yang belum dihapus, termasuk yang sekarang dan yang
 * lalu), nama dan kode baru; admin wajib memilih guru pengampu course baru.
 */
class CopyCourseRequest extends FormRequest
{
    public function authorize(): Response
    {
        $course = $this->route('course');

        return $course instanceof Course ? Gate::inspect('copy', $course) : Response::denyAsNotFound();
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = [
            'tahun_ajaran_id' => ['required', 'uuid', function (string $attribute, mixed $value, Closure $fail) {
                if (! is_string($value) || app(TahunAjaranService::class)->find($value) === null) {
                    $fail('Tahun ajaran tujuan tidak ditemukan.');
                }
            }],
            'nama' => ['required', 'string', 'max:150'],
            'kode' => ['nullable', 'string', 'max:30'],
        ];

        if ($this->user()?->can('assignGuru', Course::class) ?? false) {
            $rules['guru_ids'] = ['required', 'array', 'min:1', 'max:10'];
            $rules['guru_ids.*'] = ['required', 'uuid', 'distinct', new ActiveGuru];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'tahun_ajaran_id' => 'tahun ajaran tujuan',
            'nama' => 'nama course',
            'kode' => 'kode course',
            'guru_ids' => 'guru pengampu',
        ];
    }
}
