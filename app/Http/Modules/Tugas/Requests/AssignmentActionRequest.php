<?php

namespace App\Http\Modules\Tugas\Requests;

use App\Http\Modules\Tugas\Models\Assignment;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Aksi kecil pada tugas: terbit (aktif) dan pindah (arah). Otorisasi sebelum validasi.
 */
class AssignmentActionRequest extends FormRequest
{
    public function authorize(): Response
    {
        $assignment = $this->route('assignment');

        return $assignment instanceof Assignment ? Gate::inspect('update', $assignment) : Response::denyAsNotFound();
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return $this->routeIs('tugas.pindah')
            ? ['arah' => ['required', 'in:naik,turun']]
            : ['aktif' => ['required', 'boolean']];
    }
}
