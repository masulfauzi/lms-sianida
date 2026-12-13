<?php

namespace App\Http\Modules\Tugas\Requests;

use App\Http\Modules\Tugas\Models\Assignment;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Menilai (tugas.nilai: nilai 0..nilai_maks, paling banyak dua desimal, dan umpan balik) atau
 * mengembalikan untuk revisi (tugas.kembalikan: komentar wajib). Otorisasi sebelum validasi.
 */
class GradeRequest extends FormRequest
{
    public const int MAX_FEEDBACK = 5000;

    public function authorize(): Response
    {
        $assignment = $this->route('assignment');

        return $assignment instanceof Assignment ? Gate::inspect('grade', $assignment) : Response::denyAsNotFound();
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        if ($this->routeIs('tugas.kembalikan')) {
            return ['umpan_balik' => ['required', 'string', 'max:'.self::MAX_FEEDBACK]];
        }

        /** @var Assignment $assignment */
        $assignment = $this->route('assignment');

        return [
            'nilai' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:'.$assignment->nilai_maks],
            'umpan_balik' => ['nullable', 'string', 'max:'.self::MAX_FEEDBACK],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['nilai' => 'nilai', 'umpan_balik' => 'umpan balik'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'umpan_balik.required' => 'Tulis komentar alasan jawaban dikembalikan.',
            'nilai.decimal' => 'Nilai paling banyak dua angka di belakang koma.',
        ];
    }
}
