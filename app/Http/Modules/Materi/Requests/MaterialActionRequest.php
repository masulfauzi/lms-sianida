<?php

namespace App\Http\Modules\Materi\Requests;

use App\Http\Modules\Materi\Models\Material;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Aksi kecil pada materi: terbit (aktif), pindah (arah), dan selesai (aktif, khusus siswa).
 * Otorisasi sebelum validasi.
 */
class MaterialActionRequest extends FormRequest
{
    public function authorize(): Response
    {
        $material = $this->route('material');

        if (! $material instanceof Material) {
            return Response::denyAsNotFound();
        }

        return Gate::inspect($this->routeIs('materi.selesai') ? 'complete' : 'update', $material);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return $this->routeIs('materi.pindah')
            ? ['arah' => ['required', 'in:naik,turun']]
            : ['aktif' => ['required', 'boolean']];
    }
}
